<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\Exception\MissingSignatureException;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\ParsedSignature;
use Ucp\Sdk\Security\SignatureHeaderParser;

#[CoversClass(SignatureHeaderParser::class)]
#[CoversClass(ParsedSignature::class)]
final class SignatureHeaderParserTest extends TestCase
{
    private SignatureHeaderParser $parser;

    protected function setUp(): void
    {
        $this->parser = new SignatureHeaderParser();
    }

    public function testRfc9421SectionB25HeadersParse(): void
    {
        $parsed = $this->parser->parse([
            'signature-input' => 'sig-b25=("date" "@authority" "content-type");created=1618884473;keyid="test-shared-secret"',
            'signature' => 'sig-b25=:pxcQw6G3AjtMBQjwo8XzkZf/bws5LelbaMk5rGIGtE8=:',
        ]);

        self::assertCount(1, $parsed);
        $signature = $parsed[0];
        self::assertSame('sig-b25', $signature->label);
        self::assertSame(['date', '@authority', 'content-type'], array_map(static fn ($c): string => $c->name, $signature->components));
        self::assertSame('("date" "@authority" "content-type");created=1618884473;keyid="test-shared-secret"', $signature->signatureParams);
        self::assertSame(base64_decode('pxcQw6G3AjtMBQjwo8XzkZf/bws5LelbaMk5rGIGtE8=', true), $signature->signature);
        self::assertSame(1618884473, $signature->created);
        self::assertNull($signature->expires);
        self::assertSame('test-shared-secret', $signature->keyId);
        self::assertNull($signature->algorithm);
        self::assertNull($signature->nonce);
        self::assertNull($signature->tag);
        self::assertTrue($signature->covers('"@authority"'));
        self::assertFalse($signature->covers('"@path"'));
    }

    public function testEveryDocumentedParameterIsRead(): void
    {
        $parsed = $this->parser->parse([
            'signature-input' => 'sig1=("@method");created=10;expires=20;keyid="k";alg="ed25519";nonce="n-1";tag="web-bot-auth"',
        ]);

        self::assertSame(10, $parsed[0]->created);
        self::assertSame(20, $parsed[0]->expires);
        self::assertSame('k', $parsed[0]->keyId);
        self::assertSame('ed25519', $parsed[0]->algorithm);
        self::assertSame('n-1', $parsed[0]->nonce);
        self::assertSame('web-bot-auth', $parsed[0]->tag);
        self::assertNull($parsed[0]->signature);
    }

    public function testSeveralSignaturesKeepTheirLabelsAndBytes(): void
    {
        $parsed = $this->parser->parse([
            'signature-input' => 'sig1=("@method");created=1, sig2=("@path");created=2',
            'signature' => 'sig1=:AAAA:, sig2=:/w==:',
        ]);

        self::assertCount(2, $parsed);
        self::assertSame('sig1', $parsed[0]->label);
        self::assertSame("\x00\x00\x00", $parsed[0]->signature);
        self::assertSame('sig2', $parsed[1]->label);
        self::assertSame("\xff", $parsed[1]->signature);
    }

    public function testQuotedParenthesisDoesNotCloseTheCoveredList(): void
    {
        $parsed = $this->parser->parse(['signature-input' => 'sig1=("x\")y" "@method");created=1']);

        self::assertSame(['x\")y', '@method'], array_map(static fn ($c): string => $c->name, $parsed[0]->components));
        self::assertSame(1, $parsed[0]->created);
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('absentInput')]
    public function testMissingSignatureInputIsMissingSignature(array $headers): void
    {
        $this->expectException(MissingSignatureException::class);
        $this->expectExceptionMessage('The request carries no Signature-Input header.');

        $this->parser->parse($headers);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function absentInput(): iterable
    {
        yield 'no headers' => [[]];
        yield 'blank input' => [['signature-input' => '   ', 'signature' => 'sig1=:AAAA:']];
    }

    #[DataProvider('malformedHeaders')]
    public function testMalformedHeaderIsSignatureInvalid(string $input, string $signature, string $message): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage($message);

        $this->parser->parse(['signature-input' => $input, 'signature' => $signature]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function malformedHeaders(): iterable
    {
        yield 'signature is not a byte sequence' => ['sig1=("@method")', 'sig1="text"', 'The Signature header is not a dictionary of byte sequences.'];
        yield 'signature has invalid padding' => ['sig1=("@method")', 'sig1=:A:', 'The Signature header carries invalid base64.'];
        yield 'input is not an inner list' => ['sig1=1', '', 'Signature-Input must be a dictionary of inner lists.'];
        yield 'input has no label' => ['("@method")', '', 'Signature-Input must be a dictionary of inner lists.'];
        yield 'component is not quoted' => ['sig1=(method)', '', 'Malformed covered component method.'];
        yield 'created is not an integer' => ['sig1=("@method");created="12"', '', 'Signature parameter "created" must be an integer.'];
        yield 'expires is not numeric' => ['sig1=("@method");expires=soon', '', 'Signature parameter "expires" must be an integer.'];
        yield 'keyid is not a string' => ['sig1=("@method");keyid=12', '', 'Signature parameter "keyid" must be a string.'];
        yield 'alg is a bare flag' => ['sig1=("@method");alg', '', 'Signature parameter "alg" must be a string.'];
    }

    public function testComponentIdentifierIsKeptVerbatimWithItsParameters(): void
    {
        $component = SignatureHeaderParser::parseComponent('"example-dict";key="a"');

        self::assertSame('example-dict', $component->name);
        self::assertSame('"example-dict";key="a"', $component->identifier);
        self::assertSame('a', $component->key());
        self::assertFalse($component->isRequestBound());
    }

    public function testRequestBoundComponentIsRecognised(): void
    {
        self::assertTrue(SignatureHeaderParser::parseComponent('"@method";req')->isRequestBound());
    }
}
