<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.retention_resolver`): how many days a tenant's trash keeps a batch before
 * {@see TaskBoardTrashInterface::purgeExpired()} purges it. The bundle asks on every run, once per tenant of the run, and
 * keeps nothing across runs (FrankenPHP worker mode); an answer outside 1 – 3650 is clamped. The default answers
 * `trash.retention_days` for every tenant ({@see ConfiguredTaskBoardTrashRetention}).
 */
interface TaskBoardTrashRetentionInterface
{
    /**
     * @param string $tenantKey the batch's tenant key; '' for a board outside any tenant
     */
    public function retentionDays(string $tenantKey): int;
}
