<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Bridge;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Symfony\Bridge\OriginMatcher;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;
use Ucp\Sdk\Symfony\Bridge\SymfonyPublicRequestUriResolver;

#[CoversClass(SymfonyPublicRequestUriResolver::class)]
#[CoversClass(SymfonyHttpBridge::class)]
#[CoversClass(OriginMatcher::class)]
final class SymfonyPublicRequestUriResolverTest extends TestCase
{
    #[Test]
    public function itReconstructsHostRewrittenPublicUriFromProxyHeadersAndRawRequestUri(): void
    {
        $symfonyRequest = Request::create(
            'http://internal.local/ucp/v1/carts?currency=EUR',
            'POST',
            [],
            [],
            [],
            [
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'shop.example',
                'HTTP_X_FORWARDED_PORT' => '443',
            ],
            '{"line_items":[]}',
        );
        $symfonyRequest->server->set('REQUEST_URI', '/de/ucp/v1/carts?currency=EUR');

        $sdkRequest = SymfonyHttpBridge::toSdkRequest($symfonyRequest);
        $resolver = new SymfonyPublicRequestUriResolver();

        self::assertSame('https://shop.example/de/ucp/v1/carts?currency=EUR', $resolver->resolve($sdkRequest));
    }

    #[Test]
    public function itAppliesForwardedHeaderAndPrefixFromConfig(): void
    {
        $config = RuntimeConfig::builder('https://shop.example/de')->build();
        $resolver = new SymfonyPublicRequestUriResolver($config);
        $request = new HttpRequest(
            'GET',
            'http://backend:8080/ucp/v1/carts/c1',
            ['Forwarded' => 'proto=https;host="shop.example:8443"'],
        );

        self::assertSame('https://shop.example:8443/de/ucp/v1/carts/c1', $resolver->resolve($request));
    }

    #[Test]
    public function itDoesNotRepeatAPrefixThePathAlreadyCarries(): void
    {
        $request = new HttpRequest('GET', 'http://backend/de/ucp/v1/carts/c1', ['X-Forwarded-Prefix' => '/de/']);

        self::assertSame('http://backend/de/ucp/v1/carts/c1', (new SymfonyPublicRequestUriResolver())->resolve($request));
    }

    #[Test]
    public function itIgnoresForwardedPairsWithoutAValue(): void
    {
        $request = new HttpRequest('GET', 'http://backend/ucp/v1/carts/c1', ['Forwarded' => 'for;proto=https;host=shop.example']);

        self::assertSame('https://shop.example/ucp/v1/carts/c1', (new SymfonyPublicRequestUriResolver())->resolve($request));
    }

    #[Test]
    public function itKeepsTheBracketsAndPortOfAForwardedIpv6Host(): void
    {
        $request = new HttpRequest('GET', 'http://backend/ucp/v1/carts/c1', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => '[2001:db8::1]:8443']);

        self::assertSame('https://[2001:db8::1]:8443/ucp/v1/carts/c1', (new SymfonyPublicRequestUriResolver())->resolve($request));
    }

    #[Test]
    public function itPassesAMalformedBracketedHostThroughWithoutAPort(): void
    {
        $request = new HttpRequest('GET', 'http://backend:8080/ucp/v1/carts/c1', ['X-Forwarded-Host' => '[2001:db8::1']);

        self::assertSame('http://[2001:db8::1/ucp/v1/carts/c1', (new SymfonyPublicRequestUriResolver())->resolve($request));
    }

    #[Test]
    public function itFallsBackToHttpsLocalhostForAnUnparseableUri(): void
    {
        self::assertSame('https://localhost/', (new SymfonyPublicRequestUriResolver())->resolve(new HttpRequest('GET', 'http:///ucp')));
    }

    #[Test]
    public function rawRequestUriKeepsAnAbsoluteRequestTarget(): void
    {
        $request = Request::create('http://internal.local/ucp/v1/carts');
        $request->server->set('REQUEST_URI', 'https://shop.example/de/ucp/v1/carts');

        self::assertSame('https://shop.example/de/ucp/v1/carts', SymfonyPublicRequestUriResolver::rawRequestUri($request));
    }

    #[Test]
    public function rawRequestUriFallsBackToPathInfoAndQueryStringWithoutRequestUri(): void
    {
        // CGI-style servers report the path in ORIG_PATH_INFO instead of REQUEST_URI.
        $request = Request::create('http://internal.local/ucp/v1/carts?currency=EUR');
        $request->server->remove('REQUEST_URI');
        $request->server->set('ORIG_PATH_INFO', '/ucp/v1/carts');

        self::assertSame('http://internal.local/ucp/v1/carts?currency=EUR', SymfonyPublicRequestUriResolver::rawRequestUri($request));
    }

    #[Test]
    public function originMatcherSupportsExactWildcardAndFrameAncestorsPolicy(): void
    {
        $allowed = ['https://host.example', '*.agent.example'];

        self::assertTrue(OriginMatcher::matches('https://host.example', $allowed));
        self::assertTrue(OriginMatcher::matches('https://app.agent.example', $allowed));
        self::assertFalse(OriginMatcher::matches('https://evil.example', $allowed));
        self::assertFalse(OriginMatcher::matches('http://host.example', $allowed));

        self::assertSame(
            "frame-ancestors 'self' https://host.example https://*.agent.example",
            OriginMatcher::frameAncestorsPolicy($allowed),
        );
    }
}
