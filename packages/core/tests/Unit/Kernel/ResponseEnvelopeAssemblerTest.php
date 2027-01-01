<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Error\ProtocolError;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(ResponseEnvelopeAssembler::class)]
final class ResponseEnvelopeAssemblerTest extends TestCase
{
    #[Test]
    public function itBuildsAnErrorEnvelopeWithTheMessageItsPathAndTheContinueUrl(): void
    {
        $error = new ProtocolError(
            ProtocolErrorCatalog::business('out_of_stock', MessageSeverity::Recoverable),
            'Only 2 left.',
            'https://shop.example/cart',
            '$.line_items[0]',
        );

        $envelope = (new ResponseEnvelopeAssembler())->assembleError($error, UcpProtocolVersion::V20260825);

        self::assertSame(
            [
                'ucp' => ['version' => '2026-08-25', 'status' => 'error'],
                'messages' => [[
                    'type' => 'error',
                    'code' => 'out_of_stock',
                    'content' => 'Only 2 left.',
                    'severity' => 'recoverable',
                    'path' => '$.line_items[0]',
                ]],
                'continue_url' => 'https://shop.example/cart',
            ],
            $envelope,
        );
    }

    #[Test]
    public function itUsesTheNegotiatedCapabilitiesInAnErrorEnvelopeWhenGiven(): void
    {
        $error = new ProtocolError(ProtocolErrorCatalog::business('out_of_stock'), 'Gone.');
        $negotiated = ['dev.ucp.shopping.cart' => [['version' => '2026-08-25']]];

        $envelope = (new ResponseEnvelopeAssembler())->assembleError($error, UcpProtocolVersion::V20260825, null, null, $negotiated);

        self::assertSame($negotiated, WireJson::at($envelope, 'ucp', 'capabilities'));
        self::assertFalse(WireJson::has($envelope, 'continue_url'));
        self::assertFalse(WireJson::has($envelope, 'messages', 0, 'path'));
    }
}
