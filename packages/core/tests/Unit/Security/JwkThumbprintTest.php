<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\JwkThumbprint;

final class JwkThumbprintTest extends TestCase
{
    private const RFC7638_RSA_N = '0vx7agoebGcQSuuPiLJXZptN9nndrQmbXEps2aiAFbWhM78LhWx4cbbfAAtVT86zwu1RK7aPFFxuhDR1L6tSoc_BJECPebWKRXjBZCiFV4n3oknjhMstn64tZ_2W-5JsGY4Hc5n9yBXArwl93lqt7_RN5w6Cf0h4QyQ5v-65YGjQR0_FDW2QvzqY368QQMicAtaSqzs8KJZgnYb9c7d0zgdAZHzu6qMQvRL5hajrn1n91CbOpbISD08qNLyrdkt-bFTWhAI4vMQFh6WeZu0fM4lFd2NcRwr3XPksINHaQ-G_xBniIqbw0Ls1jF44-csFCur-kEgU8awapJzKnqDKgw';

    public function testRfc7638Section31Example(): void
    {
        $jwk = ['kty' => 'RSA', 'n' => self::RFC7638_RSA_N, 'e' => 'AQAB', 'alg' => 'RS256', 'kid' => '2011-04-29'];

        self::assertSame('NzbLsXh8uDCcd-6MNwXF4W_7noWXFZAfHkxZsRGC9Xs', (new JwkThumbprint())->compute($jwk));
    }

    public function testWebBotAuthDraftEd25519Thumbprint(): void
    {
        // RFC 9421 B.1.4 key; the thumbprint is the keyid used in every Web Bot Auth example.
        $jwk = ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs'];

        self::assertSame('poqkLGiymh_W0uP6PZFw-dvez3QJT5SolqXBCW38r0U', (new JwkThumbprint())->compute($jwk));
    }

    public function testOptionalMembersDoNotChangeTheThumbprint(): void
    {
        $bare = ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs'];
        $decorated = $bare + ['kid' => 'k', 'use' => 'sig', 'alg' => 'EdDSA'];

        self::assertSame((new JwkThumbprint())->compute($bare), (new JwkThumbprint())->compute($decorated));
    }

    public function testMemberOrderInTheInputDoesNotMatter(): void
    {
        $a = ['kty' => 'EC', 'crv' => 'P-256', 'x' => 'qIVYZVLCrPZHGHjP17CTW0_-D9Lfw0EkjqF7xB4FivA', 'y' => 'Mc4nN9LTDOBhfoUeg8Ye9WedFRhnZXZJA12Qp0zZ6F0'];
        $b = ['y' => $a['y'], 'x' => $a['x'], 'kty' => 'EC', 'crv' => 'P-256'];

        self::assertSame((new JwkThumbprint())->compute($a), (new JwkThumbprint())->compute($b));
    }

    public function testUnknownKeyTypeIsRejected(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('"DSA"');

        (new JwkThumbprint())->compute(['kty' => 'DSA']);
    }

    public function testMissingKeyTypeIsRejected(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('"NULL"');

        (new JwkThumbprint())->compute([]);
    }

    public function testMissingRequiredMemberIsRejected(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('"y"');

        (new JwkThumbprint())->compute(['kty' => 'EC', 'crv' => 'P-256', 'x' => 'a']);
    }

    public function testEmptyRequiredMemberIsRejected(): void
    {
        $this->expectException(SignatureInvalidException::class);

        (new JwkThumbprint())->compute(['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => '']);
    }
}
