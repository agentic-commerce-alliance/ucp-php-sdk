<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol\Version;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\AskConversation;
use Ucp\Sdk\Domain\Capability\AskRequest;
use Ucp\Sdk\Domain\Capability\AskResult;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\AskModule;
use Ucp\Sdk\Protocol\Version\V20260408\CommonCodec as CommonCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\AskCodec;
use Ucp\Sdk\Provider\AskProviderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;

#[CoversClass(AskCodec::class)]
#[CoversClass(AskRequest::class)]
#[CoversClass(AskResult::class)]
#[CoversClass(AskConversation::class)]
final class AskCodecTest extends TestCase
{
    private const REQUEST = 'common/ask.json#/$defs/ask_request';

    private const RESPONSE = 'common/ask.json#/$defs/ask_response';

    private AskCodec $codec;

    private OperationDefinition $ask;

    protected function setUp(): void
    {
        $this->codec = new AskCodec();
        [$this->ask] = (new AskModule($this->createMock(AskProviderInterface::class)))->operations();
    }

    #[Test]
    public function itSupportsOnlyAsk(): void
    {
        self::assertTrue($this->codec->supports($this->ask));
        self::assertFalse($this->codec->supports(new OperationDefinition('create_cart', 'dev.ucp.shopping.cart', 'POST', '/carts')));
    }

    #[Test]
    public function aQuestionAloneStartsANewConversation(): void
    {
        $request = $this->decode(['query' => 'Do you ship to Austria?']);

        self::assertEquals(new AskRequest('Do you ship to Austria?'), $request);
    }

    #[Test]
    public function aFollowUpCarriesItsConversationTheResourcesAndTheBuyerContext(): void
    {
        $request = $this->decode([
            'query' => 'Is it waterproof?',
            'conversation' => ['id' => 'conv-1', 'expires_at' => '2026-09-01T12:00:00Z'],
            'ids' => ['prod-1', 'loc-berlin'],
            'context' => ['address_country' => 'DE'],
            'signals' => ['dev.ucp.buyer_ip' => '203.0.113.7'],
        ]);

        self::assertEquals(new AskConversation('conv-1', '2026-09-01T12:00:00Z'), $request->conversation);
        self::assertSame(['prod-1', 'loc-berlin'], $request->ids);
        self::assertSame('DE', $request->context?->addressCountry);
        self::assertNotNull($request->signals);
    }

    #[Test]
    public function aConversationWithoutAnIdIsRefused(): void
    {
        $this->expectException(UcpProtocolException::class);

        $this->codec->decode($this->ask, ['query' => 'And now?', 'conversation' => ['expires_at' => '2026-09-01T12:00:00Z']]);
    }

    #[Test]
    public function aPlainAnswerIsTheWholeBody(): void
    {
        self::assertSame(['answer' => ['plain' => 'Yes.']], $this->encode(new AskResult(Description::plain('Yes.'))));
    }

    #[Test]
    public function aFullAnswerCarriesItsConversationLinksAndMessages(): void
    {
        $body = $this->encode(new AskResult(
            new Description('Yes.', '<p>Yes.</p>', '**Yes.**'),
            new AskConversation('conv-1', '2026-09-01T12:00:00Z'),
            [new Link('product', 'https://shop.example/p/1', 'Jacket', 'prod-1')],
            [new Message(MessageType::Info, 'The cart was not changed.', 'operation_not_performed')],
        ));

        self::assertSame(['id' => 'conv-1', 'expires_at' => '2026-09-01T12:00:00Z'], $body['conversation']);
        self::assertSame([['id' => 'prod-1', 'type' => 'product', 'url' => 'https://shop.example/p/1', 'title' => 'Jacket']], $body['links']);
        self::assertSame([['type' => 'info', 'code' => 'operation_not_performed', 'content' => 'The cart was not changed.']], $body['messages']);
    }

    #[Test]
    public function aLinkIdIsLeftOutOn20260408WhoseSchemaDoesNotDefineIt(): void
    {
        self::assertSame(
            ['type' => 'product', 'url' => 'https://shop.example/p/1'],
            (new CommonCodec20260408())->encodeLink(new Link('product', 'https://shop.example/p/1', null, 'prod-1')),
        );
    }

    #[Test]
    public function anAnswerWithoutAPlainRenderingIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AskResult(new Description(html: '<p>Yes.</p>'));
    }

    #[Test]
    public function anEmptyConversationIdIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AskConversation('');
    }

    #[Test]
    public function aResultOfAnotherTypeIsAProgrammingError(): void
    {
        $this->expectException(\LogicException::class);

        $this->codec->encode($this->ask, new \stdClass());
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function decode(array $payload): AskRequest
    {
        self::assertSame([], PinnedSchema::violations('2026-08-25', self::REQUEST, json_encode($payload, \JSON_THROW_ON_ERROR)));

        $request = $this->codec->decode($this->ask, $payload);
        self::assertInstanceOf(AskRequest::class, $request);

        return $request;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function encode(AskResult $result): array
    {
        $body = $this->codec->encode($this->ask, $result);
        $ucp = ['version' => '2026-08-25', 'status' => 'success'];
        self::assertSame([], PinnedSchema::violations('2026-08-25', self::RESPONSE, json_encode(['ucp' => $ucp] + $body, \JSON_THROW_ON_ERROR)));

        return $body;
    }
}
