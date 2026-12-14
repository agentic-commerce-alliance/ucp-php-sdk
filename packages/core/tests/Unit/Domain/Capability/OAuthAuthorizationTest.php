<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Capability;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;

#[CoversClass(OAuthAuthorizationDecision::class)]
#[CoversClass(OAuthTokenResponse::class)]
final class OAuthAuthorizationTest extends TestCase
{
    #[Test]
    public function aGrantCarriesTheSubjectAndOptionallyANarrowerScope(): void
    {
        $decision = OAuthAuthorizationDecision::granted('buyer-1', 'dev.ucp.shopping.order:read');

        self::assertTrue($decision->isGranted());
        self::assertFalse($decision->requiresInteraction());
        self::assertSame('buyer-1', $decision->subject);
        self::assertSame('dev.ucp.shopping.order:read', $decision->scope);
        self::assertNull($decision->error);
    }

    #[Test]
    public function aGrantNeedsASubject(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OAuthAuthorizationDecision::granted('');
    }

    #[Test]
    public function anInteractionCarriesOnlyItsDestination(): void
    {
        $decision = OAuthAuthorizationDecision::interactionRequired('https://shop.example/account/login');

        self::assertTrue($decision->requiresInteraction());
        self::assertFalse($decision->isGranted());
        self::assertSame('https://shop.example/account/login', $decision->interactionUri);
    }

    #[Test]
    public function anInteractionDestinationMustNotSplitTheLocationHeader(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OAuthAuthorizationDecision::interactionRequired("https://shop.example/login\r\nSet-Cookie: a=b");
    }

    #[Test]
    public function aDenialDefaultsToAccessDenied(): void
    {
        $decision = OAuthAuthorizationDecision::denied();

        self::assertFalse($decision->isGranted());
        self::assertFalse($decision->requiresInteraction());
        self::assertSame('access_denied', $decision->error);
        self::assertNull($decision->errorDescription);
    }

    #[Test]
    public function aDenialRejectsAnErrorCodeOutsideTheRfc6749CharacterSet(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        OAuthAuthorizationDecision::denied('access "denied"');
    }

    #[Test]
    public function aTokenResponseOmitsWhatTheHostDidNotIssue(): void
    {
        self::assertSame(
            ['access_token' => 'at', 'token_type' => 'Bearer', 'expires_in' => 600],
            (new OAuthTokenResponse('at', 600, scope: ''))->toWire(),
        );
    }

    #[Test]
    public function aTokenResponseCarriesARefreshTokenAndScopeWhenIssued(): void
    {
        self::assertSame(
            ['access_token' => 'at', 'token_type' => 'Bearer', 'expires_in' => 600, 'refresh_token' => 'rt', 'scope' => 'dev.ucp.shopping.order:read'],
            (new OAuthTokenResponse('at', 600, 'rt', 'dev.ucp.shopping.order:read'))->toWire(),
        );
    }

    #[Test]
    public function aTokenResponseNeedsAPositiveLifetime(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OAuthTokenResponse('at', 0);
    }

    #[Test]
    public function aTokenResponseNeedsAnAccessToken(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OAuthTokenResponse('', 600);
    }
}
