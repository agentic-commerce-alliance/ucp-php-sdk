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
