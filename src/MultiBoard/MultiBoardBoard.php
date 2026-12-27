<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\MultiBoard;

/**
 * Since 2.13.0: a board of the multi-board list after the bundle's own read check: its id, the label of the Board /
 * Project column (the host's label, else the board's name), the board's name and the tenant slug of its links.
 * Since 3.29.0 also the board's numbering prefix (`AIF` for `AIF-12`; null: `#12`).
 */
final readonly class MultiBoardBoard
{
    public function __construct(
        public string $id,
        public string $label,
        public string $name,
        public ?string $tenantSlug = null,
        public ?string $numberPrefix = null,
    ) {
    }
}
