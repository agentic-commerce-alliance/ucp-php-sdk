<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Security\CoveredComponent;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\SignatureComponentResolver;

/**
 * Expected values are the ones printed in RFC 9421 section 2.2 (derived components) and 2.1.2
 * (dictionary members), for the request `POST https://www.example.com/path?param=value`.
 */
#[CoversClass(SignatureComponentResolver::class)]
#[CoversClass(CoveredComponent::class)]
final class SignatureComponentResolverTest extends TestCase
{
    private const URI = 'https://www.example.com/path?param=value';

    private SignatureComponentResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new SignatureComponentResolver();
    }

    #[DataProvider('derivedComponents')]
    public function testDerivedComponentsOfTheRfcExampleRequest(string $name, string $expected): void
    {
        $value = $this->resolver->resolveRequest(
            new HttpRequest('post', self::URI),
            new CoveredComponent($name, [], '"' . $name . '"'),
            [],
        );

        self::assertSame($expected, $value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function derivedComponents(): iterable
    {
        yield '@method is uppercased' => ['@method', 'POST'];
        yield '@target-uri' => ['@target-uri', 'https://www.example.com/path?param=value'];
        yield '@authority' => ['@authority', 'www.example.com'];
        yield '@scheme' => ['@scheme', 'https'];
        yield '@path' => ['@path', '/path'];
        yield '@query keeps the question mark' => ['@query', '?param=value'];
        yield '@request-target' => ['@request-target', '/path?param=value'];
    }

    public function testDefaultPortIsDroppedFromTheAuthority(): void
    {
        self::assertSame('www.example.com', $this->authority('https://WWW.example.com:443/'));
        self::assertSame('www.example.com', $this->authority('http://www.example.com:80/'));
    }

    public function testNonDefaultPortIsKeptInTheAuthority(): void
    {
        self::assertSame('www.example.com:8443', $this->authority('https://www.example.com:8443/'));
        self::assertSame('www.example.com:443', $this->authority('http://www.example.com:443/'));
    }

    public function testEmptyPathResolvesToASlash(): void
    {
        $request = new HttpRequest('GET', 'https://www.example.com');

        self::assertSame('/', $this->resolver->resolveRequest($request, new CoveredComponent('@path', [], '"@path"'), []));
        self::assertSame('/', $this->resolver->resolveRequest($request, new CoveredComponent('@request-target', [], '"@request-target"'), []));
    }

    public function testEmptyQueryResolvesToABareQuestionMark(): void
    {
        $request = new HttpRequest('GET', 'https://www.example.com/path?');

        self::assertSame('?', $this->resolver->resolveRequest($request, new CoveredComponent('@query', [], '"@query"'), []));
    }

    public function testRequestTargetWithoutQueryHasNoQuestionMark(): void
    {
        $request = new HttpRequest('GET', 'https://www.example.com/path');

        self::assertSame('/path', $this->resolver->resolveRequest($request, new CoveredComponent('@request-target', [], '"@request-target"'), []));
    }

    public function testUriWithoutASchemeCannotCoverTheScheme(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Signature covers "@scheme", but the request URI "/path" has no such part.');

        $this->resolver->resolveRequest(new HttpRequest('GET', '/path'), new CoveredComponent('@scheme', [], '"@scheme"'), []);
    }

    public function testUnknownDerivedComponentIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Unsupported signature component "@made-up".');

        $this->resolver->resolveRequest(new HttpRequest('GET', self::URI), new CoveredComponent('@made-up', [], '"@made-up"'), []);
    }

    public function testHeaderValueIsTrimmed(): void
    {
        $value = $this->resolver->resolveRequest(
            new HttpRequest('GET', self::URI),
            new CoveredComponent('content-type', [], '"content-type"'),
            ['content-type' => '  application/json  '],
        );

        self::assertSame('application/json', $value);
    }

    public function testMissingHeaderIsRefusedRatherThanOmitted(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Signature covers header "x-absent", which the message does not carry.');

        $this->resolver->resolveRequest(new HttpRequest('GET', self::URI), new CoveredComponent('x-absent', [], '"x-absent"'), []);
    }

    #[DataProvider('dictionaryMembers')]
    public function testDictionaryMemberOfRfcExample(string $key, string $expected): void
    {
        $value = $this->resolver->resolveRequest(
            new HttpRequest('GET', self::URI),
            new CoveredComponent('example-dict', ['key' => '"' . $key . '"'], '"example-dict";key="' . $key . '"'),
            ['example-dict' => ' a=1,    b=2;x=1;y=2,   c=(a   b   c), d'],
        );

        self::assertSame($expected, $value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dictionaryMembers(): iterable
    {
        yield 'integer member' => ['a', '1'];
        yield 'bare member is boolean true' => ['d', '?1'];
        yield 'parameters are kept without spaces' => ['b', '2;x=1;y=2'];
        yield 'inner list collapses its whitespace' => ['c', '(a b c)'];
    }

    public function testBareMemberKeepsItsParameters(): void
    {
        $value = $this->resolver->resolveRequest(
            new HttpRequest('GET', self::URI),
            new CoveredComponent('example-dict', ['key' => '"e"'], '"example-dict";key="e"'),
            ['example-dict' => 'e; flag=1'],
        );

        self::assertSame('?1;flag=1', $value);
    }

    public function testInnerListIsReserialisedWithSingleSpacesAndNoPaddingInsideTheBrackets(): void
    {
        $value = $this->resolver->resolveRequest(
            new HttpRequest('GET', self::URI),
            new CoveredComponent('example-dict', ['key' => '"c"'], '"example-dict";key="c"'),
            ['example-dict' => 'c=(  a;x=1   b ) ; y=2'],
        );

        self::assertSame('(a;x=1 b);y=2', $value);
    }

    public function testQuotedParameterValueKeepsItsSpaces(): void
    {
        $value = $this->resolver->resolveRequest(
            new HttpRequest('GET', self::URI),
            new CoveredComponent('example-dict', ['key' => '"a"'], '"example-dict";key="a"'),
            ['example-dict' => 'a=1; note="two  words \" here"'],
        );

        self::assertSame('1;note="two  words \" here"', $value);
    }

    public function testMissingDictionaryMemberIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Dictionary member "z" is not in header "example-dict".');

        $this->resolver->resolveRequest(
            new HttpRequest('GET', self::URI),
            new CoveredComponent('example-dict', ['key' => '"z"'], '"example-dict";key="z"'),
            ['example-dict' => 'a=1'],
        );
    }

    public function testRequestBoundComponentIsRefusedOnARequest(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Component "@method";req is only valid on a response.');

        $this->resolver->resolveRequest(new HttpRequest('GET', self::URI), new CoveredComponent('@method', ['req' => true], '"@method";req'), []);
    }

    #[DataProvider('unsupportedParameters')]
    public function testUnsupportedParameterIsRefused(CoveredComponent $component, string $parameter): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage(sprintf('Component %s carries the unsupported parameter "%s".', $component->identifier, $parameter));

        $this->resolver->resolveRequest(new HttpRequest('GET', self::URI), $component, ['x-h' => 'v']);
    }

    /**
     * @return iterable<string, array{CoveredComponent, string}>
     */
    public static function unsupportedParameters(): iterable
    {
        yield 'sf' => [new CoveredComponent('x-h', ['sf' => true], '"x-h";sf'), 'sf'];
        yield 'bs' => [new CoveredComponent('x-h', ['bs' => true], '"x-h";bs'), 'bs'];
        yield 'tr' => [new CoveredComponent('x-h', ['tr' => true], '"x-h";tr'), 'tr'];
        yield 'name' => [new CoveredComponent('@query-param', ['name' => '"a"'], '"@query-param";name="a"'), 'name'];
        yield 'key on a derived component' => [new CoveredComponent('@method', ['key' => '"a"'], '"@method";key="a"'), 'key'];
    }

    public function testKeyParameterMustBeAString(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('The key parameter of "x-h";key must be a string.');

        $this->resolver->resolveRequest(new HttpRequest('GET', self::URI), new CoveredComponent('x-h', ['key' => true], '"x-h";key'), ['x-h' => 'a=1']);
    }

    #[DataProvider('invalidNames')]
    public function testNameMustBeNonEmptyAndLowercase(string $name): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage(sprintf('Component name in "%s" must be non-empty and lowercase.', $name));

        $this->resolver->resolveRequest(new HttpRequest('GET', self::URI), new CoveredComponent($name, [], '"' . $name . '"'), ['Content-Type' => 'x']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'mixed case' => ['Content-Type'];
    }

    public function testStatusOfAResponseIsTheStatusCode(): void
    {
        $value = $this->resolver->resolveResponse(503, [], null, [], new CoveredComponent('@status', [], '"@status"'));

        self::assertSame('503', $value);
    }

    public function testResponseHeaderIsTakenFromTheResponse(): void
    {
        $value = $this->resolver->resolveResponse(200, ['content-type' => 'text/plain'], null, ['content-type' => 'x'], new CoveredComponent('content-type', [], '"content-type"'));

        self::assertSame('text/plain', $value);
    }

    public function testRequestBoundComponentOfAResponseIsTakenFromTheRequest(): void
    {
        $value = $this->resolver->resolveResponse(
            200,
            ['content-type' => 'text/plain'],
            new HttpRequest('POST', self::URI),
            ['content-type' => 'application/json'],
            new CoveredComponent('content-type', ['req' => true], '"content-type";req'),
        );

        self::assertSame('application/json', $value);
        self::assertSame(
            'POST',
            $this->resolver->resolveResponse(200, [], new HttpRequest('POST', self::URI), [], new CoveredComponent('@method', ['req' => true], '"@method";req')),
        );
    }

    public function testRequestBoundComponentNeedsTheRequest(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Component "@method";req needs the request this response answers.');

        $this->resolver->resolveResponse(200, [], null, [], new CoveredComponent('@method', ['req' => true], '"@method";req'));
    }

    public function testRequestComponentCannotCoverAResponse(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Component "@path" is a request component and cannot cover a response.');

        $this->resolver->resolveResponse(200, [], new HttpRequest('GET', self::URI), [], new CoveredComponent('@path', [], '"@path"'));
    }

    private function authority(string $uri): string
    {
        return $this->resolver->resolveRequest(new HttpRequest('GET', $uri), new CoveredComponent('@authority', [], '"@authority"'), []);
    }
}
