<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Import\Dto;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;

use function get_object_vars;

/**
 * Normalized task row produced by any importer.
 */
final readonly class ImportedTaskDto
{
    public function __construct(
        public string $title,
        public ?string $externalId = null,
        public ?string $parentExternalId = null,
        public ?string $status = null,
        public TaskPriority $priority = TaskPriority::Normal,
        public ?string $description = null,
        public ?string $assigneeEmail = null,
        public ?DateTimeImmutable $dueAt = null,
        public ?int $estimatedMinutes = null,
        /** @var list<string> */
        public array $tags = [],
        public ?string $sourceUrl = null,
        /** Since 1.18: when the task starts (the Gantt bar's left end). */
        public ?DateTimeImmutable $startAt = null,
        /**
         * Since 1.18: the Gantt relations of this task, as [other row's external id, type]; "blocked_by X" means X has
         * to finish first.
         *
         * @var list<array{0: string, 1: TaskDependencyType}>
         */
        public array $dependsOn = [],
        /**
         * Since 1.22: when the task was created in the source tool — part of the fingerprint of rows without an id,
         * and the start of a new task whose row has no `startAt` (on create only; the task's own creation date stays
         * the audit time of the import).
         */
        public ?DateTimeImmutable $createdAt = null,
        /**
         * Since 1.22: assignees given by name (no e-mail), resolved through the board's assignee provider by display
         * name when exactly one user matches.
         *
         * @var list<string>
         */
        public array $assigneeNames = [],
        /**
         * Since 1.22: false when the source row has no priority (then `priority` is the default and a re-import keeps
         * the task's priority). Custom importers that leave it out keep the old meaning: the priority is the source's.
         */
        public bool $hasPriority = true,
        /**
         * Since 1.23: every assignee e-mail of the row (a provider sync, the ClickUp JSON export). `assigneeEmail`
         * stays the first one; both are resolved, each user once.
         *
         * @var list<string>
         */
        public array $assigneeEmails = [],
        /** Since 1.25: who created the task in the source tool (provider syncs only). */
        public ?RemotePersonRef $creator = null,
        /**
         * Since 1.25: the assignees as people of the source (provider syncs only), resolved through the people directory.
         *
         * @var list<RemotePersonRef>
         */
        public array $assigneeRefs = [],
    ) {
    }

    /**
     * Since 3.26.0: the same row with other tags (the sync adds its "list:<name>" tag before comparing and writing).
     *
     * @param list<string> $tags
     */
    public function withTags(array $tags): self
    {
        return new self(...['tags' => $tags] + get_object_vars($this));
    }
}
