<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Checkout\DetokenizeCommand;
use Ucp\Sdk\Domain\Checkout\TokenBinding;
use Ucp\Sdk\Domain\Checkout\TokenizeCommand;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\TokenizationModule;
use Ucp\Sdk\Protocol\Version\Checkout\TokenizationWireReader;
use Ucp\Sdk\Provider\TokenizationProviderInterface;

#[CoversClass(TokenizationModule::class)]
#[CoversClass(TokenizationWireReader::class)]
#[CoversClass(TokenBinding::class)]
#[CoversClass(TokenizeCommand::class)]
#[CoversClass(DetokenizeCommand::class)]
final class TokenizationModuleTest extends TestCase
{
    private RequestContext $context;

    protected function setUp(): void
    {
        $this->context = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/tokenize'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1');
    }

    #[Test]
    public function itPublishesTokenizeAndDetokenizeUnderTheHandlersOwnId(): void
    {
        $module = new TokenizationModule($this->createMock(TokenizationProviderInterface::class), 'com.example.tokenization');

        self::assertSame(['com.example.tokenization'], $module->capabilities());
        self::assertSame(['tokenize', 'detokenize'], array_map(static fn ($operation): string => $operation->name, $module->operations()));
        self::assertSame(['/tokenize', '/detokenize'], array_map(static fn ($operation): string => $operation->httpPath, $module->operations()));
        self::assertSame(['com.example.tokenization', 'com.example.tokenization'], array_map(static fn ($operation): string => $operation->capability, $module->operations()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function bindings(): iterable
    {
        yield '2026-08-25 binding with a nested identity' => [['binding' => ['type' => 'dev.ucp.shopping.checkout', 'id' => 'chk_1', 'identity' => ['access_token' => 'at-1']]]];
        yield '2026-04-08 binding with checkout_id and a sibling identity' => [['binding' => ['checkout_id' => 'chk_1'], 'identity' => ['access_token' => 'at-1']]];
    }

    /**
     * @param array<string, mixed> $binding
     */
    #[Test]
    #[DataProvider('bindings')]
    public function itTokenizesACredentialBoundToACheckoutInEitherBindingShape(array $binding): void
    {
        $provider = $this->createMock(TokenizationProviderInterface::class);
        $provider->expects(self::once())->method('tokenize')->willReturnCallback(function (TokenizeCommand $command, RequestContext $context): string {
            self::assertSame($this->context, $context);
            self::assertSame(['type' => 'card', 'number' => '4242'], $command->credential);
            self::assertTrue($command->binding->isCheckout());
            self::assertSame('chk_1', $command->binding->id);
            self::assertSame('at-1', $command->accessToken);

            return 'tok_1';
        });

        $result = (new TokenizationModule($provider, 'h'))->execute(new OperationCall('tokenize', []), ['credential' => ['type' => 'card', 'number' => '4242']] + $binding, $this->context);

        self::assertSame(['token' => 'tok_1'], $result);
    }

    #[Test]
    public function itDetokenizesATokenAndReturnsTheCredentialAsIs(): void
    {
        $provider = $this->createMock(TokenizationProviderInterface::class);
        $provider->expects(self::once())->method('detokenize')->willReturnCallback(static function (DetokenizeCommand $command): array {
            self::assertSame('tok_1', $command->token);
            self::assertSame('order', $command->binding->type);
            self::assertFalse($command->binding->isCheckout());
            self::assertNull($command->accessToken);

            return ['type' => 'card', 'number' => '4242'];
        });

        $result = (new TokenizationModule($provider, 'h'))->execute(new OperationCall('detokenize', []), ['token' => 'tok_1', 'binding' => ['type' => 'order', 'id' => 'o_1']], $this->context);

        self::assertSame(['type' => 'card', 'number' => '4242'], $result);
    }

    #[Test]
    public function itTreatsANonArrayBodyAsEmptyAndRefusesIt(): void
    {
        $module = new TokenizationModule($this->createMock(TokenizationProviderInterface::class), 'h');

        $this->expectException(UcpProtocolException::class);

        $module->execute(new OperationCall('tokenize', []), new \stdClass(), $this->context);
    }

    #[Test]
    public function itRejectsAnUnknownOperation(): void
    {
        $this->expectException(\LogicException::class);

        (new TokenizationModule($this->createMock(TokenizationProviderInterface::class), 'h'))->execute(new OperationCall('other', []), [], $this->context);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'tokenize without binding' => ['tokenize', ['credential' => ['type' => 'card']], '/binding'];
        yield 'tokenize without credential' => ['tokenize', ['binding' => ['checkout_id' => 'c']], '/credential'];
        yield 'tokenize credential without type' => ['tokenize', ['binding' => ['checkout_id' => 'c'], 'credential' => ['number' => '1']], '/credential/type'];
        yield 'detokenize without token' => ['detokenize', ['binding' => ['checkout_id' => 'c']], '/token'];
        yield 'binding without id' => ['detokenize', ['token' => 't', 'binding' => ['type' => 'x']], '/binding/id'];
        yield 'identity without access token' => ['detokenize', ['token' => 't', 'binding' => ['checkout_id' => 'c', 'identity' => []]], '/identity/access_token'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('invalidRequests')]
    public function itRefusesAMalformedRequestWithThePathOfTheProblem(string $operation, array $payload, string $path): void
    {
        try {
            (new TokenizationModule($this->createMock(TokenizationProviderInterface::class), 'h'))->execute(new OperationCall($operation, []), $payload, $this->context);
            self::fail('Expected the request to be refused.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
            self::assertIsArray($exception->details);
            self::assertSame($path, $exception->details[0]['path'] ?? null);
        }
    }
}
