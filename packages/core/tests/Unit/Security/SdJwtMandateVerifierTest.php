<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\MandateVerificationResult;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Security\Base64Url;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\HttpMessageSigner;
use Ucp\Sdk\Security\SdJwtMandateVerifier;
use Ucp\Sdk\Service\ClockInterface;

/**
 * The accepted presentations come from Fixtures/Security/sd-jwt-mandates.json, minted by the
 * independent `sd-jwt` Python library (see generators/sd_jwt_mandates.py). Rejection cases that
 * need a re-signed token use a small builder in this class; they prove which check fires, not
 * that a peer would interoperate -- the fixtures do that.
 */
final class SdJwtMandateVerifierTest extends TestCase
{
    private const MINTED_AT = 1_700_000_000;
    private const AUDIENCE = 'https://shop.example';
    private const NONCE = 'n-1';

    private int $now = self::MINTED_AT;

    private ClockInterface $clock;

    private ManagedSigningKey $issuer;

    private ManagedSigningKey $holder;

    protected function setUp(): void
    {
        $this->clock = $this->createMock(ClockInterface::class);
        $this->clock->method('now')->willReturnCallback(fn (): \DateTimeImmutable => (new \DateTimeImmutable())->setTimestamp($this->now));
        $manager = new DefaultSigningKeyManager();
        $this->issuer = $manager->generate('issuer');
        $this->holder = $manager->generate('holder');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function independentCases(): iterable
    {
        yield 'ES256' => ['es256'];
        yield 'ES384' => ['es384'];
        yield 'EdDSA' => ['ed25519'];
    }

    #[DataProvider('independentCases')]
    public function testPresentationMintedByTheSdJwtLibraryVerifiesAndRevealsItsClaims(string $case): void
    {
        $fixture = $this->fixture($case);

        $result = $this->verifier()->verify($fixture['presentation'], [$fixture['key']], $fixture['audience'], $fixture['nonce']);

        self::assertTrue($result->verified, (string) $result->failureReason);
        self::assertSame('issuer-' . $case, $result->issuerKid);
        self::assertSame('https://agent.example', $result->claims['iss']);
        self::assertSame($fixture['disclosed']['checkout_hash'], $result->claims['checkout_hash']);
        self::assertSame($fixture['disclosed']['max_amount'], $result->claims['max_amount']);
        self::assertSame($fixture['disclosed']['scopes'], $result->claims['scopes']);
        self::assertArrayNotHasKey('_sd', $result->claims);
        self::assertArrayNotHasKey('_sd_alg', $result->claims);
    }

    #[DataProvider('independentCases')]
    public function testAudienceAndNonceAreOptionalChecks(string $case): void
    {
        $fixture = $this->fixture($case);

        self::assertTrue($this->verifier()->verify($fixture['presentation'], [$fixture['key']])->verified);
    }

    #[DataProvider('independentCases')]
    public function testWrongAudienceIsAScopeMismatch(string $case): void
    {
        $fixture = $this->fixture($case);

        $this->assertRejected('mandate_scope_mismatch', 'audience', $this->verifier()->verify($fixture['presentation'], [$fixture['key']], 'https://other.example', $fixture['nonce']));
    }

    #[DataProvider('independentCases')]
    public function testWrongNonceIsAScopeMismatch(string $case): void
    {
        $fixture = $this->fixture($case);

        $this->assertRejected('mandate_scope_mismatch', 'nonce', $this->verifier()->verify($fixture['presentation'], [$fixture['key']], $fixture['audience'], 'other'));
    }

    public function testIssuerSignatureFromAnotherKeyIsRejected(): void
    {
        $fixture = $this->fixture('es256');
        $other = $this->fixture('es384');

        $this->assertRejected('mandate_invalid_signature', 'issuer JWT', $this->verifier()->verify($fixture['presentation'], [$other['key']]));
    }

    public function testNoIssuerKeysMeansNothingVerifies(): void
    {
        $fixture = $this->fixture('es256');

        $this->assertRejected('mandate_invalid_signature', 'issuer JWT signature', $this->verifier()->verify($fixture['presentation'], []));
    }

    public function testTamperedIssuerSignatureIsRejected(): void
    {
        $fixture = $this->fixture('es256');
        $parts = explode('~', $fixture['presentation']);
        $parts[0] = $this->flipLastSignatureCharacter($parts[0]);

        $this->assertRejected('mandate_invalid_signature', 'issuer JWT signature', $this->verifier()->verify(implode('~', $parts), [$fixture['key']]));
    }

    public function testTamperedKeyBindingSignatureIsRejected(): void
    {
        $fixture = $this->fixture('es256');
        $parts = explode('~', $fixture['presentation']);
        $parts[count($parts) - 1] = $this->flipLastSignatureCharacter($parts[count($parts) - 1]);

        $this->assertRejected('mandate_invalid_signature', 'key binding JWT signature', $this->verifier()->verify(implode('~', $parts), [$fixture['key']]));
    }

    public function testPresentationWithoutTildesIsNotAnSdJwt(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'not an SD-JWT', $this->verifier()->verify('a.b.c', []));
    }

    public function testPresentationEndingWithoutAKeyBindingJwtIsRejected(): void
    {
        $fixture = $this->fixture('es256');
        $parts = explode('~', $fixture['presentation']);
        $parts[count($parts) - 1] = '';

        $this->assertRejected('mandate_invalid_signature', 'no key binding', $this->verifier()->verify(implode('~', $parts), [$fixture['key']]));
    }

    public function testRemovingADisclosureBreaksTheKeyBindingHash(): void
    {
        $fixture = $this->fixture('es256');
        $parts = explode('~', $fixture['presentation']);
        array_splice($parts, 1, 1);

        $this->assertRejected('mandate_invalid_signature', 'sd_hash', $this->verifier()->verify(implode('~', $parts), [$fixture['key']]));
    }

    public function testRepeatedDisclosureIsRejected(): void
    {
        $fixture = $this->fixture('es256');
        $parts = explode('~', $fixture['presentation']);
        array_splice($parts, 1, 0, [$parts[1]]);

        $this->assertRejected('mandate_invalid_signature', 'repeats a disclosure', $this->verifier()->verify(implode('~', $parts), [$fixture['key']]));
    }

    public function testDisclosureNoDigestPointsToIsRejected(): void
    {
        $fixture = $this->fixture('es256');
        $parts = explode('~', $fixture['presentation']);
        array_splice($parts, 1, 0, [Base64Url::encode('["salt","extra","value"]')]);

        $this->assertRejected('mandate_invalid_signature', 'not referenced', $this->verifier()->verify(implode('~', $parts), [$fixture['key']]));
    }

    public function testExpiredExactlyAtTheSkewLimitIsStillValidAndOneSecondLaterIsExpired(): void
    {
        $fixture = $this->fixture('es256');
        $verifier = $this->verifier(maxKeyBindingAge: null);

        $this->now = $fixture['exp'] + 60;
        self::assertTrue($verifier->verify($fixture['presentation'], [$fixture['key']])->verified);

        $this->now = $fixture['exp'] + 61;
        $this->assertRejected('mandate_expired', 'expired', $verifier->verify($fixture['presentation'], [$fixture['key']]));
    }

    public function testNotBeforeIsEnforcedWithTheClockSkew(): void
    {
        $fixture = $this->fixture('es256');

        $this->now = $fixture['nbf'] - 61;
        $this->assertRejected('mandate_invalid_signature', 'not yet valid', $this->verifier()->verify($fixture['presentation'], [$fixture['key']]));

        // One second later nbf is acceptable, so the next failure is the key binding iat.
        $this->now = $fixture['nbf'] - 60;
        $this->assertRejected('mandate_invalid_signature', 'iat', $this->verifier()->verify($fixture['presentation'], [$fixture['key']]));
    }

    public function testKeyBindingIssuedInTheFutureIsRejectedBeyondTheSkew(): void
    {
        $fixture = $this->fixture('es256');

        $this->now = self::MINTED_AT - 60;
        self::assertTrue($this->verifier()->verify($fixture['presentation'], [$fixture['key']])->verified);

        $this->now = self::MINTED_AT - 61;
        $this->assertRejected('mandate_invalid_signature', 'iat', $this->verifier()->verify($fixture['presentation'], [$fixture['key']]));
    }

    public function testKeyBindingAgeIsBoundedByTheConfiguredMaximum(): void
    {
        $fixture = $this->fixture('es256');

        $this->now = self::MINTED_AT + 300;
        self::assertTrue($this->verifier()->verify($fixture['presentation'], [$fixture['key']])->verified);

        $this->now = self::MINTED_AT + 301;
        $this->assertRejected('mandate_invalid_signature', 'too old', $this->verifier()->verify($fixture['presentation'], [$fixture['key']]));
    }

    public function testKeyBindingAgeCanBeLeftUnbounded(): void
    {
        $fixture = $this->fixture('es256');
        $this->now = self::MINTED_AT + 3000;

        self::assertTrue($this->verifier(maxKeyBindingAge: null)->verify($fixture['presentation'], [$fixture['key']])->verified);
    }

    public function testAlgNoneIsRejected(): void
    {
        $fixture = $this->fixture('es256');
        $parts = explode('~', $fixture['presentation']);
        $jws = explode('.', $parts[0]);
        $jws[0] = Base64Url::encode('{"alg":"none"}');
        $parts[0] = implode('.', $jws);

        $this->assertRejected('mandate_invalid_signature', 'algorithm is not supported', $this->verifier()->verify(implode('~', $parts), [$fixture['key']]));
    }

    public function testAlgorithmSpelledOutsideTheRegistryIsRejected(): void
    {
        $token = $this->build(issuerHeader: ['alg' => 'es256']);

        $this->assertRejected('mandate_invalid_signature', 'algorithm is not supported', $this->verify($token));
    }

    public function testTheRfc9421IdentifierIsNotAJwtAlgorithm(): void
    {
        $token = $this->build(issuerHeader: ['alg' => 'ecdsa-p256-sha256']);

        $this->assertRejected('mandate_invalid_signature', 'algorithm is not supported', $this->verify($token));
    }

    public function testBuilderBaselineIsAccepted(): void
    {
        $result = $this->verify($this->build());

        self::assertTrue($result->verified, (string) $result->failureReason);
        self::assertSame('agent', $result->claims['iss']);
        self::assertSame('c-1', $result->claims['cart']);
        self::assertIsArray($result->claims['cnf']);
        self::assertSame($this->holderJwk(), $result->claims['cnf']['jwk']);
    }

    public function testKeyBindingWithTheWrongTypeIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'kb+jwt', $this->verify($this->build(kbHeader: ['typ' => 'jwt'])));
    }

    public function testKeyBindingSignedByTheIssuerInsteadOfTheHolderIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'key binding JWT signature', $this->verify($this->build(kbSigner: $this->issuer)));
    }

    public function testMandateWithoutAUsableHolderKeyIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'cnf.jwk', $this->verify($this->build(cnf: null)));
        $this->assertRejected('mandate_invalid_signature', 'cnf.jwk', $this->verify($this->build(cnf: ['jwk' => ['kty' => 'RSA', 'kid' => 'h']])));
    }

    public function testHolderKeyCarryingPrivateMaterialIsRejectedAsAMandateFailureNotAnError(): void
    {
        $jwk = $this->holderJwk() + ['d' => 'AAAA'];

        $this->assertRejected('mandate_invalid_signature', 'cnf.jwk', $this->verify($this->build(cnf: ['jwk' => $jwk])));
    }

    public function testUnsupportedSdAlgIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', '_sd_alg', $this->verify($this->build(claims: ['_sd_alg' => 'md5'])));
    }

    public function testSha384SdAlgIsSupported(): void
    {
        $result = $this->verify($this->build(claims: ['_sd_alg' => 'sha-384'], hash: 'sha384'));

        self::assertTrue($result->verified, (string) $result->failureReason);
    }

    public function testNonIntegerExpIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'exp claim must be an integer', $this->verify($this->build(claims: ['exp' => '9999999999'])));
    }

    public function testNonIntegerNbfIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'not yet valid', $this->verify($this->build(claims: ['nbf' => 'soon'])));
    }

    public function testKeyBindingWithoutIatIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'iat', $this->verify($this->build(kbClaims: ['iat' => null])));
    }

    public function testKeyBindingWithStringIatIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'iat', $this->verify($this->build(kbClaims: ['iat' => (string) self::MINTED_AT])));
    }

    public function testDisclosureThatIsNotAJsonArrayIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'not a JSON array', $this->verify($this->build(extraDisclosures: [Base64Url::encode('{"a":1}')])));
        $this->assertRejected('mandate_invalid_signature', 'not a JSON array', $this->verify($this->build(extraDisclosures: ['***'])));
    }

    /**
     * @return iterable<string, array{list<mixed>, string}>
     */
    public static function badObjectDisclosures(): iterable
    {
        yield 'two members' => [['salt', 'name'], 'salt, a claim name and a value'];
        yield 'empty name' => [['salt', '', 'v'], 'salt, a claim name and a value'];
        yield 'numeric name' => [['salt', 7, 'v'], 'salt, a claim name and a value'];
        yield 'reserved _sd' => [['salt', '_sd', 'v'], 'salt, a claim name and a value'];
        yield 'reserved dots' => [['salt', '...', 'v'], 'salt, a claim name and a value'];
        yield 'collides with iss' => [['salt', 'iss', 'v'], 'collides'];
    }

    /**
     * @param list<mixed> $disclosure
     */
    #[DataProvider('badObjectDisclosures')]
    public function testMalformedObjectDisclosureIsRejected(array $disclosure, string $message): void
    {
        $this->assertRejected('mandate_invalid_signature', $message, $this->verify($this->build(sdDisclosures: [$disclosure])));
    }

    public function testArrayElementDisclosureMustHaveTwoMembers(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'two members', $this->verify($this->build(arrayDisclosure: ['salt', 'a', 'b'])));
    }

    public function testArrayElementDisclosureIsRevealedInPlace(): void
    {
        $result = $this->verify($this->build(arrayDisclosure: ['salt', 'hidden']));

        self::assertTrue($result->verified, (string) $result->failureReason);
        self::assertSame(['visible', 'hidden'], $result->claims['list']);
    }

    public function testArrayElementWithoutADisclosureStaysHidden(): void
    {
        $result = $this->verify($this->build(claims: ['list' => ['visible', ['...' => 'digest-nobody-disclosed']]]));

        self::assertTrue($result->verified, (string) $result->failureReason);
        self::assertSame(['visible'], $result->claims['list']);
    }

    public function testSdClaimThatIsNotAnArrayIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', '_sd claim', $this->verify($this->build(claims: ['_sd' => 'x'])));
        $this->assertRejected('mandate_invalid_signature', '_sd claim', $this->verify($this->build(claims: ['_sd' => [5]])));
    }

    public function testDigestReferencedTwiceIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'more than once', $this->verify($this->build(duplicateDigest: true)));
    }

    public function testIssuerJwtThatIsNotACompactJwsIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'not a compact JWS', $this->verifier()->verify('a.b~kb.kb.kb', []));
    }

    public function testIssuerJwtWithGarbagePayloadIsRejected(): void
    {
        $this->assertRejected('mandate_invalid_signature', 'not valid base64url JSON', $this->verifier()->verify('!!.!!.!!~x.y.z', []));
    }

    public function testTokensAreInterchangeableAcrossKeysOnlyByKid(): void
    {
        $other = (new DefaultSigningKeyManager())->generate('issuer');
        $token = $this->build(issuerHeader: ['kid' => 'issuer']);

        $wrong = (new DefaultSigningKeyManager())->toPublicKey($other);

        $this->assertRejected('mandate_invalid_signature', 'issuer JWT signature', $this->verifier()->verify($token, [$wrong]));
        self::assertTrue($this->verifier()->verify($token, [$wrong, $this->publicOf($this->issuer)])->verified);
    }

    public function testKeyOfAnotherIdIsNotTriedWhenTheHeaderNamesAKid(): void
    {
        $token = $this->build(issuerHeader: ['kid' => 'someone-else']);

        $this->assertRejected('mandate_invalid_signature', 'issuer JWT signature', $this->verify($token));
    }

    private function verifier(?int $maxKeyBindingAge = 300): SdJwtMandateVerifier
    {
        return new SdJwtMandateVerifier($this->clock, 60, $maxKeyBindingAge);
    }

    private function verify(string $presentation): MandateVerificationResult
    {
        return $this->verifier()->verify($presentation, [$this->publicOf($this->issuer)], self::AUDIENCE, self::NONCE);
    }

    private function assertRejected(string $code, string $message, MandateVerificationResult $result): void
    {
        self::assertFalse($result->verified);
        self::assertSame($code, $result->failureCode);
        self::assertSame([], $result->claims);
        self::assertStringContainsString($message, (string) $result->failureReason);
    }

    private function publicOf(ManagedSigningKey $key): PublicSigningKey
    {
        return (new DefaultSigningKeyManager())->toPublicKey($key);
    }

    /**
     * @return array<string, string>
     */
    private function holderJwk(): array
    {
        return $this->publicOf($this->holder)->toJwk();
    }

    private function flipLastSignatureCharacter(string $jws): string
    {
        $last = substr($jws, -1);

        return substr($jws, 0, -1) . ($last === 'A' ? 'B' : 'A');
    }

    /**
     * @return array{presentation: string, key: PublicSigningKey, audience: string, nonce: string, exp: int, nbf: int, disclosed: array<mixed>}
     */
    private function fixture(string $case): array
    {
        $file = dirname(__DIR__, 2) . '/Fixtures/Security/sd-jwt-mandates.json';
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['cases'] ?? null);
        self::assertIsArray($data['cases'][$case] ?? null);
        $entry = $data['cases'][$case];
        self::assertIsString($entry['presentation'] ?? null);
        self::assertIsArray($entry['issuer_jwk'] ?? null);
        self::assertIsArray($entry['disclosed'] ?? null);
        self::assertIsString($data['audience'] ?? null);
        self::assertIsString($data['nonce'] ?? null);
        self::assertIsInt($data['exp'] ?? null);
        self::assertIsInt($data['nbf'] ?? null);

        return [
            'presentation' => $entry['presentation'],
            'key' => PublicSigningKey::fromJwk($entry['issuer_jwk']),
            'audience' => $data['audience'],
            'nonce' => $data['nonce'],
            'exp' => $data['exp'],
            'nbf' => $data['nbf'],
            'disclosed' => $entry['disclosed'],
        ];
    }

    /**
     * Builds a presentation signed with ES256 keys held by this test. Every argument mutates one
     * thing about the baseline so that each test names the single defect it introduces.
     *
     * @param array<string, mixed>       $issuerHeader
     * @param array<string, mixed>       $kbHeader
     * @param array<string, mixed>       $claims         merged over the baseline claims
     * @param array<string, mixed>       $kbClaims       merged over the baseline key binding claims; null removes
     * @param array<string, mixed>|null  $cnf
     * @param list<list<mixed>>          $sdDisclosures  object disclosures referenced from `_sd`
     * @param list<string>               $extraDisclosures appended without any digest pointing at them
     * @param list<mixed>|null           $arrayDisclosure element disclosure referenced from a `list` claim
     */
    private function build(
        array $issuerHeader = [],
        array $kbHeader = [],
        array $claims = [],
        array $kbClaims = [],
        ?array $cnf = ['jwk' => []],
        array $sdDisclosures = [],
        array $extraDisclosures = [],
        ?array $arrayDisclosure = null,
        bool $duplicateDigest = false,
        ?ManagedSigningKey $kbSigner = null,
        string $hash = 'sha256',
    ): string {
        $cnf = $cnf === ['jwk' => []] ? ['jwk' => $this->holderJwk()] : $cnf;
        $disclosures = [];
        $digests = [];
        $encode = static fn (array $parts): string => Base64Url::encode((string) json_encode($parts, JSON_UNESCAPED_SLASHES));

        foreach ($sdDisclosures as $parts) {
            $disclosure = $encode($parts);
            $disclosures[] = $disclosure;
            $digests[] = Base64Url::encode(hash($hash, $disclosure, true));
        }

        $payload = ['iss' => 'agent', 'exp' => self::MINTED_AT + 600, 'cart' => 'c-1'];
        if ($cnf !== null) {
            $payload['cnf'] = $cnf;
        }

        if ($arrayDisclosure !== null) {
            $disclosure = $encode($arrayDisclosure);
            $disclosures[] = $disclosure;
            $payload['list'] = ['visible', ['...' => Base64Url::encode(hash($hash, $disclosure, true))]];
        }

        if ($duplicateDigest) {
            $disclosure = $encode(['salt', 'twice', 1]);
            $disclosures[] = $disclosure;
            $digests = [Base64Url::encode(hash($hash, $disclosure, true)), Base64Url::encode(hash($hash, $disclosure, true))];
        }

        if ($digests !== []) {
            $payload['_sd'] = $digests;
        }

        $payload = $claims + $payload;
        foreach ($payload as $name => $value) {
            if ($value === null) {
                unset($payload[$name]);
            }
        }

        $disclosures = [...$disclosures, ...$extraDisclosures];
        $issuerJwt = $this->jws($issuerHeader + ['alg' => 'ES256', 'typ' => 'dc+sd-jwt'], $payload, $this->issuer);
        $signed = implode('~', [$issuerJwt, ...$disclosures]) . '~';

        $kbPayload = array_filter(
            $kbClaims + ['iat' => self::MINTED_AT, 'aud' => self::AUDIENCE, 'nonce' => self::NONCE, 'sd_hash' => Base64Url::encode(hash($hash, $signed, true))],
            static fn (mixed $value): bool => $value !== null,
        );
        $kbJwt = $this->jws($kbHeader + ['alg' => 'ES256', 'typ' => 'kb+jwt'], $kbPayload, $kbSigner ?? $this->holder);

        return $signed . $kbJwt;
    }

    /**
     * @param array<string, mixed> $header
     * @param array<string, mixed> $payload
     */
    private function jws(array $header, array $payload, ManagedSigningKey $key): string
    {
        $input = Base64Url::encode((string) json_encode($header)) . '.' . Base64Url::encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));

        return $input . '.' . Base64Url::encode((new HttpMessageSigner())->sign($input, $key));
    }
}
