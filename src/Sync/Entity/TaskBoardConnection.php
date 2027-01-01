<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Entity;

use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Support\Text;
use Nowo\TaskBoardBundle\Sync\Dto\SyncCursor;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\ValueObject\Uuid;

use function array_intersect_key;
use function array_key_exists;
use function array_values;
use function count;
use function explode;
use function is_array;
use function is_bool;
use function is_string;
use function min;
use function trim;

use const DATE_ATOM;

/**
 * Since 1.23: the link of a board to one remote list (one per board). It holds the host's opaque connection
 * reference — never a token.
 */
#[ORM\Entity]
#[ORM\Table(name: 'task_board_connections')]
#[ORM\UniqueConstraint(name: 'uniq_task_board_connections_board', columns: ['board_id'])]
class TaskBoardConnection
{
    /** Since 1.28.0: values of the option `unmatchedColumns`. */
    public const UNMATCHED_KEEP = 'keep';

    public const UNMATCHED_DELETE = 'delete';

    private const OPTION_UNMATCHED = 'unmatchedColumns';

    private const OPTION_UNMATCHED_RESOLVED = 'unmatchedColumnsResolvedAt';

    private const OPTION_HISTORY_UNAVAILABLE = 'statusHistoryUnavailable';

    private const OPTION_CREATED_COLUMNS = 'createdColumns';

    private const OPTION_SOURCE_DESCRIPTION = 'sourceDescription';

    /** Since 3.35.1: {@see self::leaveUpdates()}. */
    private const OPTION_UPDATES_LEFT = 'updatesLeftSince';

    private const UPDATES_LEFT_FROM_THE_BEGINNING = 'beginning';

    /** Since 3.2.0 (CU-2): the provider custom fields the import plan's Fields step left out (ids, one per line). */
    public const OPTION_EXCLUDED_FIELDS = 'excludedFields';

    /**
     * Since 3.3.0 (CU-3): the provider custom fields the import plan's Fields step lands on native fields, one
     * `<remote field id>=<target>` per line; the target is {@see self::NATIVE_CREATE} (the board's own field of that
     * provenance, created on first use) or a native field id.
     */
    public const OPTION_NATIVE_FIELDS = 'nativeFields';

    /**
     * Since 3.26.0 (Q-IU-6): whether the sync tags each task "list:<name>" (set by an import plan); absent: the global
     * `sync.list_as_tag`.
     */
    public const OPTION_LIST_AS_TAG = 'listAsTag';

    /** Since 3.26.0 (Q-C-2): an import plan's "checklists" choice; a run of the linked board honours it. */
    public const OPTION_CHECKLISTS = 'checklists';

    /** Since 3.26.0 (Q-C-2): an import plan's "tracked time" choice, recorded only: time comes in plan runs alone. */
    public const OPTION_TIME_ENTRIES = 'timeEntries';

    /** Since 3.3.0 (CU-3): the native target "a board field created for the provider field". */
    public const NATIVE_CREATE = 'create';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'last_run_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastRunAt = null;

    #[ORM\Column(name: 'last_success_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastSuccessAt = null;

    /** The highest remote update time written by the last successful run. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $watermark = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'sync_cursor', type: 'json', nullable: true)]
    private ?array $cursor = null;

    /** Written by {@see SyncStore}'s lock queries. */
    #[ORM\Column(name: 'running_run_id', type: 'string', length: 36, nullable: true)]
    private ?string $runningRunId = null; // @phpstan-ignore property.unusedType

    #[ORM\Column(name: 'heartbeat_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $heartbeatAt = null; // @phpstan-ignore property.unusedType

    /**
     * @param list<string> $containerPath
     * @param array<string, bool|string|null> $options
     */
    public function __construct(
        #[ORM\OneToOne(targetEntity: TaskBoard::class)]
        #[ORM\JoinColumn(name: 'board_id', nullable: false, onDelete: 'CASCADE')]
        private TaskBoard $board,
        #[ORM\Column(type: 'string', length: 32)]
        private string $provider,
        #[ORM\Column(name: 'import_scope', type: 'string', length: 64)]
        private string $importScope,
        #[ORM\Column(name: 'connection_ref', type: 'string', length: 191)]
        private string $connectionRef,
        #[ORM\Column(name: 'container_id', type: 'string', length: 128)]
        private string $containerId,
        #[ORM\Column(name: 'container_label', type: 'string', length: 255)]
        private string $containerLabel,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'created_by_id', nullable: true, onDelete: 'SET NULL')]
        private ?object $createdBy = null,
        #[ORM\Column(name: 'container_path', type: 'json')]
        private array $containerPath = [],
        #[ORM\Column(type: 'json')]
        private array $options = [],
    ) {
        $this->id             = Uuid::generate()->toString();
        $this->createdAt      = new DateTimeImmutable();
        $this->containerLabel = Text::cut($containerLabel, 255);
        $this->containerPath  = array_values($containerPath);
        // A new link has read nothing yet, whatever options it is given.
        unset($this->options[self::OPTION_UPDATES_LEFT]);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getBoard(): TaskBoard
    {
        return $this->board;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getImportScope(): string
    {
        return $this->importScope;
    }

    public function getConnectionRef(): string
    {
        return $this->connectionRef;
    }

    public function getContainerId(): string
    {
        return $this->containerId;
    }

    public function getContainerLabel(): string
    {
        return $this->containerLabel;
    }

    /**
     * @return list<string>
     */
    public function getContainerPath(): array
    {
        return $this->containerPath;
    }

    public function getCreatedBy(): ?object
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastRunAt(): ?DateTimeImmutable
    {
        return $this->lastRunAt;
    }

    public function getLastSuccessAt(): ?DateTimeImmutable
    {
        return $this->lastSuccessAt;
    }

    public function getWatermark(): ?DateTimeImmutable
    {
        return $this->watermark;
    }

    public function getRunningRunId(): ?string
    {
        return $this->runningRunId;
    }

    public function getHeartbeatAt(): ?DateTimeImmutable
    {
        return $this->heartbeatAt;
    }

    /** Since 1.25: the people directory (null until the first run with people, or for 1.23 rows). */
    #[ORM\ManyToOne(targetEntity: TaskSyncDirectory::class)]
    #[ORM\JoinColumn(name: 'directory_id', nullable: true, onDelete: 'SET NULL')]
    private ?TaskSyncDirectory $directory = null;

    /** Since 1.25: `list` (1.23), `folder` or `space`. */
    #[ORM\Column(name: 'source_type', type: 'string', length: 8, options: ['default' => 'list'])]
    private string $sourceType = 'list';

    /** Since 1.25: the plain id of a folder / space source (null = `container_id`, a list). */
    #[ORM\Column(name: 'source_id', type: 'string', length: 128, nullable: true)]
    private ?string $sourceId = null;

    /**
     * Since 1.25: the status → column map of the connection dialog.
     *
     * @var list<array{status: string, column: string, type?: string}>|null
     */
    #[ORM\Column(name: 'status_column_map', type: 'json', nullable: true)]
    private ?array $statusColumnMap = null;

    public function getDirectory(): ?TaskSyncDirectory
    {
        return $this->directory;
    }

    public function setDirectory(?TaskSyncDirectory $directory): self
    {
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->directory = $directory;

        return $this;
    }

    /** Since 1.25: the source as a location (a 1.23 row is its list). */
    public function getLocation(): RemoteLocation
    {
        $kind = RemoteLocationKind::tryFrom($this->sourceType) ?? RemoteLocationKind::List;

        return $kind === RemoteLocationKind::List ? RemoteLocation::list($this->containerId) : new RemoteLocation($kind, $this->sourceId ?? $this->containerId);
    }

    public function setLocation(RemoteLocation $location): self
    {
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->sourceType = $location->kind->value;
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->sourceId = $location->kind === RemoteLocationKind::List ? null : $location->id;

        return $this;
    }

    /**
     * @return list<array{status: string, column: string, type?: string}>
     */
    public function getStatusColumnMap(): array
    {
        return $this->statusColumnMap ?? [];
    }

    /**
     * @param list<array{status: string, column: string, type?: string}> $map column = a column id, "__create" or "__skip"
     */
    public function setStatusColumnMap(array $map): self
    {
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->statusColumnMap = $map === [] ? null : array_values($map);

        return $this;
    }

    public function option(string $name, bool $default): bool
    {
        $value = $this->options[$name] ?? null;

        return is_bool($value) ? $value : $default;
    }

    /**
     * Since 3.2.0 (CU-2): the provider custom fields not imported (the import plan's Fields step).
     *
     * @return list<string>
     */
    public function excludedFields(): array
    {
        $value = $this->options[self::OPTION_EXCLUDED_FIELDS] ?? null;

        return is_string($value) && $value !== '' ? explode("\n", $value) : [];
    }

    /** Since 3.26.0 (Q-IU-6): the sync's own "list as tag" choice; null when the global `sync.list_as_tag` applies. */
    public function listAsTag(): ?bool
    {
        $value = $this->options[self::OPTION_LIST_AS_TAG] ?? null;

        return is_bool($value) ? $value : null;
    }

    /**
     * Since 3.3.0 (CU-3): the provider custom fields landed on native fields, remote field id => target
     * ({@see self::NATIVE_CREATE} or a native field id). Malformed lines are ignored.
     *
     * @return array<string, string>
     */
    public function nativeFields(): array
    {
        $value = $this->options[self::OPTION_NATIVE_FIELDS] ?? null;
        $map   = [];
        foreach (is_string($value) && $value !== '' ? explode("\n", $value) : [] as $line) {
            $parts = explode('=', $line, 2);
            if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                $map[$parts[0]] = $parts[1];
            }
        }

        return $map;
    }

    /** Since 1.28.0: `keep` (default, and for anything else) or `delete`: what the first import does with unmatched columns. */
    public function getUnmatchedColumns(): string
    {
        return ($this->options[self::OPTION_UNMATCHED] ?? null) === self::UNMATCHED_DELETE ? self::UNMATCHED_DELETE : self::UNMATCHED_KEEP;
    }

    /** Since 1.28.0: the choice has been acted on; later syncs never delete a column. */
    public function isUnmatchedColumnsResolved(): bool
    {
        return is_string($this->options[self::OPTION_UNMATCHED_RESOLVED] ?? null);
    }

    public function markUnmatchedColumnsResolved(DateTimeImmutable $at): self
    {
        // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
        $this->options[self::OPTION_UNMATCHED_RESOLVED] = $at->format(DATE_ATOM);

        return $this;
    }

    public function isStatusHistoryUnavailable(): bool
    {
        return ($this->options[self::OPTION_HISTORY_UNAVAILABLE] ?? false) === true;
    }

    public function setStatusHistoryUnavailable(bool $unavailable): self
    {
        if ($unavailable) {
            // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
            $this->options[self::OPTION_HISTORY_UNAVAILABLE] = true;
        } else {
            // @igor-ignore - Doctrine entity field (per-row data owned by the unit of work), not service state.
            unset($this->options[self::OPTION_HISTORY_UNAVAILABLE]);
        }

        return $this;
    }

    /** Since 1.28.0: the columns this connection created, by id (colour and order follow the provider's statuses once). */
    public function addCreatedColumn(string $columnId): self
    {
        // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
        $this->options[self::OPTION_CREATED_COLUMNS] = trim(($this->options[self::OPTION_CREATED_COLUMNS] ?? '') . ' ' . $columnId);

        return $this;
    }

    /**
     * @return list<string>
     */
    public function createdColumns(): array
    {
        $ids = $this->options[self::OPTION_CREATED_COLUMNS] ?? null;

        return is_string($ids) && $ids !== '' ? explode(' ', $ids) : [];
    }

    public function clearCreatedColumns(): self
    {
        // @igor-ignore - Doctrine entity field (per-row data owned by the unit of work), not service state.
        unset($this->options[self::OPTION_CREATED_COLUMNS]);

        return $this;
    }

    /** Since 1.28.0: the provider's description of the source (safe Markdown, read at the end of the first import). */
    public function getSourceDescription(): ?string
    {
        $value = $this->options[self::OPTION_SOURCE_DESCRIPTION] ?? null;

        return is_string($value) ? $value : null;
    }

    public function setSourceDescription(?string $description): self
    {
        if ($description === null) {
            // @igor-ignore - Doctrine entity field (per-row data owned by the unit of work), not service state.
            unset($this->options[self::OPTION_SOURCE_DESCRIPTION]);
        } else {
            // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
            $this->options[self::OPTION_SOURCE_DESCRIPTION] = $description;
        }

        return $this;
    }

    /**
     * Since 3.35.1: a completed *Add new only* run left changed tasks as they were, among those the provider changed since
     * `$since` (null: from the beginning). The watermark moves on, so this says from where the next run that updates reads.
     * A mark already there stays when it goes further back.
     */
    public function leaveUpdates(?DateTimeImmutable $since): self
    {
        if ($this->hasUpdatesLeft()) {
            $before = $this->updatesLeftSince();
            $since  = $before instanceof DateTimeImmutable && $since instanceof DateTimeImmutable ? min($before, $since) : null;
        }
        // @igor-ignore - Doctrine entity field: a row of one request, not a shared service.
        $this->options[self::OPTION_UPDATES_LEFT] = $since?->format(DATE_ATOM) ?? self::UPDATES_LEFT_FROM_THE_BEGINNING;

        return $this;
    }

    public function hasUpdatesLeft(): bool
    {
        return array_key_exists(self::OPTION_UPDATES_LEFT, $this->options);
    }

    /** Null: from the beginning, also for a value nobody can read. Only with {@see self::hasUpdatesLeft()}. */
    public function updatesLeftSince(): ?DateTimeImmutable
    {
        $value = $this->options[self::OPTION_UPDATES_LEFT] ?? null;
        $since = is_string($value) ? DateTimeImmutable::createFromFormat(DATE_ATOM, $value) : false;

        return $since instanceof DateTimeImmutable && $since->format(DATE_ATOM) === $value ? $since : null;
    }

    /** A run that updates read everything since that point. */
    public function clearUpdatesLeft(): self
    {
        // @igor-ignore - Doctrine entity field (per-row data owned by the unit of work), not service state.
        unset($this->options[self::OPTION_UPDATES_LEFT]);

        return $this;
    }

    public function fallbackColumnId(): ?string
    {
        $value = $this->options['fallbackColumnId'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param array<string, bool|string|null> $options
     */
    public function setOptions(array $options): self
    {
        // Since 3.35.1: what the sync has still to read is not a choice: it stays, and nobody brings an old one back.
        unset($options[self::OPTION_UPDATES_LEFT]);
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->options = $options + array_intersect_key($this->options, [self::OPTION_UPDATES_LEFT => true]);

        return $this;
    }

    public function getCursor(): ?SyncCursor
    {
        return is_array($this->cursor) ? SyncCursor::fromArray($this->cursor) : null;
    }

    public function setCursor(?SyncCursor $cursor): self
    {
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->cursor = $cursor?->toArray();

        return $this;
    }

    public function markRun(DateTimeImmutable $at): self
    {
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->lastRunAt = $at;

        return $this;
    }

    public function markSuccess(DateTimeImmutable $at, ?DateTimeImmutable $watermark): self
    {
        // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
        $this->lastSuccessAt = $at;
        if ($watermark instanceof DateTimeImmutable && (!$this->watermark instanceof DateTimeImmutable || $watermark > $this->watermark)) {
            // @igor-ignore - Doctrine entity field; instance-scoped, not a shared service.
            $this->watermark = $watermark;
        }

        return $this;
    }
}
