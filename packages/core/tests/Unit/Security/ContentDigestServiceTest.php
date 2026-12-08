<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\ContentDigestService;
use Ucp\Sdk\Security\Exception\DigestMismatchException;

/**
 * Digest values are the ones printed in RFC 9530 (section 2 and appendix B) and RFC 9421 B.2.
 */
final class ContentDigestServiceTest extends TestCase
{
    private const HELLO_LF = "{\"hello\": \"world\"}\n";
    private const SHA256_HELLO_LF = 'sha-256=:RK/0qy18MlBSVnWgjwz6lZEWjP/lF5HF9bvEF8FabDg=:';
    private const SHA512_HELLO_LF = 'sha-512=:YMAam51Jz/jOATT6/zvHrLVgOYTGFy1d6GJiOHTohq4yP+pgk4vf2aCsyRZOtw8MjkM7iw7yZ/WkppmM44T3qg==:';

    private ContentDigestService $digests;

    protected function setUp(): void
    {
        $this->digests = new ContentDigestService();
    }

    public function testRfc9530AppendixB1FullRepresentationSha256(): void
    {
        self::assertSame(self::SHA256_HELLO_LF, $this->digests->compute(self::HELLO_LF));
    }

    public function testRfc9530Section2Sha512(): void
    {
        self::assertSame(self::SHA512_HELLO_LF, $this->digests->compute(self::HELLO_LF, 'sha-512'));
    }

    public function testRfc9421AppendixB2Sha512OfTheBodyWithoutALineFeed(): void
    {
        self::assertSame(
            'sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:',
            $this->digests->compute('{"hello": "world"}', 'sha-512'),
        );
    }

    public function testRfc9530AppendixB2EmptyContent(): void
    {
        self::assertSame('sha-256=:47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=:', $this->digests->compute(''));
    }

    public function testRfc9530AppendixB3PartialContent(): void
    {
        self::assertSame('sha-256=:jjcgBDWNAtbYUXI37CVG3gRuGOAjaaDRGpIUFsdyepQ=:', $this->digests->compute("\"world\"}\n"));
    }

    public function testPublishedDigestsVerify(): void
    {
        $this->digests->verify(self::SHA256_HELLO_LF, self::HELLO_LF);
        $this->digests->verify(self::SHA256_HELLO_LF . ', ' . self::SHA512_HELLO_LF, self::HELLO_LF);

        $this->addToAssertionCount(1);
    }

    public function testSecondMemberIsCheckedEvenWhenTheFirstMatches(): void
    {
        $this->expectException(DigestMismatchException::class);

        $this->digests->verify(self::SHA256_HELLO_LF . ',' . self::SHA512_HELLO_LF, "{\"hello\": \"World\"}\n");
    }

    public function testMismatchIsRejected(): void
    {
        $this->expectException(DigestMismatchException::class);
        $this->expectExceptionMessage('sha-256');

        $this->digests->verify(self::SHA256_HELLO_LF, 'tampered');
    }

    public function testUnsupportedAlgorithmsAreIgnoredWhenAnotherVerifies(): void
    {
        $this->digests->verify('md5=:AAAA:, ' . self::SHA256_HELLO_LF, self::HELLO_LF);

        $this->addToAssertionCount(1);
    }

    public function testOnlyUnsupportedAlgorithmsIsRejected(): void
    {
        $this->expectException(DigestMismatchException::class);
        $this->expectExceptionMessage('no algorithm');

        $this->digests->verify('md5=:AAAA:', self::HELLO_LF);
    }

    public function testMalformedHeaderIsRejected(): void
    {
        $this->expectException(DigestMismatchException::class);
        $this->expectExceptionMessage('dictionary');

        $this->digests->verify('sha-256=RK/0qy18MlBSVnWgjwz6lZEWjP/lF5HF9bvEF8FabDg=', self::HELLO_LF);
    }

    public function testEmptyHeaderIsRejected(): void
    {
        $this->expectException(DigestMismatchException::class);

        $this->digests->verify('', self::HELLO_LF);
    }

    public function testUndecodableDigestValueIsAMismatch(): void
    {
        $this->expectException(DigestMismatchException::class);

        $this->digests->verify('sha-256=:A===:', self::HELLO_LF);
    }

    public function testUnsupportedComputeAlgorithmIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->digests->compute('x', 'md5');
    }
}
