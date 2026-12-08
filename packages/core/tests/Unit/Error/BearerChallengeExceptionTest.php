<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Error;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Error\BearerChallengeException;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;

#[CoversClass(BearerChallengeException::class)]
#[CoversClass(ProtocolErrorCatalog::class)]
final class BearerChallengeExceptionTest extends TestCase
{
    private const REALM = 'https://shop.example';
    private const RESOURCE_METADATA = 'https://shop.example/.well-known/oauth-protected-resource';

    #[Test]
    public function aMissingTokenIsChallengedWithoutAnErrorParameter(): void
    {
        $failure = BearerChallengeException::identityRequired(self::REALM, self::RESOURCE_METADATA);

        self::assertSame(ProtocolErrorCode::IdentityRequired, $failure->errorCode);
        // RFC 6750 section 3.1: no error code when the request carried no token.
        self::assertSame('Bearer realm="https://shop.example", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"', $failure->challenge);
    }

    #[Test]
    public function aRejectedTokenIsChallengedWithInvalidToken(): void
    {
        $failure = BearerChallengeException::identityRequired(self::REALM, self::RESOURCE_METADATA, 'The access token "x" expired');

        self::assertSame(
            'Bearer realm="https://shop.example", error="invalid_token", error_description="The access token \"x\" expired", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"',
            $failure->challenge,
        );
    }

    #[Test]
    public function aMissingScopeIsChallengedWithTheFullRequiredSet(): void
    {
        $failure = BearerChallengeException::insufficientScope(self::REALM, self::RESOURCE_METADATA, ['dev.ucp.shopping.order:read', 'dev.ucp.shopping.order:manage']);

        self::assertSame(ProtocolErrorCode::InsufficientScope, $failure->errorCode);
        self::assertSame('This operation requires scopes: dev.ucp.shopping.order:read, dev.ucp.shopping.order:manage', $failure->getMessage());
        self::assertSame(
            'Bearer realm="https://shop.example", error="insufficient_scope", scope="dev.ucp.shopping.order:read dev.ucp.shopping.order:manage", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"',
            $failure->challenge,
        );
    }

    #[Test]
    public function theCatalogCarriesTheChallengeAsAHeaderWithTheSpecSeverity(): void
    {
        $error = ProtocolErrorCatalog::resolve(BearerChallengeException::insufficientScope(self::REALM, self::RESOURCE_METADATA, ['dev.ucp.shopping.order:read']));

        self::assertSame(403, $error->descriptor->httpStatus);
        self::assertSame(MessageSeverity::RequiresBuyerReview, $error->descriptor->severity);
        self::assertSame(['WWW-Authenticate' => 'Bearer realm="https://shop.example", error="insufficient_scope", scope="dev.ucp.shopping.order:read", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"'], $error->headers);
    }
}
