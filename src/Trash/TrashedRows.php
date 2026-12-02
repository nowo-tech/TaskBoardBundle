<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardMetadataListener;
use Nowo\TaskBoardBundle\Entity\Task;

/**
 * Since 3.15.0 (Beacon spec 274): the condition every read of the bundle adds so that boards and tasks in the trash stay
 * out. The trash columns are mapped only with `trash.enabled` ({@see TaskBoardMetadataListener}); without it the condition
 * is a no-op (`1 = 1`), so a host that keeps the trash off needs no schema change. Read from the entity manager's mapping
 * on every call: nothing is kept (FrankenPHP worker mode).
 */
final class TrashedRows
{
    /** The DQL condition "the board or task of `$alias` is live". */
    public static function live(EntityManagerInterface $entityManager, string $alias): string
    {
        return self::mapped($entityManager) ? $alias . '.trashedAt IS NULL' : '1 = 1';
    }

    /** Whether the trash columns are mapped (`trash.enabled`). */
    public static function mapped(EntityManagerInterface $entityManager): bool
    {
        return $entityManager->getClassMetadata(Task::class)->hasField('trashedAt');
    }
}
