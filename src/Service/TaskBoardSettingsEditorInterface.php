<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Exception\TaskBoardSettingsRefusedException;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;

/**
 * Since 3.11.0 (Beacon 2026-12-01): the port of {@see TaskBoardSettingsEditor}, which saves a board's settings — name,
 * icon, description and slug — as the board settings dialog does. A host's application layer depends on it and can
 * double or decorate it; the container aliases it to the bundle's class. The bundle's controller keeps using the class.
 *
 * No access check: like {@see TaskBoardEditorInterface} it trusts its caller. Before calling it the host checks what the
 * dialog checks: {@see TaskBoardResourceAccessChecker::canManageBoard()}, tenant ownership, validation of the values
 * (`TaskConstraints::boardName()`, `boardSlug()`, `boardIcon()`) and CSRF.
 */
interface TaskBoardSettingsEditorInterface
{
    /**
     * Saves `$data->name`, `icon` ('' or null: none), `description` and `slug` ('' keeps the current one). With
     * `$data->baseDigest` set the save happens only while the board still has the settings that digest was taken from
     * (`BoardSettingsDigest`), checked on the locked row. {@see TaskBoardEvents::BOARD_UPDATED} follows when something
     * changed. Returns the fields that changed (`name`, `icon`, `description`, `slug`).
     *
     * @throws TaskBoardSettingsRefusedException when the board changed meanwhile, or another board of the tenant has the slug: nothing was written
     *
     * @return list<string>
     */
    public function update(TaskBoard $board, TaskBoardFormData $data, object $actor): array;
}
