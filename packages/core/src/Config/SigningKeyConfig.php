<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Internal\Config\ConfigAssert;

final class SigningKeyConfig
{
    /**
     * @param string             $defaultKid       kid the SDK prefers when it signs; another active key is used when none has it
     * @param SignatureAlgorithm $algorithm        `ucp:signing-keys:generate` uses it when `--alg` is not given
     * @param string             $retireAfter      ignored, see the property
     * @param string             $retiredRetention ISO 8601 duration a retired key stays published so in-flight signatures still verify
     */
    public function __construct(
        public readonly string $defaultKid = 'default',
        public readonly SignatureAlgorithm $algorithm = SignatureAlgorithm::Es256,
        /**
         * @deprecated since 1.0.0, ignored: nothing rotates an active key automatically. Retire a key
         *             with `ucp:signing-keys:retire`. The parameter stays so existing configuration
         *             still loads, and is still validated as an ISO 8601 duration.
         */
        public readonly string $retireAfter = 'P30D',
        public readonly string $retiredRetention = 'P30D',
    ) {
        ConfigAssert::nonEmpty($defaultKid, 'SigningKeyConfig::$defaultKid');
        ConfigAssert::isoDuration($retireAfter, 'SigningKeyConfig::$retireAfter');
        ConfigAssert::isoDuration($retiredRetention, 'SigningKeyConfig::$retiredRetention');
    }
}
