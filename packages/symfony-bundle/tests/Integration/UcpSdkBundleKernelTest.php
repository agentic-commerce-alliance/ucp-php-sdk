<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\RouterInterface;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\BuyerIdentity;
use Ucp\Sdk\Domain\Capability\LoyaltyEnrichmentRequest;
use Ucp\Sdk\Domain\Capability\LoyaltyMembership;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationRequest;
use Ucp\Sdk\Domain\Capability\OAuthClientCredentials;
use Ucp\Sdk\Domain\Capability\OAuthGrant;
use Ucp\Sdk\Domain\Capability\OAuthRefreshRequest;
use Ucp\Sdk\Domain\Capability\OAuthRevocationRequest;
use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;
use Ucp\Sdk\Domain\Capability\PermalinkIntent;
use Ucp\Sdk\Domain\Capability\PermalinkRedirect;
use Ucp\Sdk\Domain\Capability\ProtectedResourceMetadata;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutStatus;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Enum\OAuthClientAuthMethod;
use Ucp\Sdk\Enum\OAuthRevocationOutcome;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Provider\CheckoutProviderInterface;
use Ucp\Sdk\Provider\Extension\CheckoutAp2KeysInterface;
use Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface;
use Ucp\Sdk\Provider\IdentityLinkingProviderInterface;
use Ucp\Sdk\Provider\IdentityLinkingRefreshInterface;
use Ucp\Sdk\Provider\IdentityLinkingTokenVerifierInterface;
use Ucp\Sdk\Provider\LoyaltyProviderInterface;
use Ucp\Sdk\Provider\PermalinkProviderInterface;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\PkceVerifier;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Service\AgentKeyDirectoryFetcherInterface;
use Ucp\Sdk\Service\AgentProfileFetcherInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SystemClock;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPage;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPageAuthenticatorInterface;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface;
use Ucp\Sdk\Symfony\Bridge\PublishedSigningKeysResolver;
use Ucp\Sdk\Symfony\Bridge\RawRequestUriExtractor;
use Ucp\Sdk\Symfony\Bridge\RequestUriExtractorInterface;
use Ucp\Sdk\Symfony\Command\DevRequestCommand;
use Ucp\Sdk\Symfony\Command\ProfileValidateCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyDeleteCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyGenerateCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyListCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyRetireCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyShowPublicCommand;
use Ucp\Sdk\Symfony\Command\StorageBootstrapCommand;
use Ucp\Sdk\Symfony\Command\StorageCleanupCommand;
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;
use Ucp\Sdk\Symfony\UcpSdkBundle;

final class UcpSdkBundleKernelTest extends TestCase
{
    private ?BundleTestKernel $kernel = null;

    protected function tearDown(): void
    {
        // Booting a kernel with trusted proxies sets them process-wide. With none trusted, the
        // header set is never read.
        Request::setTrustedProxies([], 0);

        if ($this->kernel !== null) {
            $cacheDir = $this->kernel->getCacheDir();
            $this->kernel->shutdown();
            $this->removeDirectory($cacheDir);
            $this->kernel = null;
        }
    }

    #[Test]
    public function versionsTheConfigurationDoesNotServeAreMountedAndAnswer404PerRequest(): void
    {
        $kernel = $this->bootKernel(['enabled_versions' => ['2026-08-25']]);
        $this->bootstrapAndGenerateKey($kernel);

        $router = $kernel->getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertNotNull($router->getRouteCollection()->get('ucp_discovery_2026_04_08'));
        self::assertNotNull($router->getRouteCollection()->get('ucp_rest_2026_04_08'));

        $leaf = $kernel->handle(Request::create('https://shop.example/.well-known/ucp/2026-04-08', 'GET'));
        self::assertSame(404, $leaf->getStatusCode());
        self::assertStringContainsString('endpoint_not_found', (string) $leaf->getContent());

        $rest = $kernel->handle(Request::create('https://shop.example/ucp/2026-04-08/v1/carts', 'POST', content: '{}'));
        self::assertSame(404, $rest->getStatusCode());
        self::assertStringContainsString('endpoint_not_found', (string) $rest->getContent());

        $primary = $kernel->handle(Request::create('https://shop.example/.well-known/ucp', 'GET'));
        self::assertSame(200, $primary->getStatusCode());
        $profile = json_decode((string) $primary->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($profile);
        self::assertIsArray($profile['ucp']);
        self::assertArrayNotHasKey('supported_versions', $profile['ucp']);

        $primaryLeaf = $kernel->handle(Request::create('https://shop.example/.well-known/ucp/2026-08-25', 'GET'));
        self::assertSame(200, $primaryLeaf->getStatusCode());
        self::assertSame($primary->getContent(), $primaryLeaf->getContent());
    }

    #[Test]
    public function discoveryServesPrimaryAndNMinusOneProfilesAndValidatesAgainstPinnedSchemas(): void
    {
        $kernel = $this->bootKernel();
        $this->bootstrapAndGenerateKey($kernel);

        $primaryResponse = $kernel->handle(Request::create('https://shop.example/.well-known/ucp', 'GET'));
        self::assertSame(200, $primaryResponse->getStatusCode());
        $primary = json_decode((string) $primaryResponse->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($primary);
        self::assertIsArray($primary['ucp']);
        self::assertSame('2026-08-25', $primary['ucp']['version']);
        self::assertSame(['2026-04-08' => 'https://shop.example/.well-known/ucp/2026-04-08'], $primary['ucp']['supported_versions']);
        self::assertArrayHasKey('keys', $primary);

        $leafResponse = $kernel->handle(Request::create('https://shop.example/.well-known/ucp/2026-04-08', 'GET'));
        self::assertSame(200, $leafResponse->getStatusCode());
        $leaf = json_decode((string) $leafResponse->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($leaf);
        self::assertIsArray($leaf['ucp']);
        self::assertSame('2026-04-08', $leaf['ucp']['version']);
        self::assertArrayNotHasKey('supported_versions', $leaf['ucp']);
        self::assertArrayHasKey('signing_keys', $leaf);

        $validator = $kernel->getContainer()->get(SchemaValidatorInterface::class);
        self::assertInstanceOf(SchemaValidatorInterface::class, $validator);
        self::assertSame([], $validator->validate(UcpProtocolVersion::V20260825, new SchemaReference('profile.json#/$defs/business_schema', SchemaDirection::Response), json_decode((string) $primaryResponse->getContent(), false, 512, \JSON_THROW_ON_ERROR)));
        self::assertSame([], $validator->validate(UcpProtocolVersion::V20260408, new SchemaReference('discovery/profile.json#/$defs/business_profile', SchemaDirection::Response), json_decode((string) $leafResponse->getContent(), false, 512, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function restRequestSignedOverHostRewrittenPublicUriVerifiesAndSignsResponse(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $agentPublic = (new DefaultSigningKeyManager())->toPublicKey($agentKey);
        $kernel = $this->bootKernel(['agent_public_jwk' => $agentPublic->toJwk(), 'trust_local_proxy' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        self::assertTrue($response->headers->has('Signature'));
        self::assertTrue($response->headers->has('Signature-Input'));
        self::assertTrue($response->headers->has('Content-Digest'));

        $payload = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame('cart_1', $payload['id']);
        self::assertIsArray($payload['ucp']);
        self::assertSame('2026-08-25', $payload['ucp']['version']);
    }

    #[Test]
    public function aGatedOperationChallengesARequestWithoutAUserIdentityToken(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'trust_local_proxy' => true, 'identity_linking' => true, 'gate_cart' => true, 'token_verifier' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey));

        self::assertSame(401, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('Bearer realm="https://shop.example", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"', $response->headers->get('WWW-Authenticate'));
        self::assertStringContainsString('"identity_required"', (string) $response->getContent());
    }

    #[Test]
    public function aGatedOperationRefusesAnInvalidTokenAndATokenWithoutTheScope(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'trust_local_proxy' => true, 'identity_linking' => true, 'gate_cart' => true, 'token_verifier' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $invalid = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, 'nonce-1', ['authorization' => 'Bearer forged']));
        self::assertSame(401, $invalid->getStatusCode(), (string) $invalid->getContent());
        self::assertSame('Bearer realm="https://shop.example", error="invalid_token", error_description="The access token is invalid, expired, or cannot be verified.", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"', $invalid->headers->get('WWW-Authenticate'));

        $narrow = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, 'nonce-2', ['authorization' => 'Bearer order-token']));
        self::assertSame(403, $narrow->getStatusCode(), (string) $narrow->getContent());
        self::assertSame('Bearer realm="https://shop.example", error="insufficient_scope", scope="dev.ucp.shopping.cart:manage", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"', $narrow->headers->get('WWW-Authenticate'));
        self::assertStringContainsString('"insufficient_scope"', (string) $narrow->getContent());

        $granted = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, 'nonce-3', ['authorization' => 'Bearer cart-token']));
        self::assertSame(201, $granted->getStatusCode(), (string) $granted->getContent());
    }

    #[Test]
    public function aGatedOperationFailsClosedWithoutATokenVerifier(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'trust_local_proxy' => true, 'identity_linking' => true, 'gate_cart' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, headers: ['authorization' => 'Bearer cart-token']));

        self::assertSame(401, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('error="invalid_token"', (string) $response->headers->get('WWW-Authenticate'));
    }

    #[Test]
    public function anUngatedOperationVerifiesAPresentedTokenOnlyWhenAVerifierExists(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $jwk = (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk();

        $verifying = $this->bootKernel(['agent_public_jwk' => $jwk, 'trust_local_proxy' => true, 'identity_linking' => true, 'token_verifier' => true]);
        $this->bootstrapAndGenerateKey($verifying);
        $forged = $verifying->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, headers: ['authorization' => 'Bearer forged']));
        self::assertSame(401, $forged->getStatusCode(), (string) $forged->getContent());

        $ignoring = $this->bootKernel(['agent_public_jwk' => $jwk, 'trust_local_proxy' => true, 'identity_linking' => true]);
        $this->bootstrapAndGenerateKey($ignoring);
        $ignored = $ignoring->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, headers: ['authorization' => 'Bearer forged']));
        self::assertSame(201, $ignored->getStatusCode(), (string) $ignored->getContent());
    }

    #[Test]
    public function theSignatureAgentMemberTheSignatureCoversSuppliesItsKeyNotTheFirstMember(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $otherKey = (new DefaultSigningKeyManager())->generate('other-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['trust_local_proxy' => true, 'key_directories' => [
            'https://agent.example/other.json' => [(new DefaultSigningKeyManager())->toPublicKey($otherKey)->toJwk()],
            'https://agent.example/jwks.json' => [(new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk()],
        ]]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, headers: [
            'signature-agent' => 'other="https://agent.example/other.json", sig1="https://agent.example/jwks.json";type=jwks_uri',
        ]));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    #[Test]
    public function anUnreachableSignatureAgentDirectoryLetsTheRequestThroughUnderLog(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['trust_local_proxy' => true, 'signature_policy' => 'log']);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, headers: [
            'signature-agent' => 'sig1="https://agent.example/jwks.json"',
        ]));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    #[Test]
    public function anUnreachableSignatureAgentDirectoryIsAnErrorUnderStrict(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['trust_local_proxy' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, headers: [
            'signature-agent' => 'sig1="https://agent.example/jwks.json"',
        ]));

        self::assertNotSame(201, $response->getStatusCode());
        self::assertStringContainsString('profile_unreachable', (string) $response->getContent());
    }

    #[Test]
    public function aRestRetrySignedWithAFreshNonceReplaysTheFirstResponseUnderAFreshSignature(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'trust_local_proxy' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $first = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, 'nonce-1'));
        $retry = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, 'nonce-2'));

        self::assertSame(201, $first->getStatusCode(), (string) $first->getContent());
        self::assertFalse($first->headers->has('Idempotency-Replay'));
        self::assertSame(201, $retry->getStatusCode(), (string) $retry->getContent());
        self::assertSame('1', $retry->headers->get('Idempotency-Replay'));
        self::assertSame($first->getContent(), $retry->getContent());
        self::assertTrue($retry->headers->has('Signature'));
        self::assertSame($first->headers->get('Content-Digest'), $retry->headers->get('Content-Digest'));
    }

    #[Test]
    public function aRetryResentWithTheSameNonceIsReChallengedWith429(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'trust_local_proxy' => true]);
        $this->bootstrapAndGenerateKey($kernel);
        $request = $this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, 'nonce-1');

        $first = $kernel->handle($request);
        $resent = $kernel->handle($request->duplicate());

        self::assertSame(201, $first->getStatusCode(), (string) $first->getContent());
        self::assertSame(429, $resent->getStatusCode(), (string) $resent->getContent());
        $payload = json_decode((string) $resent->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame('rate_limited', $payload['code']);
    }

    #[Test]
    public function aConsumedNonceIsStoredWithWhenItWasSeenAndWhenItsSignatureStopsVerifying(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'trust_local_proxy' => true]);
        $this->bootstrapAndGenerateKey($kernel);
        $before = time();

        $request = $this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey, 'nonce-1');
        preg_match('/;created=(\d+)/', (string) $request->headers->get('signature-input'), $match);
        $created = $match[1] ?? null;
        self::assertNotNull($created);

        $response = $kernel->handle($request);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $connection = $kernel->getContainer()->get('ucp_sdk.storage.connection');
        self::assertInstanceOf(Connection::class, $connection);
        $row = $connection->fetchAssociative('SELECT created_at, expires_at FROM ucp_signature_nonces WHERE signature_hash = ?', ['nonce-1']);
        self::assertIsArray($row);
        $createdAt = $row['created_at'];
        $expiresAt = $row['expires_at'];
        self::assertIsNumeric($createdAt);
        self::assertIsNumeric($expiresAt);
        // Seen now; forgettable once the signature is past the default 300 s lifetime plus 60 s
        // of clock skew, counted from its own `created`. Signing and handling may straddle a
        // second, so `created_at` is only bounded, not compared with `created`.
        self::assertGreaterThanOrEqual($before, (int) $createdAt);
        self::assertLessThanOrEqual(time(), (int) $createdAt);
        self::assertSame((int) $created + 360, (int) $expiresAt);
    }

    #[Test]
    public function anA2aRetryOfTheSameMessageReplaysUnderTheRetrysJsonRpcId(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk()]);
        $this->bootstrapAndGenerateKey($kernel);
        $message = [
            'role' => 'user',
            'kind' => 'message',
            'messageId' => 'm-retry',
            'parts' => [['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_cart', 'a2a.ucp.payload' => ['line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]]]]]],
        ];

        $first = $kernel->handle($this->signedA2aRequest(['jsonrpc' => '2.0', 'id' => 'rpc-1', 'method' => 'message/send', 'params' => ['message' => $message]], $agentKey));
        $retry = $kernel->handle($this->signedA2aRequest(['jsonrpc' => '2.0', 'id' => 'rpc-2', 'method' => 'message/send', 'params' => ['message' => $message]], $agentKey));

        self::assertSame(200, $first->getStatusCode(), (string) $first->getContent());
        self::assertSame(200, $retry->getStatusCode(), (string) $retry->getContent());
        self::assertSame('1', $retry->headers->get('Idempotency-Replay'));
        $firstBody = json_decode((string) $first->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $retryBody = json_decode((string) $retry->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($firstBody);
        self::assertIsArray($retryBody);
        self::assertSame('rpc-2', $retryBody['id']);
        self::assertSame($firstBody['result'], $retryBody['result']);
    }

    #[Test]
    public function forwardedHeadersFromAnUntrustedProxyDoNotRewriteTheSignedUri(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $agentPublic = (new DefaultSigningKeyManager())->toPublicKey($agentKey);
        $kernel = $this->bootKernel(['agent_public_jwk' => $agentPublic->toJwk()]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->proxiedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey));

        // The agent signed the public URI; without a trusted proxy the target is the internal one.
        self::assertSame(401, $response->getStatusCode(), (string) $response->getContent());
        $payload = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame('signature_invalid', $payload['code']);
    }

    #[Test]
    public function aReplacedRequestUriExtractorHandsTheOriginalPathPrefixToBothResolvers(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $agentPublic = (new DefaultSigningKeyManager())->toPublicKey($agentKey);
        $kernel = $this->bootKernel(['agent_public_jwk' => $agentPublic->toJwk(), 'trust_local_proxy' => true, 'original_request_uri' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->prefixStrippedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $configs = $kernel->getContainer()->get(UriRecordingRuntimeConfigResolver::class);
        self::assertInstanceOf(UriRecordingRuntimeConfigResolver::class, $configs);
        self::assertSame(['https://shop.example/de/ucp/v1/carts'], $configs->uris);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function everyEntryPoint(): iterable
    {
        yield 'discovery profile' => ['GET', 'https://shop.example/.well-known/ucp'];
        yield 'discovery leaf profile' => ['GET', 'https://shop.example/.well-known/ucp/2026-04-08'];
        yield 'oauth protected resource metadata' => ['GET', 'https://shop.example/.well-known/oauth-protected-resource'];
        yield 'oauth authorization server metadata' => ['GET', 'https://shop.example/.well-known/oauth-authorization-server'];
        yield 'oauth authorize' => ['GET', 'https://shop.example/ucp/v1/oauth/authorize'];
        yield 'oauth token' => ['POST', 'https://shop.example/ucp/v1/oauth/token'];
        yield 'permalink' => ['GET', 'https://shop.example/ucp/v1/permalink/sku-1:1'];
        yield 'a2a agent card' => ['GET', 'https://shop.example/.well-known/agent-card.json'];
        yield 'embedded page' => ['GET', 'https://shop.example/ucp/embedded/cart/cart-1'];
        yield 'rest operation' => ['POST', 'https://shop.example/ucp/v1/carts'];
    }

    #[Test]
    #[DataProvider('everyEntryPoint')]
    public function aRuntimeConfigResolverRefusalIsRenderedAsItsUcpError(string $method, string $uri): void
    {
        $kernel = $this->bootKernel(['refusing_resolver' => true, 'identity_linking' => true, 'oauth_authorization' => true]);

        $response = $kernel->handle(Request::create($uri, $method, content: $method === 'POST' ? '{}' : ''));

        self::assertSame(404, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('endpoint_not_found', (string) $response->getContent());
        $configs = $kernel->getContainer()->get(RefusingRuntimeConfigResolver::class);
        self::assertInstanceOf(RefusingRuntimeConfigResolver::class, $configs);
        self::assertSame(1, $configs->calls);
    }

    #[Test]
    public function withTheDefaultRequestUriExtractorAPlatformStrippedPrefixIsLost(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $agentPublic = (new DefaultSigningKeyManager())->toPublicKey($agentKey);
        $kernel = $this->bootKernel(['agent_public_jwk' => $agentPublic->toJwk(), 'trust_local_proxy' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->prefixStrippedCartRequestSignedFor('https://shop.example/de/ucp/v1/carts', $agentKey));

        self::assertSame(401, $response->getStatusCode(), (string) $response->getContent());
    }

    #[Test]
    public function a2aAgentCardMessageSendAndUnauthenticatedJsonRpcErrorWork(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $agentPublic = (new DefaultSigningKeyManager())->toPublicKey($agentKey);
        $kernel = $this->bootKernel(['agent_public_jwk' => $agentPublic->toJwk()]);
        $this->bootstrapAndGenerateKey($kernel);

        $cardResponse = $kernel->handle(Request::create('https://shop.example/.well-known/agent-card.json', 'GET'));
        self::assertSame(200, $cardResponse->getStatusCode());
        $card = json_decode((string) $cardResponse->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($card);
        self::assertSame('https://shop.example/ucp/a2a', $card['url']);
        self::assertSame('0.3.0', $card['protocolVersion'], 'protocolVersion names the A2A release, not the UCP one');
        self::assertIsArray($card['capabilities']);
        self::assertIsArray($card['capabilities']['extensions']);
        self::assertIsArray($card['capabilities']['extensions'][0]);
        self::assertSame('https://ucp.dev/2026-08-25/specification/reference', $card['capabilities']['extensions'][0]['uri']);

        $rpcBody = json_encode([
            'jsonrpc' => '2.0',
            'id' => 'req-99',
            'method' => 'message/send',
            'params' => [
                'message' => [
                    'role' => 'user',
                    'kind' => 'message',
                    'messageId' => 'm-1',
                    'contextId' => 'c-1',
                    'parts' => [
                        [
                            'kind' => 'data',
                            'data' => [
                                'a2a.ucp.action' => 'create_cart',
                                'a2a.ucp.payload' => ['line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]]],
                            ],
                        ],
                    ],
                ],
            ],
        ], \JSON_THROW_ON_ERROR);

        $unauth = $kernel->handle(Request::create(
            'https://shop.example/ucp/a2a',
            'POST',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_UCP_AGENT' => 'profile="https://agent.example/.well-known/ucp"',
            ],
            $rpcBody,
        ));
        self::assertSame(401, $unauth->getStatusCode());
        $unauthBody = json_decode((string) $unauth->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($unauthBody);
        self::assertSame('2.0', $unauthBody['jsonrpc']);
        self::assertSame('req-99', $unauthBody['id']);
        self::assertIsArray($unauthBody['error']);
        self::assertSame(-32000, $unauthBody['error']['code']);

        $a2aRequest = new HttpRequest(
            'POST',
            'https://shop.example/ucp/a2a',
            [
                'content-type' => 'application/json',
                'ucp-agent' => 'profile="https://agent.example/.well-known/ucp"',
                'x-a2a-extensions' => 'https://ucp.dev/2026-08-25/specification/reference',
            ],
            [],
            $rpcBody,
        );
        $signedHeaders = (new Rfc9421RequestSigner(new SystemClock()))->sign($a2aRequest, $agentKey);

        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach (array_merge($a2aRequest->headers, $signedHeaders) as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $ok = $kernel->handle(Request::create('https://shop.example/ucp/a2a', 'POST', [], [], [], $server, $rpcBody));
        self::assertSame(200, $ok->getStatusCode(), (string) $ok->getContent());
        $okBody = json_decode((string) $ok->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($okBody);
        self::assertSame('req-99', $okBody['id']);
        self::assertIsArray($okBody['result']);
        self::assertIsArray($okBody['result']['parts']);
        self::assertIsArray($okBody['result']['parts'][0]);
        self::assertIsArray($okBody['result']['parts'][0]['data']);
        self::assertIsArray($okBody['result']['parts'][0]['data']['a2a.ucp.response']);
        self::assertSame('cart_1', $okBody['result']['parts'][0]['data']['a2a.ucp.response']['id']);
    }

    /**
     * Through the whole kernel, not the dispatch stage alone: the negotiation and idempotency
     * stages run first, and resolving the message there refused it before dispatch could answer.
     */
    #[Test]
    public function a2aTextOnlyMessageSendIsAnsweredThroughTheWholeKernel(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk()]);
        $this->bootstrapAndGenerateKey($kernel);

        $rpcBody = json_encode([
            'jsonrpc' => '2.0',
            'id' => 'req-7',
            'method' => 'message/send',
            'params' => ['message' => [
                'role' => 'user',
                'kind' => 'message',
                'messageId' => 'm-2',
                'contextId' => 'c-2',
                'parts' => [['kind' => 'text', 'text' => 'jacket']],
            ]],
        ], \JSON_THROW_ON_ERROR);
        $a2aRequest = new HttpRequest(
            'POST',
            'https://shop.example/ucp/a2a',
            [
                'content-type' => 'application/json',
                'ucp-agent' => 'profile="https://agent.example/.well-known/ucp"',
                'x-a2a-extensions' => 'https://ucp.dev/2026-08-25/specification/reference',
            ],
            [],
            $rpcBody,
        );
        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach (array_merge($a2aRequest->headers, (new Rfc9421RequestSigner(new SystemClock()))->sign($a2aRequest, $agentKey)) as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $response = $kernel->handle(Request::create('https://shop.example/ucp/a2a', 'POST', [], [], [], $server, $rpcBody));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $body = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('req-7', $body['id']);
        self::assertArrayNotHasKey('error', $body);
        self::assertIsArray($body['result']);
        self::assertSame('agent', $body['result']['role']);
        self::assertIsArray($body['result']['parts']);
        self::assertIsArray($body['result']['parts'][0]);
        self::assertSame('text', $body['result']['parts'][0]['kind']);
    }

    #[Test]
    public function aHostCanInjectThePublishedSigningKeysResolver(): void
    {
        $kernel = $this->bootKernel();
        $this->bootstrapAndGenerateKey($kernel);

        $resolver = $kernel->getContainer()->get(PublishedSigningKeysResolver::class);

        self::assertInstanceOf(PublishedSigningKeysResolver::class, $resolver);
        $directory = $resolver->resolve('https://shop.example/', null);
        self::assertSame('https://shop.example/.well-known/ucp', $directory->uri);
        self::assertSame(['default'], array_map(static fn ($published): string => $published->kid, $directory->keys));
    }

    #[Test]
    public function embeddedAlwaysSetsCspFrameAncestorsWithoutXFrameOptionsAndEnforcesCors(): void
    {
        $kernel = $this->bootKernel();

        $noOrigin = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/chk_1', 'GET'));
        self::assertSame(200, $noOrigin->getStatusCode());
        self::assertSame("frame-ancestors 'self' https://host.example", $noOrigin->headers->get('Content-Security-Policy'));
        self::assertFalse($noOrigin->headers->has('X-Frame-Options'));

        $paymentAction = $kernel->handle(Request::create(
            'https://shop.example/ucp/embedded/payment-action/act_3ds',
            'GET',
            [],
            [],
            [],
            ['HTTP_ORIGIN' => 'https://host.example'],
        ));
        self::assertSame(200, $paymentAction->getStatusCode());
        self::assertSame('https://host.example', $paymentAction->headers->get('Access-Control-Allow-Origin'));

        $denied = $kernel->handle(Request::create(
            'https://shop.example/ucp/embedded/cart/c1',
            'GET',
            [],
            [],
            [],
            ['HTTP_ORIGIN' => 'https://evil.example'],
        ));
        self::assertSame(403, $denied->getStatusCode());
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: ?string, 3: int, 4?: array<string, mixed>}>
     */
    public static function everyEmbeddedResponse(): iterable
    {
        yield 'primary page' => ['GET', 'https://shop.example/ucp/embedded/checkout/chk_1?ec_auth=secret', null, 200];
        yield 'versioned page' => ['GET', 'https://shop.example/ucp/2026-04-08/embedded/cart/cart-1?ec_auth=secret', 'https://host.example', 200];
        yield 'preflight' => ['OPTIONS', 'https://shop.example/ucp/embedded/checkout/chk_1', 'https://host.example', 204];
        yield 'versioned preflight' => ['OPTIONS', 'https://shop.example/ucp/2026-04-08/embedded/checkout/chk_1', 'https://host.example', 204];
        yield 'origin not allowed' => ['GET', 'https://shop.example/ucp/embedded/cart/cart-1', 'https://evil.example', 403];
        yield 'version not served' => ['GET', 'https://shop.example/ucp/2026-04-08/embedded/cart/cart-1', null, 404, ['enabled_versions' => ['2026-08-25']]];
        yield 'resolver refusal' => ['GET', 'https://shop.example/ucp/embedded/cart/cart-1', null, 404, ['refusing_resolver' => true]];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('everyEmbeddedResponse')]
    public function everyEmbeddedResponseKeepsItsUrlAndBodyPrivate(string $method, string $uri, ?string $origin, int $status, array $options = []): void
    {
        $kernel = $this->bootKernel($options);

        $response = $kernel->handle(Request::create($uri, $method, server: $origin === null ? [] : ['HTTP_ORIGIN' => $origin]));

        self::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function refusalsBeforeAConfigurationExists(): iterable
    {
        yield 'transport disabled' => [['transports' => ['rest']], 'https://shop.example/ucp/embedded/cart/cart-1'];
        yield 'version not served' => [['enabled_versions' => ['2026-08-25']], 'https://shop.example/ucp/2026-04-08/embedded/cart/cart-1'];
        yield 'resolver refusal' => [['refusing_resolver' => true], 'https://shop.example/ucp/embedded/cart/cart-1'];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('refusalsBeforeAConfigurationExists')]
    public function aRefusedEmbeddedRequestStillCarriesAFrameAncestorsPolicyAndNoXFrameOptions(array $options, string $uri): void
    {
        $kernel = $this->bootKernel($options);

        $response = $kernel->handle(Request::create($uri, 'GET'));

        self::assertSame(404, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        self::assertFalse($response->headers->has('X-Frame-Options'));
    }

    #[Test]
    public function embeddedFrameAncestorsReplaceTheAllowedOriginsInTheCspOnly(): void
    {
        $kernel = $this->bootKernel(['embedded_frame_ancestors' => ['https://frame.example']]);

        $page = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/chk_1', 'GET', [], [], [], ['HTTP_ORIGIN' => 'https://host.example']));
        self::assertSame(200, $page->getStatusCode());
        self::assertSame("frame-ancestors 'self' https://frame.example", $page->headers->get('Content-Security-Policy'));
        self::assertSame('https://host.example', $page->headers->get('Access-Control-Allow-Origin'));

        $denied = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/chk_1', 'GET', [], [], [], ['HTTP_ORIGIN' => 'https://frame.example']));
        self::assertSame(403, $denied->getStatusCode());
        self::assertSame("frame-ancestors 'self' https://frame.example", $denied->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function anEmbeddedRendererReadsTheResourceThroughTheOperationBus(): void
    {
        $kernel = $this->bootKernel(['checkout' => true, 'embedded_renderer' => true, 'embedded_authenticator' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/chk_1?ec_auth=valid', 'GET', [], [], [], ['HTTP_ORIGIN' => 'https://host.example']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $page = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($page);
        $body = $page['body'];
        self::assertIsArray($body);
        $envelope = $body['ucp'];
        self::assertIsArray($envelope);
        self::assertSame(['embedded', '2026-08-25', 'https://host.example', '/ucp/embedded/checkout/chk_1', true, 'get_checkout', 'success', 'chk_1', '2026-08-25'], [$page['transport'], $page['version'], $page['origin'], $page['path'], $page['authenticated'], $page['operation'], $page['status'], $body['id'], $envelope['version']]);
        self::assertSame("frame-ancestors 'self' https://host.example", $response->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function aResourceTheProviderDoesNotFindReachesTheRendererAsABusinessOutcome(): void
    {
        $kernel = $this->bootKernel(['embedded_renderer' => true, 'embedded_authenticator' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/2026-04-08/embedded/cart/cart-9?ec_auth=valid', 'GET'));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $page = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($page);
        $body = $page['body'];
        self::assertIsArray($body);
        $messages = $body['messages'];
        self::assertIsArray($messages);
        $message = $messages[0];
        self::assertIsArray($message);
        self::assertSame(['2026-04-08', 'get_cart', 'error', 'not_found'], [$page['version'], $page['operation'], $page['status'], $message['code']]);
    }

    #[Test]
    public function withoutAnAuthenticatorAnEmbeddedReadIsRefusedWith403AndTheEmbeddedHeaders(): void
    {
        $kernel = $this->bootKernel(['checkout' => true, 'embedded_renderer' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/chk_1?ec_auth=valid', 'GET'));

        self::assertSame(403, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('"code":"access_denied"', (string) $response->getContent());
        self::assertStringNotContainsString('chk_1', (string) $response->getContent());
        self::assertSame("frame-ancestors 'self' https://host.example", $response->headers->get('Content-Security-Policy'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->has('X-Frame-Options'));
    }

    #[Test]
    public function anEmbeddedReadNoAuthenticatorAcceptsIsRefusedWith403(): void
    {
        $kernel = $this->bootKernel(['checkout' => true, 'embedded_renderer' => true, 'embedded_authenticator' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/chk_1?ec_auth=forged', 'GET'));

        self::assertSame(403, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('"code":"access_denied"', (string) $response->getContent());
    }

    #[Test]
    public function aFailingAuthenticatorIsAnInternalErrorWithTheEmbeddedHeaders(): void
    {
        $kernel = $this->bootKernel(['embedded_renderer' => true, 'embedded_authenticator' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/chk_1?ec_auth=broken', 'GET'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('"code":"internal_error"', (string) $response->getContent());
        self::assertStringNotContainsString('authenticator bug', (string) $response->getContent());
        self::assertSame("frame-ancestors 'self' https://host.example", $response->headers->get('Content-Security-Policy'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function aNotFoundARendererThrowsIsA404WithTheEmbeddedHeaders(): void
    {
        $kernel = $this->bootKernel(['embedded_renderer' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/renderer-not-found', 'GET'));

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('"code":"not_found"', (string) $response->getContent());
        self::assertSame("frame-ancestors 'self' https://host.example", $response->headers->get('Content-Security-Policy'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->has('X-Frame-Options'));
    }

    #[Test]
    public function aFailingRendererIsAnInternalErrorWithTheEmbeddedHeaders(): void
    {
        $kernel = $this->bootKernel(['embedded_renderer' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/embedded/checkout/renderer-fails', 'GET'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('"code":"internal_error"', (string) $response->getContent());
        self::assertStringNotContainsString('renderer bug', (string) $response->getContent());
        $logger = $kernel->getContainer()->get(DiagnosticLoggerInterface::class);
        self::assertInstanceOf(RecordingDiagnosticLogger::class, $logger);
        self::assertCount(1, $logger->entries);
        self::assertSame(['error', 'Embedded page failed with an internal error.'], [$logger->entries[0]['level'], $logger->entries[0]['message']]);
        self::assertInstanceOf(\RuntimeException::class, $logger->entries[0]['context']['exception'] ?? null);
        self::assertSame("frame-ancestors 'self' https://host.example", $response->headers->get('Content-Security-Policy'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function aRendererThatPassesLeavesTheDefaultEmbeddedDocument(): void
    {
        $kernel = $this->bootKernel(['embedded_renderer' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/embedded/payment-action/act_1', 'GET'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('"mode":"embedded"', (string) $response->getContent());
    }

    #[Test]
    public function oauthPkceFlowAndPermalinkRedirectWork(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $prm = $kernel->handle(Request::create('https://shop.example/.well-known/oauth-protected-resource', 'GET'));
        self::assertSame(200, $prm->getStatusCode());
        $asm = $kernel->handle(Request::create('https://shop.example/.well-known/oauth-authorization-server', 'GET'));
        self::assertSame(200, $asm->getStatusCode());
        $asmData = json_decode((string) $asm->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($asmData);
        self::assertSame(['S256'], $asmData['code_challenge_methods_supported']);

        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $auth = $kernel->handle(Request::create(
            'https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent&redirect_uri=https://agent.example/cb&code_challenge=' . rawurlencode(PkceVerifier::challengeFor($verifier)) . '&code_challenge_method=S256&state=xyz',
            'GET',
        ));
        self::assertSame(302, $auth->getStatusCode());
        $query = $this->redirectQuery($auth, 'https://agent.example/cb');
        self::assertSame('xyz', $query['state']);
        self::assertSame('https://shop.example', $query['iss']);
        self::assertIsString($query['code'] ?? null);

        $redeem = [
            'grant_type' => 'authorization_code',
            'code' => $query['code'],
            'client_id' => 'agent',
            'client_secret' => 'secret-of-agent',
            'redirect_uri' => 'https://agent.example/cb',
            'code_verifier' => $verifier,
        ];
        $token = $this->tokenRequest($kernel, $redeem);
        self::assertSame(200, $token->getStatusCode(), (string) $token->getContent());
        self::assertTrue($token->headers->hasCacheControlDirective('no-store'));
        self::assertSame(
            ['access_token' => 'token-for-buyer-1-to-agent', 'token_type' => 'Bearer', 'expires_in' => 600],
            json_decode((string) $token->getContent(), true, 512, \JSON_THROW_ON_ERROR),
        );

        $this->assertOAuthError($this->tokenRequest($kernel, $redeem), 'invalid_grant', 'Authorization code is invalid, expired, or already used.');

        $permalink = $kernel->handle(Request::create('https://shop.example/ucp/v1/permalink/sku-1:2', 'GET'));
        self::assertSame(303, $permalink->getStatusCode());
        self::assertSame('https://shop.example/cart/restored', $permalink->headers->get('Location'));
    }

    #[Test]
    public function oauthEndpointsAnswer404WithoutIdentityLinking(): void
    {
        $kernel = $this->bootKernel(['oauth_authorization' => true]);

        foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-authorization-server', '/ucp/v1/oauth/authorize'] as $path) {
            $this->assertEndpointNotFound($kernel->handle(Request::create('https://shop.example' . $path, 'GET')));
        }

        $this->assertEndpointNotFound($this->tokenRequest($kernel, ['grant_type' => 'authorization_code']));
    }

    #[Test]
    public function oauthEndpointsAnswer404WhenTheConfigurationDoesNotServeIdentityLinking(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true, 'enabled_capabilities' => [UcpCapability::Cart->value]]);

        $this->assertEndpointNotFound($kernel->handle(Request::create('https://shop.example/.well-known/oauth-authorization-server', 'GET')));
        $this->assertEndpointNotFound($this->tokenRequest($kernel, ['grant_type' => 'authorization_code']));
    }

    #[Test]
    public function withoutAnAuthorizationHookOnlyTheMetadataIsServed(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true]);

        self::assertSame(200, $kernel->handle(Request::create('https://shop.example/.well-known/oauth-authorization-server', 'GET'))->getStatusCode());
        $this->assertEndpointNotFound($kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent&redirect_uri=https://agent.example/cb', 'GET')));
        $this->assertEndpointNotFound($this->tokenRequest($kernel, ['grant_type' => 'authorization_code']));
    }

    #[Test]
    public function anUnregisteredRedirectUriIsRefusedWithoutRedirecting(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent&redirect_uri=https://attacker.example/cb&code_challenge=abc&code_challenge_method=S256', 'GET'));

        $this->assertOAuthError($response, 'invalid_request', 'redirect_uri is not registered for this client.');
        self::assertFalse($response->headers->has('Location'));
    }

    #[Test]
    public function aMissingClientOrRedirectUriIsRefusedWithoutRedirecting(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);

        $this->assertOAuthError(
            $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent', 'GET')),
            'invalid_request',
            'client_id and redirect_uri are required.',
        );
    }

    #[Test]
    public function anAuthorizationRequestWithoutS256IsReturnedToTheClientAsAnError(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent&redirect_uri=https://agent.example/cb&code_challenge=abc&code_challenge_method=plain&state=s1', 'GET'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([
            'error' => 'invalid_request',
            'error_description' => 'PKCE with code_challenge_method=S256 is required.',
            'state' => 's1',
            'iss' => 'https://shop.example',
        ], $this->redirectQuery($response, 'https://agent.example/cb'));
    }

    #[Test]
    public function anUnsupportedResponseTypeIsReturnedToTheClientAsAnError(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/authorize?response_type=token&client_id=agent&redirect_uri=https://agent.example/cb', 'GET'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame(['error' => 'unsupported_response_type', 'iss' => 'https://shop.example'], $this->redirectQuery($response, 'https://agent.example/cb'));
    }

    #[Test]
    public function aDeniedAuthorizationIsReturnedToTheClientWithItsState(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent-denied&redirect_uri=https://agent.example/cb&code_challenge=abc&code_challenge_method=S256&state=s2', 'GET'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame(
            ['error' => 'access_denied', 'error_description' => 'The buyer declined.', 'state' => 's2', 'iss' => 'https://shop.example'],
            $this->redirectQuery($response, 'https://agent.example/cb'),
        );
    }

    #[Test]
    public function anAuthorizationThatNeedsTheBuyerSendsThemToTheHostWithoutIssuingACode(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);

        $response = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent-login&redirect_uri=https://agent.example/cb&code_challenge=abc&code_challenge_method=S256', 'GET'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://shop.example/account/login', $response->headers->get('Location'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    #[Test]
    public function oauthTokenEndpointRejectsEachInvalidRequestWithTheMatchingError(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $challenge = PkceVerifier::challengeFor($verifier);

        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'refresh_token']),
            'unsupported_grant_type',
            'grant_type must be one of: authorization_code.',
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'authorization_code', 'code' => $this->authorizationCode($kernel, $challenge), 'client_id' => 'agent', 'client_secret' => 'secret-of-agent', 'code_verifier' => $verifier]),
            'invalid_request',
            'code, redirect_uri, and code_verifier are required.',
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'authorization_code', 'code' => $this->authorizationCode($kernel, $challenge), 'client_id' => 'other-agent', 'client_secret' => 'secret-of-other-agent', 'redirect_uri' => 'https://agent.example/cb', 'code_verifier' => $verifier]),
            'invalid_grant',
            'Authorization code is invalid, expired, or already used.',
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'authorization_code', 'code' => $this->authorizationCode($kernel, $challenge), 'client_id' => 'agent', 'client_secret' => 'secret-of-agent', 'redirect_uri' => 'https://attacker.example/cb', 'code_verifier' => $verifier]),
            'invalid_grant',
            'redirect_uri does not match the authorization request.',
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'authorization_code', 'code' => $this->authorizationCode($kernel, $challenge), 'client_id' => 'agent', 'client_secret' => 'secret-of-agent', 'redirect_uri' => 'https://agent.example/cb', 'code_verifier' => 'not-the-verifier-not-the-verifier-not-the-verifier']),
            'invalid_grant',
            'PKCE code_verifier verification failed.',
        );

        $states = $kernel->getContainer()->get(OAuthStateRepositoryInterface::class);
        self::assertInstanceOf(OAuthStateRepositoryInterface::class, $states);
        $states->save(new OAuthStateRecord('code-without-subject', 'agent', '{"challenge":"abc","redirect_uri":"https://agent.example/cb"}', null, time() + 60));
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'authorization_code', 'code' => 'code-without-subject', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent', 'redirect_uri' => 'https://agent.example/cb', 'code_verifier' => $verifier]),
            'invalid_grant',
            'Authorization code is invalid, expired, or already used.',
        );
    }

    #[Test]
    public function oauthTokenEndpointAcceptsAJsonBodyAndPassesTheGrantedScopeToTheHost(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $code = $this->authorizationCode($kernel, PkceVerifier::challengeFor($verifier), 'dev.ucp.shopping.order:read');

        $token = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/token', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => 'agent',
            'client_secret' => 'secret-of-agent',
            'redirect_uri' => 'https://agent.example/cb',
            'code_verifier' => $verifier,
        ], \JSON_THROW_ON_ERROR)));

        self::assertSame(200, $token->getStatusCode(), (string) $token->getContent());
        $tokenData = json_decode((string) $token->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($tokenData);
        self::assertSame('dev.ucp.shopping.order:read', $tokenData['scope']);
    }

    #[Test]
    public function oauthTokenEndpointAcceptsTheAdvertisedClientAuthenticationMethods(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $redeem = ['grant_type' => 'authorization_code', 'redirect_uri' => 'https://agent.example/cb', 'code_verifier' => $verifier];

        $basic = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/token', 'POST', $redeem + [
            'code' => $this->authorizationCode($kernel, PkceVerifier::challengeFor($verifier)),
        ], [], [], ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('agent:secret-of-agent')]));
        self::assertSame(200, $basic->getStatusCode(), (string) $basic->getContent());

        $jwt = $this->tokenRequest($kernel, $redeem + [
            'code' => $this->authorizationCode($kernel, PkceVerifier::challengeFor($verifier)),
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => 'assertion-of-agent',
        ]);
        self::assertSame(200, $jwt->getStatusCode(), (string) $jwt->getContent());
        $jwtData = json_decode((string) $jwt->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($jwtData);
        self::assertSame('token-for-buyer-1-to-agent', $jwtData['access_token']);
    }

    #[Test]
    public function oauthTokenEndpointRefusesAClientThatDoesNotAuthenticate(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);
        $redeem = ['grant_type' => 'authorization_code', 'code' => 'unused', 'redirect_uri' => 'https://agent.example/cb', 'code_verifier' => 'unused'];

        $this->assertOAuthError($this->tokenRequest($kernel, $redeem), 'invalid_client', 'Client authentication is required.', 401);
        $this->assertOAuthError(
            $this->tokenRequest($kernel, $redeem + ['client_id' => 'agent']),
            'invalid_client',
            'Client authentication method none is not supported.',
            401,
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, $redeem + ['client_id' => 'agent', 'client_secret' => 'wrong']),
            'invalid_client',
            'Client authentication failed.',
            401,
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, $redeem + ['client_secret' => 'secret-of-agent']),
            'invalid_client',
            'client_id is required with client_secret.',
            401,
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, $redeem + ['client_id' => 'other-agent', 'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer', 'client_assertion' => 'assertion-of-agent']),
            'invalid_client',
            'client_id does not match the authenticated client.',
            401,
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, $redeem + ['client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:saml2-bearer', 'client_assertion' => 'assertion-of-agent']),
            'invalid_client',
            'client_assertion must be a JWT with client_assertion_type urn:ietf:params:oauth:client-assertion-type:jwt-bearer.',
            401,
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, $redeem + ['client_id' => 'agent', 'client_secret' => 'secret-of-agent', 'client_assertion' => 'assertion-of-agent']),
            'invalid_request',
            'Use exactly one client authentication method.',
        );
    }

    #[Test]
    public function oauthTokenEndpointRedeemsARefreshTokenThroughTheHostHook(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true, 'advertise_refresh' => true, 'oauth_refresh' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $token = $this->tokenRequest($kernel, ['grant_type' => 'refresh_token', 'refresh_token' => 'refresh-of-agent', 'scope' => 'dev.ucp.shopping.order:read', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent']);

        self::assertSame(200, $token->getStatusCode(), (string) $token->getContent());
        self::assertTrue($token->headers->hasCacheControlDirective('no-store'));
        $tokenData = json_decode((string) $token->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($tokenData);
        self::assertSame('refreshed-token-to-agent', $tokenData['access_token']);
        self::assertSame('dev.ucp.shopping.order:read', $tokenData['scope']);
    }

    #[Test]
    public function oauthTokenEndpointRejectsEachInvalidRefreshRequestWithTheMatchingError(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true, 'advertise_refresh' => true, 'oauth_refresh' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'refresh_token', 'refresh_token' => 'refresh-of-agent']),
            'invalid_client',
            'Client authentication is required.',
            401,
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'refresh_token', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent']),
            'invalid_request',
            'refresh_token is required.',
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'refresh_token', 'refresh_token' => 'refresh-of-agent', 'client_id' => 'other-agent', 'client_secret' => 'secret-of-other-agent']),
            'invalid_grant',
            'Refresh token is invalid, expired, revoked, or was issued to another client.',
        );
        $this->assertOAuthError(
            $this->tokenRequest($kernel, ['grant_type' => 'password', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent']),
            'unsupported_grant_type',
            'grant_type must be one of: authorization_code, refresh_token.',
        );
    }

    #[Test]
    public function oauthTokenEndpointRefusesTheRefreshGrantWithoutTheHookOrWithoutAdvertisingIt(): void
    {
        $refresh = ['grant_type' => 'refresh_token', 'refresh_token' => 'refresh-of-agent', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent'];

        $hookOnly = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true, 'oauth_refresh' => true]);
        $this->bootstrapAndGenerateKey($hookOnly);
        $this->assertOAuthError($this->tokenRequest($hookOnly, $refresh), 'unsupported_grant_type', 'grant_type must be one of: authorization_code.');

        $advertisedOnly = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true, 'advertise_refresh' => true]);
        $this->bootstrapAndGenerateKey($advertisedOnly);
        $this->assertOAuthError($this->tokenRequest($advertisedOnly, $refresh), 'unsupported_grant_type', 'grant_type must be one of: authorization_code.');
    }

    #[Test]
    public function oauthRevocationEndpointRevokesForTheAuthenticatedClient(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $revoked = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/revoke', 'POST', ['token' => 'token-of-agent', 'token_type_hint' => 'refresh_token'], [], [], ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('agent:secret-of-agent')]));
        self::assertSame(200, $revoked->getStatusCode(), (string) $revoked->getContent());
        self::assertSame('', $revoked->getContent());
        self::assertTrue($revoked->headers->hasCacheControlDirective('no-store'));

        $unknownHint = $this->revocationRequest($kernel, ['token' => 'unknown-token', 'token_type_hint' => 'id_token', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent']);
        self::assertSame(200, $unknownHint->getStatusCode(), (string) $unknownHint->getContent());
    }

    #[Test]
    public function oauthRevocationEndpointRejectsEachInvalidRequestWithTheMatchingError(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $this->assertOAuthError($this->revocationRequest($kernel, ['token' => 'token-of-agent']), 'invalid_client', 'Client authentication is required.', 401);
        $this->assertOAuthError(
            $this->revocationRequest($kernel, ['token' => 'token-of-agent', 'client_id' => 'agent', 'client_secret' => 'wrong']),
            'invalid_client',
            'Client authentication failed.',
            401,
        );
        $this->assertOAuthError(
            $this->revocationRequest($kernel, ['client_id' => 'agent', 'client_secret' => 'secret-of-agent']),
            'invalid_request',
            'token is required.',
        );
        $this->assertOAuthError(
            $this->revocationRequest($kernel, ['token' => 'token-of-agent', 'client_id' => 'other-agent', 'client_secret' => 'secret-of-other-agent']),
            'invalid_grant',
            'The token was issued to another client.',
        );
        $this->assertOAuthError(
            $this->revocationRequest($kernel, ['token' => 'self-contained', 'token_type_hint' => 'access_token', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent']),
            'unsupported_token_type',
            'This token type cannot be revoked.',
        );
    }

    #[Test]
    public function oauthRevocationEndpointIsNotServedWithoutTheHostAuthorization(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $this->assertEndpointNotFound($this->revocationRequest($kernel, ['token' => 'token-of-agent', 'client_id' => 'agent', 'client_secret' => 'secret-of-agent']));
    }

    #[Test]
    public function oauthTokenEndpointChallengesAFailedBasicAuthentication(): void
    {
        $kernel = $this->bootKernel(['identity_linking' => true, 'oauth_authorization' => true]);
        $this->bootstrapAndGenerateKey($kernel);
        $redeem = ['grant_type' => 'authorization_code', 'code' => 'unused', 'redirect_uri' => 'https://agent.example/cb', 'code_verifier' => 'unused'];

        $wrong = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/token', 'POST', $redeem, [], [], ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('agent:wrong')]));
        $this->assertOAuthError($wrong, 'invalid_client', 'Client authentication failed.', 401);
        self::assertSame('Basic realm="https://shop.example"', $wrong->headers->get('WWW-Authenticate'));

        $malformed = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/token', 'POST', $redeem, [], [], ['HTTP_AUTHORIZATION' => 'Basic not-base64!']));
        $this->assertOAuthError($malformed, 'invalid_client', 'The Basic authorization header is malformed.', 401);
        self::assertSame('Basic realm="https://shop.example"', $malformed->headers->get('WWW-Authenticate'));

        $mismatch = $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/token', 'POST', $redeem + ['client_id' => 'other-agent'], [], [], ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('agent:secret-of-agent')]));
        $this->assertOAuthError($mismatch, 'invalid_client', 'client_id does not match the authenticated client.', 401);
    }

    #[Test]
    public function aVersionedPermalinkRedirectsForAServedVersionAndAnswers404ForAnUnservedOne(): void
    {
        $kernel = $this->bootKernel(['enabled_versions' => ['2026-08-25']]);

        $router = $kernel->getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertNotNull($router->getRouteCollection()->get('ucp_permalink_2026_04_08'));

        $served = $kernel->handle(Request::create('https://shop.example/ucp/2026-08-25/v1/permalink/sku-1:2', 'GET'));
        self::assertSame(303, $served->getStatusCode(), (string) $served->getContent());
        self::assertSame('https://shop.example/cart/restored', $served->headers->get('Location'));

        $this->assertEndpointNotFound($kernel->handle(Request::create('https://shop.example/ucp/2026-04-08/v1/permalink/sku-1:2', 'GET')));
    }

    #[Test]
    public function discoveryLetsPlatformsCacheTheProfileForTheConfiguredMaxAge(): void
    {
        $kernel = $this->bootKernel(['profile_cache_max_age' => 900]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle(Request::create('https://shop.example/.well-known/ucp', 'GET'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('max-age=900, public', $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function aLoyaltyProviderAddsTheLoyaltyMapToACartResponse(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'loyalty' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->signedJsonRequest('https://shop.example/ucp/v1/carts', [
            'line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]],
            'context' => ['eligibility' => ['com.example.gold']],
        ], $agentKey));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $payload = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertIsArray($payload['loyalty']);
        self::assertIsArray($payload['loyalty']['com.example.gold']);
        self::assertSame('Gold Club', $payload['loyalty']['com.example.gold']['name']);
    }

    #[Test]
    public function completingACheckoutWithTwoInstrumentsWithoutSplitPaymentsIsRefused(): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'checkout' => true]);
        $this->bootstrapAndGenerateKey($kernel);

        $instrument = static fn (string $id): array => ['id' => $id, 'handler_id' => 'psp', 'type' => 'card', 'credential' => ['type' => 'token', 'token' => 'tok_' . $id]];
        $response = $kernel->handle($this->signedJsonRequest('https://shop.example/ucp/v1/checkout-sessions/chk_1/complete', [
            'payment' => ['instruments' => [$instrument('pi_1'), $instrument('pi_2')]],
        ], $agentKey));

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('"code":"invalid_request"', (string) $response->getContent());
        self::assertStringContainsString('split_payments capability to be negotiated', (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function primaryVersions(): iterable
    {
        yield '2026-08-25' => ['2026-08-25'];
        yield '2026-04-08' => ['2026-04-08'];
    }

    #[Test]
    #[DataProvider('primaryVersions')]
    public function aFieldTheOperationOmitsIsNotValidatedOnCreate(string $version): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'checkout' => true, 'primary_version' => $version]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->signedJsonRequest('https://shop.example/ucp/v1/checkout-sessions', [
            'line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]],
            'currency' => 42,
        ], $agentKey));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    #[Test]
    #[DataProvider('primaryVersions')]
    public function aFieldTheOperationRequiresIsStillRequiredOnCreate(string $version): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'checkout' => true, 'primary_version' => $version]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->signedJsonRequest('https://shop.example/ucp/v1/checkout-sessions', [
            'buyer' => ['email' => 'buyer@example.com'],
        ], $agentKey));

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('The required properties (line_items) are missing', (string) $response->getContent());
    }

    #[Test]
    #[DataProvider('primaryVersions')]
    public function anEmptyObjectMemberIsAcceptedAsAnObject(string $version): void
    {
        $agentKey = (new DefaultSigningKeyManager())->generate('agent-1', SignatureAlgorithm::Es256);
        $kernel = $this->bootKernel(['agent_public_jwk' => (new DefaultSigningKeyManager())->toPublicKey($agentKey)->toJwk(), 'checkout' => true, 'primary_version' => $version]);
        $this->bootstrapAndGenerateKey($kernel);

        $response = $kernel->handle($this->signedJsonRequest('https://shop.example/ucp/v1/checkout-sessions', [
            'line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]],
            'buyer' => new \stdClass(),
        ], $agentKey));

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
    }

    #[Test]
    public function ap2IsAdvertisedOnlyWhenEnabledAndAKeysProviderExists(): void
    {
        $enabled = $this->bootKernel(['checkout' => true, 'ap2' => true, 'ap2_enabled' => true]);
        $this->bootstrapAndGenerateKey($enabled);
        self::assertContains('dev.ucp.common.payment.ap2_mandate', $this->advertisedCapabilities($enabled));

        $disabled = $this->bootKernel(['checkout' => true, 'ap2' => true, 'ap2_enabled' => false]);
        $this->bootstrapAndGenerateKey($disabled);
        $advertised = $this->advertisedCapabilities($disabled);
        self::assertContains('dev.ucp.shopping.checkout', $advertised);
        self::assertNotContains('dev.ucp.common.payment.ap2_mandate', $advertised);

        $withoutKeys = $this->bootKernel(['checkout' => true, 'ap2_enabled' => true]);
        $this->bootstrapAndGenerateKey($withoutKeys);
        self::assertNotContains('dev.ucp.common.payment.ap2_mandate', $this->advertisedCapabilities($withoutKeys));
    }

    #[Test]
    public function generateCommandDefaultsToTheConfiguredAlgorithm(): void
    {
        $kernel = $this->bootKernel(['signing_key_algorithm' => 'ES384']);
        self::assertSame(0, $this->commandTester($kernel, StorageBootstrapCommand::class)->execute([]));

        $generate = $this->commandTester($kernel, SigningKeyGenerateCommand::class);
        self::assertSame(0, $generate->execute(['--kid' => 'k-384']));
        self::assertStringContainsString('Generated signing key k-384 (ES384)', $generate->getDisplay());

        $show = $this->commandTester($kernel, SigningKeyShowPublicCommand::class);
        self::assertSame(0, $show->execute(['--kid' => 'k-384']));
        self::assertStringContainsString('"P-384"', $show->getDisplay());
    }

    #[Test]
    public function allCliCommandsExecuteCleanly(): void
    {
        $kernel = $this->bootKernel();

        $bootstrap = $this->commandTester($kernel, StorageBootstrapCommand::class);
        self::assertSame(0, $bootstrap->execute([]));

        $generate = $this->commandTester($kernel, SigningKeyGenerateCommand::class);
        self::assertSame(0, $generate->execute(['--kid' => 'k-ed', '--alg' => 'Ed25519']));
        self::assertStringContainsString('Thumbprint (RFC 7638)', $generate->getDisplay());

        $list = $this->commandTester($kernel, SigningKeyListCommand::class);
        self::assertSame(0, $list->execute([]));
        self::assertStringContainsString('k-ed', $list->getDisplay());

        $show = $this->commandTester($kernel, SigningKeyShowPublicCommand::class);
        self::assertSame(0, $show->execute(['--kid' => 'k-ed']));
        self::assertStringContainsString('"Ed25519"', $show->getDisplay());

        $validate = $this->commandTester($kernel, ProfileValidateCommand::class);
        self::assertSame(0, $validate->execute([]), $validate->getDisplay());
        self::assertStringContainsString('[OK] UCP 2026-08-25', $validate->getDisplay());
        self::assertStringContainsString('[OK] UCP 2026-04-08', $validate->getDisplay());

        $retire = $this->commandTester($kernel, SigningKeyRetireCommand::class);
        self::assertSame(0, $retire->execute(['kid' => 'k-ed', '--grace-seconds' => '60']));

        $cleanup = $this->commandTester($kernel, StorageCleanupCommand::class);
        self::assertSame(0, $cleanup->execute([]));

        $delete = $this->commandTester($kernel, SigningKeyDeleteCommand::class);
        self::assertSame(0, $delete->execute(['kid' => 'k-ed']));

        $dev = $this->commandTester($kernel, DevRequestCommand::class);
        self::assertSame(0, $dev->execute(['method' => 'GET', 'path' => '/ucp/v1/carts/unknown']));
    }

    #[Test]
    public function devRequestCommandRejectsAnUnknownTransport(): void
    {
        $dev = $this->commandTester($this->bootKernel(), DevRequestCommand::class);

        self::assertSame(1, $dev->execute(['method' => 'GET', 'path' => '/ucp/v1/carts/c1', '--transport' => 'grpc']));
        self::assertStringContainsString('Unknown transport. Expected rest or a2a.', $dev->getDisplay());
    }

    #[Test]
    public function devRequestCommandRejectsAnUnknownSpecVersion(): void
    {
        $dev = $this->commandTester($this->bootKernel(), DevRequestCommand::class);

        self::assertSame(1, $dev->execute(['method' => 'GET', 'path' => '/ucp/v1/carts/c1', '--spec-version' => '1999-01-01']));
        self::assertStringContainsString('Unknown protocol version "1999-01-01".', $dev->getDisplay());
    }

    #[Test]
    public function devRequestCommandDispatchesAtTheRequestedSpecVersionWithExtraHeaders(): void
    {
        $dev = $this->commandTester($this->bootKernel(), DevRequestCommand::class);

        $exitCode = $dev->execute([
            'method' => 'get',
            'path' => 'ucp/v1/carts/unknown',
            '--spec-version' => ' 2026-04-08 ',
            '--header' => ['X-Trace-Id: trace-1', 'not-a-header'],
        ]);

        self::assertSame(0, $exitCode, $dev->getDisplay());
        self::assertMatchesRegularExpression('/^HTTP \d{3}$/m', $dev->getDisplay());
    }

    private function authorizationCode(BundleTestKernel $kernel, string $challenge, string $scope = ''): string
    {
        $auth = $kernel->handle(Request::create(
            'https://shop.example/ucp/v1/oauth/authorize?response_type=code&client_id=agent&redirect_uri=https://agent.example/cb&code_challenge_method=S256&code_challenge=' . rawurlencode($challenge) . '&scope=' . rawurlencode($scope),
            'GET',
        ));
        $query = $this->redirectQuery($auth, 'https://agent.example/cb');
        self::assertIsString($query['code'] ?? null);

        return $query['code'];
    }

    /**
     * @return array<mixed>
     */
    private function redirectQuery(Response $response, string $redirectUri): array
    {
        $location = (string) $response->headers->get('Location');
        self::assertStringStartsWith($redirectUri . '?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * @param array<string, string> $params
     */
    private function tokenRequest(BundleTestKernel $kernel, array $params): Response
    {
        return $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/token', 'POST', $params));
    }

    /**
     * @param array<string, string> $params
     */
    private function revocationRequest(BundleTestKernel $kernel, array $params): Response
    {
        return $kernel->handle(Request::create('https://shop.example/ucp/v1/oauth/revoke', 'POST', $params));
    }

    private function assertOAuthError(Response $response, string $error, string $description, int $status = 400): void
    {
        self::assertSame($status, $response->getStatusCode());
        $body = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(['error' => $error, 'error_description' => $description], $body);
    }

    private function assertEndpointNotFound(Response $response): void
    {
        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('endpoint_not_found', (string) $response->getContent());
    }

    /**
     * @param class-string<\Symfony\Component\Console\Command\Command> $commandClass
     */
    private function commandTester(BundleTestKernel $kernel, string $commandClass): CommandTester
    {
        $command = $kernel->getContainer()->get($commandClass);
        self::assertInstanceOf(\Symfony\Component\Console\Command\Command::class, $command);

        return new CommandTester($command);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function bootKernel(array $options = []): BundleTestKernel
    {
        $cacheDir = sys_get_temp_dir() . '/ucp-bundle-test-' . bin2hex(random_bytes(6));
        $kernel = new BundleTestKernel($cacheDir, $options);
        $kernel->boot();
        $this->kernel = $kernel;

        return $kernel;
    }

    /**
     * A cart request the agent signed for $publicUri, arriving from 127.0.0.1 at the internal
     * address with the proxy headers that map it back to $publicUri.
     */
    /**
     * @param array<string, string> $headers further headers, signed with the rest
     */
    private function proxiedCartRequestSignedFor(string $publicUri, ManagedSigningKey $agentKey, ?string $nonce = null, array $headers = []): Request
    {
        $body = json_encode(['line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]]], \JSON_THROW_ON_ERROR);
        $publicRequest = new HttpRequest(
            'POST',
            $publicUri,
            [
                'content-type' => 'application/json',
                'ucp-agent' => 'profile="https://agent.example/.well-known/ucp"',
                'idempotency-key' => 'idem-1',
            ] + $headers,
            [],
            $body,
        );
        $signedHeaders = (new Rfc9421RequestSigner(new SystemClock()))->sign($publicRequest, $agentKey, nonce: $nonce);

        $server = [
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'shop.example',
            'HTTP_X_FORWARDED_PREFIX' => '/de',
            'CONTENT_TYPE' => 'application/json',
        ];
        foreach (array_merge($publicRequest->headers, $signedHeaders) as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return Request::create('http://internal.local/ucp/v1/carts', 'POST', [], [], [], $server, $body);
    }

    /**
     * The request as Shopware's `RequestTransformer` hands it on: the sales-channel prefix is
     * stripped from `REQUEST_URI` and the original path survives only as a request attribute.
     */
    private function prefixStrippedCartRequestSignedFor(string $publicUri, ManagedSigningKey $agentKey): Request
    {
        $request = $this->proxiedCartRequestSignedFor($publicUri, $agentKey);
        $request->headers->remove('X-Forwarded-Prefix');
        $request->attributes->set(OriginalRequestUriExtractor::ATTRIBUTE, (string) parse_url($publicUri, \PHP_URL_PATH));

        return $request;
    }

    /**
     * @param array<string, mixed> $rpc
     */
    private function signedA2aRequest(array $rpc, ManagedSigningKey $agentKey): Request
    {
        $body = json_encode($rpc, \JSON_THROW_ON_ERROR);
        $request = new HttpRequest(
            'POST',
            'https://shop.example/ucp/a2a',
            [
                'content-type' => 'application/json',
                'ucp-agent' => 'profile="https://agent.example/.well-known/ucp"',
                'x-a2a-extensions' => 'https://ucp.dev/2026-08-25/specification/reference',
            ],
            [],
            $body,
        );

        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach (array_merge($request->headers, (new Rfc9421RequestSigner(new SystemClock()))->sign($request, $agentKey)) as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return Request::create('https://shop.example/ucp/a2a', 'POST', [], [], [], $server, $body);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function signedJsonRequest(string $uri, array $body, ManagedSigningKey $agentKey): Request
    {
        $content = json_encode($body, \JSON_THROW_ON_ERROR);
        $request = new HttpRequest(
            'POST',
            $uri,
            [
                'content-type' => 'application/json',
                'ucp-agent' => 'profile="https://agent.example/.well-known/ucp"',
                'idempotency-key' => bin2hex(random_bytes(8)),
            ],
            [],
            $content,
        );

        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach (array_merge($request->headers, (new Rfc9421RequestSigner(new SystemClock()))->sign($request, $agentKey)) as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return Request::create($uri, 'POST', [], [], [], $server, $content);
    }

    /**
     * @return list<string>
     */
    private function advertisedCapabilities(BundleTestKernel $kernel): array
    {
        $response = $kernel->handle(Request::create('https://shop.example/.well-known/ucp', 'GET'));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $profile = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($profile);
        self::assertIsArray($profile['ucp']);
        self::assertIsArray($profile['ucp']['capabilities']);

        return array_map('strval', array_keys($profile['ucp']['capabilities']));
    }

    private function bootstrapAndGenerateKey(BundleTestKernel $kernel): void
    {
        $bootstrapper = $kernel->getContainer()->get(SchemaBootstrapper::class);
        self::assertInstanceOf(SchemaBootstrapper::class, $bootstrapper);
        $bootstrapper->ensureSchema();

        $repo = $kernel->getContainer()->get(ManagedSigningKeyRepositoryInterface::class);
        self::assertInstanceOf(ManagedSigningKeyRepositoryInterface::class, $repo);
        $manager = new DefaultSigningKeyManager();
        $key = $manager->generate('default', SignatureAlgorithm::Es256);
        $repo->save(new SigningKeyRecord(
            $key->kid,
            $key->publicKeyPem,
            $key->privateKeyPem,
            $key->algorithm->value,
            'EC',
            'sig',
            \Ucp\Sdk\Repository\Record\SigningKeyStatus::Active,
            'P-256',
            time(),
        ));
    }

    private function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item instanceof \SplFileInfo) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
        }

        @rmdir($dir);
    }
}

/** @internal */
final class BundleTestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly string $testCacheDir,
        private readonly array $options = [],
    ) {
        parent::__construct('test_' . bin2hex(random_bytes(4)), false);
    }

    public function registerBundles(): iterable
    {
        return [
            new FrameworkBundle(),
            new UcpSdkBundle(),
        ];
    }

    public function getCacheDir(): string
    {
        return $this->testCacheDir . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->testCacheDir . '/log';
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'test-secret',
            'test' => false,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => false],
            // Request::create() comes from 127.0.0.1.
            ...(($this->options['trust_local_proxy'] ?? false) === true ? [
                'trusted_proxies' => '127.0.0.1',
                'trusted_headers' => ['x-forwarded-proto', 'x-forwarded-host', 'x-forwarded-port', 'x-forwarded-prefix'],
            ] : []),
        ]);

        $baseUri = is_string($this->options['base_uri'] ?? null) ? $this->options['base_uri'] : 'https://shop.example';

        $container->loadFromExtension('ucp_sdk', [
            'protocol' => [
                'base_uri' => $baseUri,
                'primary_version' => is_string($this->options['primary_version'] ?? null) ? $this->options['primary_version'] : '2026-08-25',
                'enabled_versions' => is_array($this->options['enabled_versions'] ?? null) ? $this->options['enabled_versions'] : ['2026-08-25', '2026-04-08'],
                'enabled_capabilities' => is_array($this->options['enabled_capabilities'] ?? null) ? $this->options['enabled_capabilities'] : [],
            ],
            'security' => [
                'signature_policy' => is_string($this->options['signature_policy'] ?? null) ? $this->options['signature_policy'] : 'strict',
                'response_signing_enabled' => true,
                'platform_policy' => 'listed',
                'allowed_profile_hosts' => ['agent.example'],
                'allowed_agent_domains' => ['agent.example'],
                'ap2_enabled' => ($this->options['ap2_enabled'] ?? false) === true,
            ],
            'discovery' => [
                'profile_cache_max_age' => is_int($this->options['profile_cache_max_age'] ?? null) ? $this->options['profile_cache_max_age'] : 300,
            ],
            'transport' => [
                'enabled' => is_array($this->options['transports'] ?? null) ? $this->options['transports'] : ['rest', 'a2a', 'embedded'],
                'allowed_embedded_origins' => ['https://host.example'],
                'embedded_frame_ancestors' => is_array($this->options['embedded_frame_ancestors'] ?? null) ? $this->options['embedded_frame_ancestors'] : [],
            ],
            'signing_keys' => [
                'algorithm' => is_string($this->options['signing_key_algorithm'] ?? null) ? $this->options['signing_key_algorithm'] : 'ES256',
            ],
            'storage' => [
                'dsn' => 'sqlite:///:memory:',
                'encryption_secret' => 'test-bundle-encryption-secret',
            ],
        ]);

        $container->register(CartProviderInterface::class, FakeCartProvider::class)->setPublic(true);
        $container->register(PermalinkProviderInterface::class, FakePermalinkProvider::class)->setPublic(true);

        if (($this->options['loyalty'] ?? false) === true) {
            $container->register(LoyaltyProviderInterface::class, FakeLoyaltyProvider::class);
        }

        if (($this->options['checkout'] ?? false) === true) {
            $container->register(CheckoutProviderInterface::class, FakeCheckoutProvider::class);
        }

        if (($this->options['embedded_renderer'] ?? false) === true) {
            $container->register(ReadingEmbeddedPageRenderer::class)->addTag('ucp_sdk.embedded_renderer');
            $container->register(DiagnosticLoggerInterface::class, RecordingDiagnosticLogger::class)->setPublic(true);
        }

        if (($this->options['embedded_authenticator'] ?? false) === true) {
            $container->register(TokenEmbeddedPageAuthenticator::class)->setAutoconfigured(true);
        }

        if (($this->options['ap2'] ?? false) === true) {
            $container->register(CheckoutAp2KeysInterface::class, FakeAp2Keys::class);
        }

        if (($this->options['identity_linking'] ?? false) === true) {
            $container->register(IdentityLinkingProviderInterface::class, FakeIdentityLinkingProvider::class)
                ->setArguments([($this->options['advertise_refresh'] ?? false) === true, ($this->options['gate_cart'] ?? false) === true]);
        }

        if (($this->options['oauth_authorization'] ?? false) === true) {
            $container->register(IdentityLinkingAuthorizationInterface::class, FakeIdentityLinkingAuthorization::class);
        }

        if (($this->options['token_verifier'] ?? false) === true) {
            $container->register(FakeIdentityLinkingTokenVerifier::class);
        }

        if (($this->options['oauth_refresh'] ?? false) === true) {
            $container->register(IdentityLinkingRefreshInterface::class, FakeIdentityLinkingRefresh::class);
        }

        if (($this->options['original_request_uri'] ?? false) === true) {
            $container->register(RequestUriExtractorInterface::class, OriginalRequestUriExtractor::class);
            $container->register(UriRecordingRuntimeConfigResolver::class)
                ->setArguments([new Reference(RuntimeConfig::class)])
                ->setPublic(true);
            $container->setAlias(RuntimeConfigResolverInterface::class, UriRecordingRuntimeConfigResolver::class);
        }

        if (($this->options['refusing_resolver'] ?? false) === true) {
            $container->register(RefusingRuntimeConfigResolver::class)->setPublic(true);
            $container->setAlias(RuntimeConfigResolverInterface::class, RefusingRuntimeConfigResolver::class);
        }

        $agentPublicJwk = is_array($this->options['agent_public_jwk'] ?? null) ? $this->options['agent_public_jwk'] : null;
        $container->register(FakeAgentProfileFetcher::class)
            ->setArguments([$agentPublicJwk])
            ->setPublic(true);
        $container->setAlias(AgentProfileFetcherInterface::class, FakeAgentProfileFetcher::class)->setPublic(true);
        $container->register(FakeAgentKeyDirectoryFetcher::class)
            ->setArguments([is_array($this->options['key_directories'] ?? null) ? $this->options['key_directories'] : []]);
        $container->setAlias(AgentKeyDirectoryFetcherInterface::class, FakeAgentKeyDirectoryFetcher::class);

        $container->addCompilerPass(new class () implements \Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach ([
                    SchemaBootstrapper::class,
                    SchemaValidatorInterface::class,
                    ManagedSigningKeyRepositoryInterface::class,
                    OAuthStateRepositoryInterface::class,
                    'ucp_sdk.storage.connection',
                    StorageBootstrapCommand::class,
                    StorageCleanupCommand::class,
                    SigningKeyGenerateCommand::class,
                    SigningKeyListCommand::class,
                    SigningKeyShowPublicCommand::class,
                    SigningKeyRetireCommand::class,
                    SigningKeyDeleteCommand::class,
                    ProfileValidateCommand::class,
                    DevRequestCommand::class,
                ] as $publicService) {
                    if ($container->hasDefinition($publicService)) {
                        $container->getDefinition($publicService)->setPublic(true);
                    } elseif ($container->hasAlias($publicService)) {
                        $container->getAlias($publicService)->setPublic(true);
                    }
                }
            }
        });
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__ . '/../../src/Resources/config/routes.php');
    }
}

/**
 * Answers with what it was handed and what `read()` returned, throws for two reserved ids and
 * passes a payment-action page on.
 *
 * @internal
 */
final class ReadingEmbeddedPageRenderer implements EmbeddedPageRendererInterface
{
    public function render(EmbeddedPage $page): ?Response
    {
        if ($page->id === 'renderer-not-found') {
            throw \Ucp\Sdk\Error\ResourceNotFoundException::forResource('checkout', $page->id);
        }

        if ($page->id === 'renderer-fails') {
            throw new \RuntimeException('renderer bug');
        }

        $result = $page->read();

        if ($result === null) {
            return null;
        }

        return new Response(Json::encode([
            'transport' => $page->context->transport->value,
            'version' => $page->context->version()->value,
            'origin' => $page->verifiedOrigin,
            'path' => $page->request->getPathInfo(),
            'authenticated' => $page->authenticated,
            'operation' => $page->operation(),
            'status' => $result->status->value,
            'body' => $result->body,
        ]), 200, ['Content-Type' => 'application/json']);
    }
}

/**
 * Accepts the page token `valid`, throws for `broken`, and checks that the page it is handed does
 * not read yet.
 *
 * @internal
 */
final class TokenEmbeddedPageAuthenticator implements EmbeddedPageAuthenticatorInterface
{
    public function authenticate(EmbeddedPage $page): bool
    {
        $token = $page->request->query->get('ec_auth');

        if ($token === 'broken') {
            throw new \RuntimeException('authenticator bug');
        }

        if ($page->authenticated) {
            throw new \LogicException('An authenticator must be handed an unauthenticated page.');
        }

        return $token === 'valid';
    }
}

/** @internal */
final class FakeCartProvider implements CartProviderInterface
{
    public function create(CartCreateCommand $command, RequestContext $context): Cart
    {
        return new Cart(
            'cart_1',
            [new LineItem('li_1', new Item('sku-1', 'Widget', 1000), 1, [new Total('subtotal', 1000), new Total('total', 1000)])],
            'USD',
            [new Total('subtotal', 1000), new Total('total', 1000)],
        );
    }

    public function get(\Ucp\Sdk\Domain\Cart\CartReference $reference, RequestContext $context): Cart
    {
        throw \Ucp\Sdk\Error\ResourceNotFoundException::forResource('cart', $reference->id);
    }

    public function update(string $id, CartUpdateCommand $command, RequestContext $context): Cart
    {
        return $this->create(new CartCreateCommand($command->lineItems), $context);
    }

    public function cancel(\Ucp\Sdk\Domain\Cart\CartReference $reference, RequestContext $context): Cart
    {
        return $this->create(new CartCreateCommand([]), $context);
    }
}

/** @internal */
final class FakeCheckoutProvider implements CheckoutProviderInterface
{
    public function create(CheckoutCreateCommand $command, RequestContext $context): Checkout
    {
        return $this->get('chk_1', $context);
    }

    public function get(string $id, RequestContext $context): Checkout
    {
        $totals = [new Total('subtotal', 1000), new Total('total', 1000)];

        return new Checkout($id, CheckoutStatus::ReadyForComplete, 'USD', [new LineItem('li_1', new Item('sku-1', 'Widget', 1000), 1, $totals)], $totals, []);
    }

    public function update(CheckoutUpdateCommand $command, RequestContext $context): Checkout
    {
        return $this->get('chk_1', $context);
    }

    public function complete(CheckoutCompleteCommand $command, RequestContext $context): Checkout
    {
        return $this->get($command->id, $context);
    }

    public function cancel(string $id, RequestContext $context): Checkout
    {
        return $this->get($id, $context);
    }
}

/** @internal */
final class FakeLoyaltyProvider implements LoyaltyProviderInterface
{
    public function memberships(LoyaltyEnrichmentRequest $request, RequestContext $context): array
    {
        return ['com.example.gold' => new LoyaltyMembership('gold', 'Gold Club', false)];
    }
}

/** @internal */
final class FakeAp2Keys implements CheckoutAp2KeysInterface
{
    public function signingKey(RequestContext $context): ManagedSigningKey
    {
        return (new DefaultSigningKeyManager())->generate('ap2-business', SignatureAlgorithm::Es256);
    }

    public function businessKeys(RequestContext $context): array
    {
        return [];
    }

    public function platformKeys(RequestContext $context): array
    {
        return [];
    }
}

/** @internal */
final class FakePermalinkProvider implements PermalinkProviderInterface
{
    public function endpoint(RequestContext $context): string
    {
        return 'https://shop.example/ucp/v1/permalink';
    }

    public function resolve(PermalinkIntent $intent, RequestContext $context): PermalinkRedirect
    {
        return new PermalinkRedirect('https://shop.example/cart/restored');
    }

    public function fallback(RequestContext $context): PermalinkRedirect
    {
        return new PermalinkRedirect('https://shop.example/cart');
    }
}

/** @internal */
final class FakeIdentityLinkingProvider implements IdentityLinkingProviderInterface
{
    public function __construct(
        private readonly bool $advertiseRefresh = false,
        private readonly bool $gateCart = false,
    ) {
    }

    public function authorizationServerMetadata(RequestContext $context): OAuthServerMetadata
    {
        return new OAuthServerMetadata(
            'https://shop.example',
            'https://shop.example/ucp/v1/oauth/authorize',
            'https://shop.example/ucp/v1/oauth/token',
            ['dev.ucp.shopping.order:read'],
            grantTypesSupported: $this->advertiseRefresh ? ['authorization_code', 'refresh_token'] : ['authorization_code'],
            tokenEndpointAuthMethodsSupported: ['client_secret_basic', 'client_secret_post', 'private_key_jwt'],
        );
    }

    public function protectedResourceMetadata(RequestContext $context): ProtectedResourceMetadata
    {
        return new ProtectedResourceMetadata('https://shop.example/ucp/v1', ['https://shop.example'], ['dev.ucp.shopping.order:read']);
    }

    public function scopes(RequestContext $context): array
    {
        return ['dev.ucp.shopping.order:read' => []] + ($this->gateCart ? ['dev.ucp.shopping.cart:manage' => []] : []);
    }

    public function providers(RequestContext $context): array
    {
        return [];
    }
}

/**
 * @internal
 *
 * Accepts `https://agent.example/cb` for every client. Client `agent-denied` is refused,
 * `agent-login` has to sign in first, every other client is granted for `buyer-1`. A client
 * authenticates with the secret `secret-of-{client_id}`, or as `agent` with the assertion
 * `assertion-of-agent`. Revocation refuses `self-contained` as an unsupported type, refuses
 * `token-of-{owner}` for any other client, and treats every other token as revoked.
 */
final class FakeIdentityLinkingAuthorization implements IdentityLinkingAuthorizationInterface
{
    public function isRedirectUriAllowed(string $clientId, string $redirectUri, RequestContext $context): bool
    {
        return $redirectUri === 'https://agent.example/cb';
    }

    public function authorize(OAuthAuthorizationRequest $request, RequestContext $context): OAuthAuthorizationDecision
    {
        return match ($request->clientId) {
            'agent-denied' => OAuthAuthorizationDecision::denied(description: 'The buyer declined.'),
            'agent-login' => OAuthAuthorizationDecision::interactionRequired('https://shop.example/account/login'),
            default => OAuthAuthorizationDecision::granted('buyer-1'),
        };
    }

    public function authenticateClient(OAuthClientCredentials $credentials, RequestContext $context): ?string
    {
        return match ($credentials->method) {
            OAuthClientAuthMethod::PrivateKeyJwt => $credentials->clientAssertion === 'assertion-of-agent' ? 'agent' : null,
            default => $credentials->clientSecret === 'secret-of-' . $credentials->clientId ? $credentials->clientId : null,
        };
    }

    public function issueTokens(OAuthGrant $grant, RequestContext $context): OAuthTokenResponse
    {
        return new OAuthTokenResponse('token-for-' . $grant->subject . '-to-' . $grant->clientId, 600, scope: $grant->scope);
    }

    public function revokeToken(OAuthRevocationRequest $request, RequestContext $context): OAuthRevocationOutcome
    {
        return match (true) {
            $request->token === 'self-contained' => OAuthRevocationOutcome::UnsupportedTokenType,
            str_starts_with($request->token, 'token-of-') && $request->token !== 'token-of-' . $request->clientId => OAuthRevocationOutcome::IssuedToAnotherClient,
            default => OAuthRevocationOutcome::Revoked,
        };
    }
}

/**
 * @internal
 *
 * `cart-token` stands for `buyer-1` with `cart:manage`, `order-token` for `buyer-1` with `order:read`
 * only; every other token is invalid.
 */
final class FakeIdentityLinkingTokenVerifier implements IdentityLinkingTokenVerifierInterface
{
    public function verifyAccessToken(#[\SensitiveParameter] string $accessToken, RequestContext $context): ?BuyerIdentity
    {
        return match ($accessToken) {
            'cart-token' => new BuyerIdentity('buyer-1', 'agent', ['dev.ucp.shopping.cart:manage']),
            'order-token' => new BuyerIdentity('buyer-1', 'agent', ['dev.ucp.shopping.order:read']),
            default => null,
        };
    }
}

/**
 * @internal
 *
 * Redeems `refresh-of-{client_id}` for that client only, echoing the requested scope.
 */
final class FakeIdentityLinkingRefresh implements IdentityLinkingRefreshInterface
{
    public function refreshTokens(OAuthRefreshRequest $request, RequestContext $context): ?OAuthTokenResponse
    {
        return $request->refreshToken === 'refresh-of-' . $request->clientId
            ? new OAuthTokenResponse('refreshed-token-to-' . $request->clientId, 600, scope: $request->scope)
            : null;
    }
}

/** @internal */
final class FakeAgentProfileFetcher implements AgentProfileFetcherInterface
{
    /**
     * @param array<string, mixed>|null $jwk
     */
    public function __construct(private readonly ?array $jwk = null)
    {
    }

    public function fetch(string $profileUri, RuntimeConfig $config, ProfileWireCodecInterface $codec): PlatformProfile
    {
        $version = $config->protocol->primaryVersion->value;
        $caps = [];

        foreach ([UcpCapability::Cart->value, UcpCapability::CatalogSearch->value, UcpCapability::CatalogLookup->value, UcpCapability::Checkout->value] as $cap) {
            $caps[$cap] = [new ProfileEntity($cap, $version)];
        }

        $key = $this->jwk !== null ? \Ucp\Sdk\Domain\Security\PublicSigningKey::fromJwk($this->jwk) : null;

        return new PlatformProfile(
            $profileUri,
            $version,
            [],
            $caps,
            [],
            new AgentKeyDirectory($profileUri, $key !== null ? [$key] : []),
        );
    }
}

/** @internal */
final class FakeAgentKeyDirectoryFetcher implements AgentKeyDirectoryFetcherInterface
{
    /**
     * @param array<array-key, mixed> $directories key directory URL to the JWKs published there
     */
    public function __construct(private readonly array $directories = [])
    {
    }

    public function fetch(string $keyDirectoryUri, RuntimeConfig $config): AgentKeyDirectory
    {
        $jwks = $this->directories[$keyDirectoryUri] ?? null;

        if (! is_array($jwks)) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, sprintf('No key directory at %s.', $keyDirectoryUri));
        }

        $keys = [];
        foreach ($jwks as $jwk) {
            if (is_array($jwk)) {
                /** @var array<string, mixed> $jwk */
                $keys[] = \Ucp\Sdk\Domain\Security\PublicSigningKey::fromJwk($jwk);
            }
        }

        return new AgentKeyDirectory($keyDirectoryUri, $keys);
    }
}

/**
 * Mimics a Shopware plugin's extractor: Shopware keeps the unstripped path in a request attribute.
 *
 * @internal
 */
final class OriginalRequestUriExtractor implements RequestUriExtractorInterface
{
    public const ATTRIBUTE = 'sw-original-request-uri';

    public function extract(Request $request): string
    {
        $original = $request->attributes->get(self::ATTRIBUTE);

        return is_string($original) ? $request->getSchemeAndHttpHost() . $original : (new RawRequestUriExtractor())->extract($request);
    }
}

/** @internal */
final class RecordingDiagnosticLogger implements DiagnosticLoggerInterface
{
    /**
     * @var list<array{level: string, message: string, context: array<string, mixed>}>
     */
    public array $entries = [];

    public function log(string $level, string $message, array $context = []): void
    {
        $this->entries[] = ['level' => $level, 'message' => $message, 'context' => $context];
    }
}

/** @internal */
final class UriRecordingRuntimeConfigResolver implements RuntimeConfigResolverInterface
{
    /**
     * @var list<string>
     */
    public array $uris = [];

    public function __construct(private readonly RuntimeConfig $config)
    {
    }

    public function resolve(HttpRequest $request): RuntimeConfig
    {
        $this->uris[] = $request->absoluteUri;

        return $this->config;
    }
}

/** @internal */
final class RefusingRuntimeConfigResolver implements RuntimeConfigResolverInterface
{
    public int $calls = 0;

    public function resolve(HttpRequest $request): RuntimeConfig
    {
        ++$this->calls;

        throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
    }
}
