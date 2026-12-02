<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\View;

/**
 * Since 3.14.0 (Beacon 2026-12-01, TB-WIDTH): the host's store of the column width a person chose on a board by dragging a
 * column's edge. Set `board.column_width_preference` to a service implementing it. Without it the width is kept in the
 * browser's local storage, per person and board.
 *
 * With it the bundle reads the stored width when it draws the board (it wins over the board's setting) and no longer writes
 * local storage: the browser fires a bubbling `nowo-task-board:column-width` event on the board
 * (`detail: {boardId, width}`, `width` in pixels, null when the person reset it) and the host saves it. Stateless: no
 * request state in the implementation (FrankenPHP worker mode).
 */
interface TaskBoardColumnWidthPreferenceInterface
{
    /** The width in pixels (224 to 480) the user chose on the board, or null for none. Another value is ignored. */
    public function columnWidth(object $user, string $boardId): ?int;
}
