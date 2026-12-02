<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

/**
 * Since 3.15.0 (spec 274): the default retention — `trash.retention_days` for every tenant.
 */
final readonly class ConfiguredTaskBoardTrashRetention implements TaskBoardTrashRetentionInterface
{
    public function __construct(private int $days = TaskBoardTrashInterface::DEFAULT_RETENTION_DAYS)
    {
    }

    public function retentionDays(string $tenantKey): int
    {
        return $this->days;
    }
}
