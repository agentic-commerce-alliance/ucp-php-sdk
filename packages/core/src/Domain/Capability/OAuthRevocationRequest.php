<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A token revocation request (RFC 7009 section 2.1) from a client the bundle has already
 * authenticated.
 */
final class OAuthRevocationRequest
{
    /**
     * @param 'access_token'|'refresh_token'|null $tokenTypeHint the client's hint, or `null` when it
     *                                                            sent none or one RFC 7009 does not
     *                                                            define. A hint narrows where to look
     *                                                            first; a token the hint does not
     *                                                            find is still searched for as the
     *                                                            other type (RFC 7009 section 2.1).
     */
    public function __construct(
        #[\SensitiveParameter]
        public readonly string $token,
        public readonly string $clientId,
        public readonly ?string $tokenTypeHint = null,
    ) {
    }
}
