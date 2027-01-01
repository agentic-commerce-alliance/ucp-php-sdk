<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Security\Exception\DigestMismatchException;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;
use Ucp\Sdk\Security\Exception\InvalidProfileUrlException;
use Ucp\Sdk\Security\Exception\KeyNotFoundException;
use Ucp\Sdk\Security\Exception\MissingSignatureException;
use Ucp\Sdk\Security\Exception\SecurityException;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\Exception\SignatureNonceReplayedException;
use Ucp\Sdk\Security\Exception\UnsafeUrlException;
use Ucp\Sdk\Security\Exception\UnsupportedAlgorithmException;

#[CoversClass(DigestMismatchException::class)]
#[CoversClass(InvalidKeyMaterialException::class)]
#[CoversClass(InvalidProfileUrlException::class)]
#[CoversClass(KeyNotFoundException::class)]
#[CoversClass(MissingSignatureException::class)]
#[CoversClass(SignatureInvalidException::class)]
#[CoversClass(SignatureNonceReplayedException::class)]
#[CoversClass(UnsafeUrlException::class)]
#[CoversClass(UnsupportedAlgorithmException::class)]
final class SecurityExceptionMappingTest extends TestCase
{
    /**
     * @param class-string<SecurityException> $class
     */
    #[DataProvider('catalog')]
    public function testExceptionIsServedWithItsCatalogStatus(string $class, string $code, int $status): void
    {
        $exception = new $class('boom');

        self::assertSame($code, $exception->ucpErrorCode());
        self::assertSame($status, ProtocolErrorCatalog::resolve($exception)->descriptor->httpStatus);
        self::assertSame('boom', $exception->getMessage());
    }

    /**
     * @return iterable<string, array{class-string<SecurityException>, string, int}>
     */
    public static function catalog(): iterable
    {
        yield 'digest mismatch' => [DigestMismatchException::class, 'digest_mismatch', 400];
        yield 'invalid key material' => [InvalidKeyMaterialException::class, 'internal_error', 500];
        yield 'invalid profile url' => [InvalidProfileUrlException::class, 'invalid_profile_url', 400];
        yield 'key not found' => [KeyNotFoundException::class, 'key_not_found', 401];
        yield 'missing signature' => [MissingSignatureException::class, 'signature_missing', 401];
        yield 'signature invalid' => [SignatureInvalidException::class, 'signature_invalid', 401];
        yield 'replayed nonce' => [SignatureNonceReplayedException::class, 'rate_limited', 429];
        yield 'unsafe url' => [UnsafeUrlException::class, 'profile_not_trusted', 403];
        yield 'unsupported algorithm' => [UnsupportedAlgorithmException::class, 'algorithm_unsupported', 400];
    }
}
