<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Ucp\Sdk\Repository\AgentKeyDirectoryCacheRepositoryInterface;

final class DoctrineDbalAgentKeyDirectoryCacheRepository extends AbstractDoctrineDbalDocumentCache implements AgentKeyDirectoryCacheRepositoryInterface
{
    public function __construct(Connection $connection, ?int $maxEntries = null)
    {
        parent::__construct($connection, 'ucp_agent_key_directory_cache', $maxEntries);
    }
}
