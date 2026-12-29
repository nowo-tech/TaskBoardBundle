<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Support\TaskTree;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): which tasks of a board have a card — every live task in a column of the board, or
 * (`board.top_level_only`) only those whose parent the board does not show (no parent, or one on another board,
 * archived or in the trash: the rule of {@see TaskTree::roots()}).
 */
final readonly class BoardCardScope
{
    public function __construct(
        public bool $topLevelOnly,
        public bool $includeCompleted = true,
    ) {
    }

    public static function topLevel(): self
    {
        return new self(true);
    }

    public static function all(): self
    {
        return new self(false);
    }
}
