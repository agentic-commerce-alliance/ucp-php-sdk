<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Capability;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\PkceVerifier;

#[CoversClass(PkceVerifier::class)]
final class PkceVerifierTest extends TestCase
{
    /**
     * RFC 7636 Appendix B, https://www.rfc-editor.org/rfc/rfc7636#appendix-B. Both strings are
     * copied from the RFC text; the verifier is the base64url of the 32 octets listed there.
     */
    private const RFC_VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private const RFC_CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    #[Test]
    public function itDerivesTheChallengeOfTheRfc7636AppendixBVerifier(): void
    {
        self::assertSame(self::RFC_CHALLENGE, PkceVerifier::challengeFor(self::RFC_VERIFIER));
    }

    #[Test]
    public function itAcceptsTheRfc7636AppendixBPair(): void
    {
        self::assertTrue(PkceVerifier::verifyS256(self::RFC_VERIFIER, self::RFC_CHALLENGE));
    }

    #[Test]
    public function itRefusesAVerifierThatDoesNotBelongToTheChallenge(): void
    {
        self::assertFalse(PkceVerifier::verifyS256(str_repeat('a', 43), self::RFC_CHALLENGE));
    }

    #[Test]
    public function itRefusesAChallengeThatIsThePlainVerifier(): void
    {
        self::assertFalse(PkceVerifier::verifyS256(self::RFC_VERIFIER, self::RFC_VERIFIER));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function verifiersOutsideTheGrammar(): iterable
    {
        yield 'one character short of 43' => [str_repeat('a', 42)];
        yield 'one character over 128' => [str_repeat('a', 129)];
        yield 'reserved character' => [str_repeat('a', 42) . '+'];
        yield 'whitespace' => [str_repeat('a', 42) . ' '];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('verifiersOutsideTheGrammar')]
    public function itNeverMatchesAVerifierOutsideTheRfc7636Grammar(string $verifier): void
    {
        self::assertFalse(PkceVerifier::verifyS256($verifier, PkceVerifier::challengeFor($verifier)));
    }

    #[Test]
    public function itAcceptsTheBoundaryLengths(): void
    {
        foreach ([43, 128] as $length) {
            $verifier = str_repeat('a', $length);

            self::assertTrue(PkceVerifier::verifyS256($verifier, PkceVerifier::challengeFor($verifier)), (string) $length);
        }
    }
}
