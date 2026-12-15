<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Ui;

/**
 * Since 3.20.0 (Beacon spec 284, UiKit 2.84 host header actions slot): the subject types TaskBoard passes to UiKit's
 * `header_slot` partial. A host's `Nowo\UiKitBundle\HeaderSlot\HeaderActionsProviderInterface` compares the
 * `$subjectType` it is asked for against these constants (never the literal strings) and returns nothing for the others.
 * The subject id is the board's or the task's id; the viewer is the authenticated user.
 */
final class TaskBoardHeaderSubjects
{
    /** The full task page and the task panel (drawer): the subject id is the task's id. */
    public const TASK = 'task';

    /** The board's pages (board, list, Gantt, calendar): the subject id is the board's id. */
    public const BOARD = 'task_board';

    /** Every subject type of the bundle. */
    public const ALL = [self::TASK, self::BOARD];

    private function __construct()
    {
    }
}
