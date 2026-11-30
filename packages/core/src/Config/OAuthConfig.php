<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Internal\Config\ConfigAssert;

final readonly class OAuthConfig
{
    /**
     * @param string|null $issuer the authorization server issuer; null derives it from the base URI
     */
    public function __construct(
        public int $authorizationCodeTtlSeconds = 600,
        public ?string $issuer = null,
    ) {
        ConfigAssert::positive($authorizationCodeTtlSeconds, 'OAuthConfig::$authorizationCodeTtlSeconds');

        if ($issuer !== null) {
            ConfigAssert::baseUri($issuer, 'OAuthConfig::$issuer');
        }
    }
}
