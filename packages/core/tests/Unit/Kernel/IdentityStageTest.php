<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\BuyerIdentity;
use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\BearerChallengeException;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\Pipeline\IdentityStage;
use Ucp\Sdk\Kernel\Pipeline\OperationDispatchStage;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Provider\IdentityLinkingProviderInterface;
use Ucp\Sdk\Provider\IdentityLinkingTokenVerifierInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;

#[CoversClass(IdentityStage::class)]
#[CoversClass(StageOrder::class)]
final class IdentityStageTest extends TestCase
{
    private const CART_MANAGE = 'dev.ucp.shopping.cart:manage';
    private const CHALLENGE_SUFFIX = 'resource_metadata="https://shop.example/.well-known/oauth-protected-resource"';

    /** @var array<string, array<string, mixed>> the business's `config.scopes` */
    private array $scopes = [self::CART_MANAGE => []];

    /** @var array<string, string> */
    private array $headers = [];

    /** @var list<string> */
    private array $enabledCapabilities = [];

    /** @var list<string> the tokens the verifier was asked about */
    private array $verified = [];

    private ?BuyerIdentity $identity = null;

    private ?RequestContext $passedOn = null;

    private OperationDispatchStage $dispatch;

    private OperationRegistry $registry;

    private IdentityLinkingModule $identityLinking;

    private IdentityLinkingTokenVerifierInterface $verifier;

    protected function setUp(): void
    {
        $cart = $this->createMock(CapabilityModuleInterface::class);
        $cart->method('capabilities')->willReturn([]);
        $cart->method('operations')->willReturn([new OperationDefinition('create_cart', 'dev.ucp.shopping.cart', 'POST', '/carts')]);
        $this->registry = new OperationRegistry([$cart]);
        $this->dispatch = new OperationDispatchStage(new UcpOperationBus($this->registry, $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler()), []);

        $provider = $this->createMock(IdentityLinkingProviderInterface::class);
        $provider->method('scopes')->willReturnCallback(fn (): array => $this->scopes);
        $provider->method('authorizationServerMetadata')->willReturn(new OAuthServerMetadata('https://issuer.example', 'https://issuer.example/authorize', 'https://issuer.example/token'));
        $this->identityLinking = new IdentityLinkingModule($provider);

        $this->verifier = $this->createMock(IdentityLinkingTokenVerifierInterface::class);
        $this->verifier->method('verifyAccessToken')->willReturnCallback(function (string $token): ?BuyerIdentity {
            $this->verified[] = $token;

            return $this->identity;
        });
    }

    #[Test]
    public function itRunsBetweenOperationResolutionAndIdempotency(): void
    {
        $stage = new IdentityStage($this->dispatch, $this->registry);

        self::assertSame(StageOrder::IDENTITY, $stage->order());
        self::assertGreaterThan(StageOrder::RESOLUTION, StageOrder::IDENTITY);
        self::assertLessThan(StageOrder::IDEMPOTENCY, StageOrder::IDENTITY);
    }

    #[Test]
    public function itChallengesAGatedOperationWithoutATokenAndWithoutAnErrorCode(): void
    {
        $failure = $this->refusal(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));

        self::assertSame(ProtocolErrorCode::IdentityRequired, $failure->errorCode);
        self::assertSame('Bearer realm="https://issuer.example", ' . self::CHALLENGE_SUFFIX, $failure->challenge);
        self::assertSame([], $this->verified);
    }

    #[Test]
    public function itTreatsAnotherAuthorizationSchemeAsNoToken(): void
    {
        $this->headers = ['authorization' => 'Basic YWdlbnQ6c2VjcmV0'];

        $failure = $this->refusal(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));

        self::assertStringNotContainsString('error=', $failure->challenge);
        self::assertSame([], $this->verified);
    }

    #[Test]
    public function itFailsClosedOnAGatedOperationWithoutAVerifier(): void
    {
        $this->headers = ['authorization' => 'Bearer some-token'];

        $failure = $this->refusal(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking));

        self::assertSame(ProtocolErrorCode::IdentityRequired, $failure->errorCode);
        self::assertStringContainsString('error="invalid_token"', $failure->challenge);
    }

    #[Test]
    public function itRefusesATokenTheVerifierRejects(): void
    {
        $this->headers = ['Authorization' => 'bearer   rejected-token'];

        $failure = $this->refusal(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));

        self::assertSame(['rejected-token'], $this->verified);
        self::assertSame('Bearer realm="https://issuer.example", error="invalid_token", error_description="The access token is invalid, expired, or cannot be verified.", ' . self::CHALLENGE_SUFFIX, $failure->challenge);
    }

    #[Test]
    public function itRefusesATokenWithoutTheGatingScopeAndNamesTheFullRequiredSet(): void
    {
        $this->headers = ['authorization' => 'Bearer order-token'];
        $this->identity = new BuyerIdentity('buyer-1', 'agent', ['dev.ucp.shopping.order:read']);

        $failure = $this->refusal(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));

        self::assertSame(ProtocolErrorCode::InsufficientScope, $failure->errorCode);
        self::assertSame('Bearer realm="https://issuer.example", error="insufficient_scope", scope="' . self::CART_MANAGE . '", ' . self::CHALLENGE_SUFFIX, $failure->challenge);
    }

    #[Test]
    public function itPassesTheVerifiedBuyerOnForAGatedOperation(): void
    {
        $this->headers = ['authorization' => 'Bearer cart-token'];
        $this->identity = new BuyerIdentity('buyer-1', 'agent', [self::CART_MANAGE]);

        $this->process(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));

        self::assertSame($this->identity, $this->passedOn?->buyerIdentity());
    }

    #[Test]
    public function itVerifiesATokenOnAnUngatedOperationAndPassesTheBuyerOn(): void
    {
        $this->scopes = [];
        $this->headers = ['authorization' => 'Bearer any-token'];
        $this->identity = new BuyerIdentity('buyer-1', 'agent', []);

        $this->process(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));

        self::assertSame($this->identity, $this->passedOn?->buyerIdentity());
    }

    #[Test]
    public function itRefusesAnInvalidTokenOnAnUngatedOperation(): void
    {
        $this->scopes = [];
        $this->headers = ['authorization' => 'Bearer forged'];

        $failure = $this->refusal(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));

        self::assertSame(ProtocolErrorCode::IdentityRequired, $failure->errorCode);
    }

    #[Test]
    public function itIgnoresATokenOnAnUngatedOperationWithoutAVerifier(): void
    {
        $this->scopes = [];
        $this->headers = ['authorization' => 'Bearer forged'];

        $this->process(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking));

        self::assertNotNull($this->passedOn);
        self::assertNull($this->passedOn->buyerIdentity());
    }

    #[Test]
    public function itGatesNothingWhileIdentityLinkingIsNotRegisteredOrNotServed(): void
    {
        $this->process(new IdentityStage($this->dispatch, $this->registry, null, $this->verifier));
        self::assertNotNull($this->passedOn);

        $this->passedOn = null;
        $this->enabledCapabilities = ['dev.ucp.shopping.cart'];
        $this->process(new IdentityStage($this->dispatch, $this->registry, $this->identityLinking, $this->verifier));
        self::assertNotNull($this->passedOn);
        self::assertSame([], $this->verified);
    }

    private function process(IdentityStage $stage): TransportResponse
    {
        $context = (new RequestContext(
            Transport::Rest,
            new HttpRequest('POST', 'https://shop.example/ucp/v1/carts', $this->headers),
            RuntimeConfig::builder('https://shop.example')->withProtocol(new ProtocolConfig('https://shop.example', enabledCapabilities: $this->enabledCapabilities))->build(),
            'req-1',
        ))->withAttribute(RequestContext::ATTR_OPERATION_CALL, new OperationCall('create_cart'));

        return $stage->process($context, function (RequestContext $passedOn): TransportResponse {
            $this->passedOn = $passedOn;

            return new TransportResponse(Transport::Rest, new HttpResponse(201, [], '{}'));
        });
    }

    private function refusal(IdentityStage $stage): BearerChallengeException
    {
        try {
            $this->process($stage);
        } catch (BearerChallengeException $failure) {
            self::assertNull($this->passedOn);

            return $failure;
        }

        self::fail('The stage passed the request on.');
    }
}
