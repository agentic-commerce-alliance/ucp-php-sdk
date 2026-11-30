<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\Base64Url;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\SignatureAgentHeader;
use Ucp\Sdk\Security\StructuredFields;

final class StructuredFieldsTest extends TestCase
{
    public function testADictionaryIsSplitOnCommasOutsideQuotesAndParentheses(): void
    {
        $members = StructuredFields::splitDictionary('sig1=("a,b" "c");created=1, sig2=:AAAA:, x="q\\",r"');

        self::assertSame(['sig1=("a,b" "c");created=1', 'sig2=:AAAA:', 'x="q\\",r"'], $members);
    }

    public function testAnInnerListIsSplitOnSpacesOutsideQuotes(): void
    {
        self::assertSame(['"@method"', '"content-digest"', '"x y";key="a b"'], StructuredFields::splitInnerList('"@method"  "content-digest" "x y";key="a b"'));
    }

    public function testParametersKeepTheirQuotesSoStringsAndIntegersStayDistinguishable(): void
    {
        $parameters = StructuredFields::parseParameters(';created=1700000000;keyid="k";nonce="n;1";tag="web-bot-auth";flag');

        self::assertSame(['created' => '1700000000', 'keyid' => '"k"', 'nonce' => '"n;1"', 'tag' => '"web-bot-auth"', 'flag' => true], $parameters);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'unterminated string' => ['a="b'];
        yield 'unterminated string after an escape' => ['a="b\\'];
        yield 'unclosed parenthesis' => ['a=("b"'];
        yield 'stray closing parenthesis' => ['a=b)'];
    }

    #[DataProvider('malformed')]
    public function testUnbalancedInputIsRejected(string $value): void
    {
        $this->expectException(SignatureInvalidException::class);

        StructuredFields::splitDictionary($value);
    }

    public function testAnEmptyDictionaryMemberIsRejected(): void
    {
        $this->expectException(SignatureInvalidException::class);

        StructuredFields::splitDictionary('a=1,,b=2');
    }

    public function testTrailingGarbageAfterParametersIsRejected(): void
    {
        $this->expectException(SignatureInvalidException::class);

        StructuredFields::parseParameters(';created=1 junk');
    }

    public function testUnquoteReturnsTheStringContentOnly(): void
    {
        self::assertSame('a"b', StructuredFields::unquote('"a\\"b"'));
        self::assertNull(StructuredFields::unquote('123'));
        self::assertNull(StructuredFields::unquote('"'));
    }

    public function testSignatureAgentMapsEachLabelToItsUrlAndType(): void
    {
        $entries = SignatureAgentHeader::parse('sig1="https://agent.test/.well-known/jwks.json";type=jwks_uri, sig2="https://other.test/p"');

        self::assertSame([
            'sig1' => ['url' => 'https://agent.test/.well-known/jwks.json', 'type' => 'jwks_uri'],
            'sig2' => ['url' => 'https://other.test/p', 'type' => null],
        ], $entries);
    }

    public function testSignatureAgentRejectsAMemberThatIsNotAString(): void
    {
        $this->expectException(SignatureInvalidException::class);

        SignatureAgentHeader::parse('sig1=https://agent.test/p');
    }

    public function testBase64UrlRoundTripsBinaryWithoutPadding(): void
    {
        $raw = "\xfb\xff\xfe\x00\x01";

        self::assertSame('-__-AAE', Base64Url::encode($raw));
        self::assertSame($raw, Base64Url::decode('-__-AAE'));
    }

    public function testBase64UrlRefusesTheStandardAlphabetAndStrayPadding(): void
    {
        self::assertNull(Base64Url::decode('+/+/'));
        self::assertNull(Base64Url::decode('!!'));
    }
}
