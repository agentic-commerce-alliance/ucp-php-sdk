<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Ucp\Sdk\Repository\PlatformProfileCacheRepositoryInterface;

final class DoctrineDbalPlatformProfileCacheRepository extends AbstractDoctrineDbalDocumentCache implements PlatformProfileCacheRepositoryInterface
{
    public function __construct(Connection $connection, ?int $maxEntries = null)
    {
        parent::__construct($connection, 'ucp_platform_profile_cache', $maxEntries);
    }
}
