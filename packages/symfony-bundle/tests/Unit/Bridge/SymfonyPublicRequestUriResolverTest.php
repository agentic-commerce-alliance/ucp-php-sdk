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
use Ucp\Sdk\Symfony\Bridge\RawRequestUriExtractor;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;
use Ucp\Sdk\Symfony\Bridge\SymfonyPublicRequestUriResolver;

#[CoversClass(SymfonyPublicRequestUriResolver::class)]
#[CoversClass(SymfonyHttpBridge::class)]
#[CoversClass(RawRequestUriExtractor::class)]
#[CoversClass(OriginMatcher::class)]
final class SymfonyPublicRequestUriResolverTest extends TestCase
{
    private const FORWARDED = Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT;

    protected function tearDown(): void
    {
        // Trusted proxies are process-wide. With none trusted, the header set is never read.
        Request::setTrustedProxies([], 0);
    }

    #[Test]
    public function aTrustedProxyRewritesSchemeHostAndPrefix(): void
    {
        // Request::create() sets REMOTE_ADDR to 127.0.0.1.
        Request::setTrustedProxies(['127.0.0.1'], self::FORWARDED | Request::HEADER_X_FORWARDED_PREFIX);
        $symfonyRequest = $this->proxiedRequest('/ucp/v1/carts?currency=EUR');

        $sdkRequest = (new SymfonyHttpBridge())->toSdkRequest($symfonyRequest);

        self::assertSame('https://shop.example/de/ucp/v1/carts?currency=EUR', (new SymfonyPublicRequestUriResolver())->resolve($sdkRequest));
    }

    #[Test]
    public function forwardedHeadersFromAnUntrustedClientAreIgnored(): void
    {
        $symfonyRequest = $this->proxiedRequest('/ucp/v1/carts?currency=EUR');

        $sdkRequest = (new SymfonyHttpBridge())->toSdkRequest($symfonyRequest);

        self::assertSame('http://internal.local/ucp/v1/carts?currency=EUR', (new SymfonyPublicRequestUriResolver())->resolve($sdkRequest));
    }

    #[Test]
    public function aTrustedProxyAddsNoPrefixUnlessThePrefixHeaderIsTrusted(): void
    {
        Request::setTrustedProxies(['127.0.0.1'], self::FORWARDED);

        self::assertSame('https://shop.example/ucp/v1/carts', SymfonyPublicRequestUriResolver::rawRequestUri($this->proxiedRequest('/ucp/v1/carts')));
    }

    #[Test]
    public function aHostRewrittenPathKeepsItsPrefixOnce(): void
    {
        Request::setTrustedProxies(['127.0.0.1'], self::FORWARDED | Request::HEADER_X_FORWARDED_PREFIX);

        self::assertSame('https://shop.example/de/ucp/v1/carts', SymfonyPublicRequestUriResolver::rawRequestUri($this->proxiedRequest('/de/ucp/v1/carts')));
    }

    #[Test]
    public function theResolverReadsNoForwardedHeaderItself(): void
    {
        $request = new HttpRequest('GET', 'http://backend:8080/ucp/v1/carts/c1', [
            'Forwarded' => 'proto=https;host="evil.example"',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'evil.example',
            'X-Forwarded-Prefix' => '/evil',
        ]);

        self::assertSame('http://backend:8080/ucp/v1/carts/c1', (new SymfonyPublicRequestUriResolver())->resolve($request));
    }

    #[Test]
    public function itAddsTheConfiguredBasePath(): void
    {
        $resolver = new SymfonyPublicRequestUriResolver(RuntimeConfig::builder('https://shop.example/de')->build());

        self::assertSame('https://shop.example:8443/de/ucp/v1/carts/c1', $resolver->resolve(new HttpRequest('GET', 'https://shop.example:8443/ucp/v1/carts/c1')));
    }

    #[Test]
    public function itDoesNotRepeatAConfiguredBasePathThePathAlreadyCarries(): void
    {
        $resolver = new SymfonyPublicRequestUriResolver(RuntimeConfig::builder('https://shop.example/de')->build());

        self::assertSame('http://backend/de/ucp/v1/carts/c1', $resolver->resolve(new HttpRequest('GET', 'http://backend/de/ucp/v1/carts/c1')));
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

    private function proxiedRequest(string $requestUri): Request
    {
        $request = Request::create('http://internal.local' . $requestUri, 'POST', [], [], [], [
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'shop.example',
            'HTTP_X_FORWARDED_PORT' => '443',
            'HTTP_X_FORWARDED_PREFIX' => '/de',
        ], '{"line_items":[]}');
        $request->server->set('REQUEST_URI', $requestUri);

        return $request;
    }
}
