<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use DateTimeImmutable;

/**
 * Since 3.13.0 (Beacon spec 273, TB-1): one entry of the host's time store, as the task's Time section lists it beside
 * the bundle's own manual entries ({@see TaskTimeHostStoreInterface::rows()}). The bundle renders it and links to the
 * host's routes; it never writes it.
 *
 * - `note`: null when the viewer may not read it (or there is none);
 * - `billable`: null when unset;
 * - `voided`: the entry counts in no total (shown struck through, marked "Voided");
 * - `locked`: in a submitted or approved period: shown as such, with no action;
 * - `voidUrl` / `billableUrl`: the host's routes (each opens the host's dialog on demand); null = no action for this
 *   viewer. Ignored while `locked`.
 */
final readonly class TaskTimeHostRow
{
    public function __construct(
        public string $id,
        public string $userLabel,
        public DateTimeImmutable $day,
        public int $minutes,
        public ?string $note,
        public ?bool $billable,
        public bool $voided,
        public bool $locked,
        public ?string $voidUrl,
        public ?string $billableUrl,
    ) {
    }
}
