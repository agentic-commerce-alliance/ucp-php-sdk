<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\DetokenizeCommand;
use Ucp\Sdk\Domain\Checkout\TokenBinding;
use Ucp\Sdk\Domain\Checkout\TokenizeCommand;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;

/**
 * Reads the tokenization handler requests. The two spec versions bind differently: 2026-08-25 sends
 * `binding: {type, id}` and a sibling `identity`, 2026-04-08 sends `binding: {checkout_id, identity?}`.
 * Both are accepted whichever version was negotiated, since the handler API is versioned by the
 * handler and not by the business profile.
 */
final readonly class TokenizationWireReader
{
    /**
     * @param array<array-key, mixed> $payload
     */
    public function tokenize(array $payload): TokenizeCommand
    {
        $body = WireInput::object($payload, '');
        [$binding, $accessToken] = $this->binding($body);
        $credential = WireInput::object($body['credential'] ?? null, '/credential');
        WireInput::nonEmptyString($credential, 'type', '/credential');

        return new TokenizeCommand($credential, $binding, $accessToken);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public function detokenize(array $payload): DetokenizeCommand
    {
        $body = WireInput::object($payload, '');
        [$binding, $accessToken] = $this->binding($body);

        return new DetokenizeCommand(WireInput::nonEmptyString($body, 'token', ''), $binding, $accessToken);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{TokenBinding, string|null}
     */
    private function binding(array $body): array
    {
        $binding = WireInput::object($body['binding'] ?? null, '/binding');
        $identity = WireInput::optionalObject($binding, 'identity', '/binding') ?? WireInput::optionalObject($body, 'identity', '');
        $accessToken = $identity === null ? null : WireInput::nonEmptyString($identity, 'access_token', '/identity');

        if (array_key_exists('checkout_id', $binding)) {
            return [new TokenBinding(TokenBinding::CHECKOUT, WireInput::nonEmptyString($binding, 'checkout_id', '/binding')), $accessToken];
        }

        return [new TokenBinding(WireInput::nonEmptyString($binding, 'type', '/binding'), WireInput::nonEmptyString($binding, 'id', '/binding')), $accessToken];
    }
}
