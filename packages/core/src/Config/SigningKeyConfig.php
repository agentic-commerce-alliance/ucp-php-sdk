<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Internal\Config\ConfigAssert;

final class SigningKeyConfig
{
    /**
     * @param string $retireAfter      ISO 8601 duration after which an active key is rotated out
     * @param string $retiredRetention ISO 8601 duration a retired key stays published so in-flight signatures still verify
     */
    public function __construct(
        public readonly string $defaultKid = 'default',
        public readonly SignatureAlgorithm $algorithm = SignatureAlgorithm::Es256,
        public readonly string $retireAfter = 'P30D',
        public readonly string $retiredRetention = 'P30D',
    ) {
        ConfigAssert::nonEmpty($defaultKid, 'SigningKeyConfig::$defaultKid');
        ConfigAssert::isoDuration($retireAfter, 'SigningKeyConfig::$retireAfter');
        ConfigAssert::isoDuration($retiredRetention, 'SigningKeyConfig::$retiredRetention');
    }
}
