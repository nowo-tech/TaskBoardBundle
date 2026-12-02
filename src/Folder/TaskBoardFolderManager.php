<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Folder;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Configuration\BoardColumnsApplier;
use Nowo\TaskBoardBundle\Configuration\BoardColumnSpec;
use Nowo\TaskBoardBundle\Configuration\BoardColumnsRefusedException;
use Nowo\TaskBoardBundle\Doctrine\RecoveringFlusher;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TransactionRollback;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskBoardFolder;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskReopenRefusedException;
use Nowo\TaskBoardBundle\Port\Snapshots;
use Nowo\TaskBoardBundle\Service\TaskColumnFollow;
use Nowo\TaskBoardBundle\Service\TaskEventDeferral;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\ColumnTasks;
use Nowo\TaskBoardBundle\Support\ColumnTypes;
use Nowo\TaskBoardBundle\Sync\Status\StatusColumns;
use Nowo\TaskBoardBundle\Transition\AllowAllColumnTransitionPolicy;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionPolicyInterface;
use Nowo\TaskBoardBundle\Trash\TrashedRows;
use Nowo\TaskBoardBundle\ValueObject\BoardColumnSnapshot;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Throwable;

use function array_filter;
use function array_key_last;
use function array_map;
use function array_values;
use function implode;
use function in_array;
use function max;
use function mb_strlen;
use function strcmp;
use function trim;
use function usort;

/**
 * Since 2.19.0 (Beacon spec 234, FR-031): the folders of a tenant and the boards in them, on entities — what the Task API
 * and {@see TaskBoardRestructurer} call. Every write asks {@see TaskBoardRestructurePolicyInterface} first, then runs in a
 * transaction it opens and closes; a failed flush leaves the entity manager open ({@see RecoveringFlusher}).
 *
 * Tenant keys are compared byte for byte (`===`) after every lookup (REQ-SEC-006): a folder of another tenant is
 * `not_found`, as an unknown id. Stateless (REQ-RUNTIME-002).
 */
final readonly class TaskBoardFolderManager
{
    /** The longest Markdown description kept (64 KiB of text, as a board's). */
    public const DESCRIPTION_MAX = 65535;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardRestructurePolicyInterface $policy,
        private ?ManagerRegistry $managerRegistry = null,
        // Since 2.19.0 (FR-034): a board moved into a folder with a shared status set takes its columns.
        private BoardColumnsApplier $columnsApplier = new BoardColumnsApplier(),
        // Since 2.19.0 (audit PW-H1 / PW-L5): history rows and events for the tasks a column change moves or completes.
        private TaskColumnFollow $follow = new TaskColumnFollow(),
        private ?TaskEventDeferral $events = null,
        // Since 2.20.0 (audit PW-D2-L1): asked for every task a column map moves, before the write.
        private ColumnTransitionPolicyInterface $transitions = new AllowAllColumnTransitionPolicy(),
        // Since 3.0.0 (audit ZAS-V1): TaskBoard rows the application's manager holds are read again by id at each write
        // entry (none: a service built by hand works on the rows it is given, as in 2.x).
        private ?TaskBoardEntityManager $rows = null,
    ) {
    }

    /**
     * The folders of the tenant, by position then name.
     *
     * @return list<TaskBoardFolder>
     */
    public function folders(?string $tenantKey): array
    {
        $query = $this->entityManager->createQueryBuilder()->select('f')->from(TaskBoardFolder::class, 'f');
        $tenantKey === null ? $query->where('f.tenantKey IS NULL') : $query->where('f.tenantKey = :tenant')->setParameter('tenant', $tenantKey);
        /** @var list<TaskBoardFolder> $folders */
        $folders = $query->getQuery()->getResult();
        $folders = array_values(array_filter($folders, static fn (TaskBoardFolder $folder): bool => $folder->getTenantKey() === $tenantKey));
        usort($folders, static fn (TaskBoardFolder $a, TaskBoardFolder $b): int => [$a->getPosition(), $a->getName(), $a->getId()] <=> [$b->getPosition(), $b->getName(), $b->getId()]);

        return $folders;
    }

    /** A folder by id; null when unknown, or not exactly that id (REQ-SEC-006). */
    public function find(string $folderId): ?TaskBoardFolder
    {
        if ($folderId === '' || mb_strlen($folderId) > 36) {
            return null;
        }
        $folder = $this->entityManager->find(TaskBoardFolder::class, $folderId);

        return $folder instanceof TaskBoardFolder && $folder->getId() === $folderId ? $folder : null;
    }

    /**
     * The boards in the folder, archived ones included with `$archived`, by name. Since 3.15.0 (spec 274): never a board in
     * the trash (no list shows it, and the folder's shared statuses no longer change it until it is restored).
     *
     * @return list<TaskBoard>
     */
    public function boardsIn(TaskBoardFolder $folder, bool $archived = false): array
    {
        $query = $this->entityManager->createQueryBuilder()->select('b')->from(TaskBoard::class, 'b')
            ->where('IDENTITY(b.folder) = :folder')->setParameter('folder', $folder->getId());
        if (!$archived) {
            $query->andWhere('b.archivedAt IS NULL');
        }
        $query->andWhere(TrashedRows::live($this->entityManager, 'b'));
        /** @var list<TaskBoard> $boards */
        $boards = $query->getQuery()->getResult();
        $boards = array_values(array_filter($boards, static fn (TaskBoard $board): bool => $board->getFolderId() === $folder->getId() && $board->getTenantKey() === $folder->getTenantKey()));
        usort($boards, static fn (TaskBoard $a, TaskBoard $b): int => strcmp($a->getName(), $b->getName()) ?: strcmp($a->getId(), $b->getId()));

        return $boards;
    }

    /**
     * @throws TaskBoardRestructureRefusedException `not_allowed`, `invalid`
     */
    public function create(object $actor, ?string $tenantKey, string $name, ?string $description = null, ?int $position = null): TaskBoardFolder
    {
        if (!$this->policy->mayManageFolders($actor, $tenantKey)) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_ALLOWED);
        }
        $name = $this->name($name);
        $this->description($description);
        $position ??= $this->nextPosition($tenantKey);
        $folder = new TaskBoardFolder($name, $tenantKey, $description, $position);
        $this->write(function () use ($folder): void {
            $this->entityManager->persist($folder);
        });

        return $folder;
    }

    /**
     * @throws TaskBoardRestructureRefusedException `not_allowed`, `invalid`
     */
    public function update(object $actor, TaskBoardFolder $folder, string $name, ?string $description, int $position): TaskBoardFolder
    {
        $folder = $this->own($folder);
        if (!$this->policy->mayManageFolders($actor, $folder->getTenantKey())) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_ALLOWED);
        }
        $name = $this->name($name);
        $this->description($description);
        $this->write(static function () use ($folder, $name, $description, $position): void {
            // @igor-ignore - Request data: the row the caller passed, or TaskBoard's own copy of it (own(), audit ZAS-V1); not service state.
            $folder->setName($name)->setDescription($description)->setPosition($position);
        });

        return $folder;
    }

    /**
     * @throws TaskBoardRestructureRefusedException `not_allowed`, `not_empty`
     */
    public function delete(object $actor, TaskBoardFolder $folder): void
    {
        $folder = $this->own($folder);
        if (!$this->policy->mayManageFolders($actor, $folder->getTenantKey())) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_ALLOWED);
        }
        $this->write(function () use ($folder): void {
            // Counted inside the transaction, so a board moved in meanwhile is seen (any tenant: SET NULL is never relied on).
            $count = (int) $this->entityManager->createQueryBuilder()->select('COUNT(b.id)')->from(TaskBoard::class, 'b')
                ->where('IDENTITY(b.folder) = :folder')->setParameter('folder', $folder->getId())->getQuery()->getSingleScalarResult();
            if ($count > 0) {
                throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_EMPTY, ['%count%' => $count]);
            }
            $this->entityManager->remove($folder);
        });
    }

    /**
     * Puts the board in the folder, or out of any (null). Needs the policy on the board, and on the folders' tenant when a
     * folder is named (`mayManageFolders()`, since 2.19.0 audit PW-H1). Leaving a folder keeps the board's dependencies
     * on the folder's other boards (audit PW-I4): {@see TaskBoardDependencyScope} only decides which new ones are allowed.
     * Into a folder with a shared status set the board takes its columns (FR-034): `$columnMap` (current column id or
     * name => a column name of the set) moves the tasks of a column the set does not have; joining such a folder needs the
     * restructure right on every board already in it (audit PW-D1-L1).
     *
     * @param array<string, string> $columnMap
     *
     * @throws TaskBoardRestructureRefusedException `not_found` (another tenant), `not_allowed`, `columns_in_use`, `invalid`
     */
    public function moveBoard(object $actor, TaskBoard $board, ?TaskBoardFolder $folder, array $columnMap = [], ?ColumnTransitionVia $via = null): void
    {
        $board  = $this->own($board);
        $folder = $folder instanceof TaskBoardFolder ? $this->own($folder) : null;
        if ($folder instanceof TaskBoardFolder && $folder->getTenantKey() !== $board->getTenantKey()) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_FOUND);
        }
        if (!$this->policy->mayRestructureBoard($actor, Snapshots::board($board))) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_ALLOWED);
        }
        // Audit PW-H1: joining a folder needs the folder right of its tenant too, as the docblock always said.
        if ($folder instanceof TaskBoardFolder && !$this->policy->mayManageFolders($actor, $folder->getTenantKey())) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_ALLOWED);
        }
        if ($board->getFolderId() === $folder?->getId()) {
            return;
        }
        // Audit PW-D1-L1: a folder that shares its statuses is changed by every board that joins it (from then on a
        // column change needs the right on the newcomer too), so joining needs what changing the set needs: the
        // restructure right on every board already in it.
        if ($folder instanceof TaskBoardFolder && $folder->getStatusSet() !== null) {
            foreach ($this->boardsIn($folder, true) as $member) {
                if (!$this->policy->mayRestructureBoard($actor, Snapshots::board($member))) {
                    throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::NOT_ALLOWED);
                }
            }
        }
        // Since 2.20.0 (audit PW-D2-L1): the tasks the shared set moves are asked of the column transition policy first.
        $joined = $folder?->getStatusSet();
        if ($joined !== null) {
            $this->checkColumns($board, $joined, $columnMap);
            $this->assertColumnTransitions($board, $joined, $columnMap, $actor, $via);
        }
        $this->write(function () use ($board, $folder, $columnMap, $actor): void {
            // The columns first: a refusal there leaves the board, in memory too, where it was.
            $set = $folder?->getStatusSet();
            if ($set !== null) {
                $this->applyColumns($board, $set, $columnMap, $actor);
            }
            $board->changeFolder($folder);
        });
    }

    /**
     * @return list<string>
     */
    public function boardIds(TaskBoardFolder $folder): array
    {
        return array_map(static fn (TaskBoard $board): string => $board->getId(), $this->boardsIn($folder, true));
    }

    /**
     * Since 2.19.0 (FR-034): makes the board's columns the set, inside the caller's transaction (no flush).
     *
     * @param list<BoardColumnSpec> $set
     * @param array<string, string> $columnMap
     *
     * @throws TaskBoardRestructureRefusedException `columns_in_use` (`board`, `columns`), `invalid` (`field` columns),
     *                                              `quota` (reopened tasks over the host's limit)
     */
    public function applyColumns(TaskBoard $board, array $set, array $columnMap = [], ?object $actor = null): void
    {
        $board = $this->own($board);
        $this->columns(function () use ($board, $set, $columnMap, $actor): void {
            $before = $this->follow->snapshot($board);
            foreach ($this->columnsApplier->apply($board, $set, $columnMap) as $removed) {
                $this->entityManager->remove($removed);
            }
            // The columns the set adds: persisted before a task points at them.
            foreach ($board->getColumns() as $column) {
                $this->entityManager->persist($column);
            }
            // Audit PW-H1 / PW-L5: the moved or completed tasks get their history rows (this flush) and events (after the
            // commit of the caller's write; dropped on a rollback).
            foreach ($this->follow->record($board, $before, $actor) as [$event, $name]) {
                $this->events?->dispatchSaved($event, $name);
            }
        });
    }

    /**
     * Since 2.20.0 (audit PW-D2-L1): the column transition policy, asked for every live task that `$set` with `$columnMap`
     * moves to another status (a merged or mapped column, also when the column row is kept and renamed; a task whose
     * column keeps its name is not asked),
     * through `$via` (none: `web`, operation `columns`), against the column as the set makes it (its type and humans-only
     * flag). Called before the write; the first refusal stops the change and nothing is written.
     *
     * @param list<BoardColumnSpec> $set
     * @param array<string, string> $columnMap
     *
     * @throws ColumnTransitionRefusedException
     * @throws TaskBoardRestructureRefusedException the refusals of {@see self::checkColumns()}
     */
    public function assertColumnTransitions(TaskBoard $board, array $set, array $columnMap, object $actor, ?ColumnTransitionVia $via = null): void
    {
        /** @var array<string, int|null> $target */
        $target  = $this->columns(fn (): array => $this->columnsApplier->check($board, $set, $columnMap));
        $current = ColumnTypes::ordered($board);
        $kept    = [];
        foreach ($current as $column) {
            $index = $target[$column->getId()];
            if ($index !== null && !isset($kept[$index])) {
                $kept[$index] = $column;
            }
        }
        $via ??= ColumnTransitionVia::web(ColumnTransitionVia::OP_COLUMNS);
        $last = array_key_last($set);
        foreach ($current as $column) {
            $index = $target[$column->getId()];
            // Removed (it holds no live task: checked), or kept under its own name: its tasks stay where they are. A column the
            // map takes to another status (even when the column row is kept and renamed) moves its tasks: they are asked.
            if ($index === null || (($kept[$index] ?? null) === $column && StatusColumns::normalize($column->getName()) === StatusColumns::normalize($set[$index]->name))) {
                continue;
            }
            $spec = $set[$index];
            $to   = new BoardColumnSnapshot($kept[$index]?->getId() ?? '', $board->getId(), $spec->name, $index, $spec->humansOnly, $index === $last, $spec->type->value);
            $from = Snapshots::column($column, $column === $current[array_key_last($current)], $current);
            foreach (ColumnTasks::of($this->entityManager, $column) as $task) {
                if ($task->isArchived()) {
                    continue;
                }
                $transition = new ColumnTransition(Snapshots::board($board), Snapshots::task($task), $from, $to, $actor, ActorId::of($actor), $via, array_values($task->getTags()));
                $decision   = $this->transitions->decide($transition);
                if (!$decision->allowed) {
                    throw new ColumnTransitionRefusedException($transition, $decision);
                }
            }
        }
    }

    /**
     * Since 2.19.0: every refusal of {@see self::applyColumns()}, changing nothing.
     *
     * @param list<BoardColumnSpec> $set
     * @param array<string, string> $columnMap
     *
     * @throws TaskBoardRestructureRefusedException
     */
    public function checkColumns(TaskBoard $board, array $set, array $columnMap = []): void
    {
        $this->columns(fn (): array => $this->columnsApplier->check($board, $set, $columnMap));
    }

    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @throws TaskBoardRestructureRefusedException
     *
     * @return T
     */
    private function columns(callable $call): mixed
    {
        try {
            return $call();
        } catch (BoardColumnsRefusedException $refused) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::COLUMNS_IN_USE, ['board' => $refused->boardId, 'columns' => implode(', ', $refused->columns)]);
        } catch (InvalidArgumentException) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::INVALID, ['field' => 'columns']);
        } catch (TaskReopenRefusedException $refused) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::QUOTA, [], $refused->getMessage());
        }
    }

    /**
     * Since 2.19.0 (audit PW-D1-I3): the actor as an entity of this manager when Doctrine maps its class (a reference by its
     * id), so a write on its behalf flushes even when the object came from another manager or was detached; otherwise the
     * object as it is.
     */
    public function managedActor(object $actor): object
    {
        if ($this->entityManager->contains($actor) || $this->entityManager->getMetadataFactory()->isTransient($actor::class)) {
            return $actor;
        }
        $metadata = $this->entityManager->getClassMetadata($actor::class);
        $id       = $metadata->getIdentifierValues($actor);

        return $id === [] || in_array(null, $id, true) ? $actor : ($this->entityManager->getReference($metadata->getName(), $id) ?? $actor);
    }

    /**
     * Since 2.19.0: runs `$change` in a transaction of the manager ({@see self::write()}); on a failure the entity manager
     * is closed and reset, so in-memory changes of a refused multi-step write are dropped (refusals known in advance are
     * checked before, see {@see self::checkColumns()}).
     *
     * @param callable(): void $change
     */
    public function transactional(callable $change): void
    {
        $this->write($change, true);
    }

    /**
     * @throws TaskBoardRestructureRefusedException
     */
    private function name(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > TaskBoardFolder::NAME_MAX) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::INVALID, ['field' => 'name']);
        }

        return $name;
    }

    /**
     * @throws TaskBoardRestructureRefusedException
     */
    private function description(?string $description): void
    {
        if ($description !== null && mb_strlen($description) > self::DESCRIPTION_MAX) {
            throw new TaskBoardRestructureRefusedException(TaskBoardRestructureRefusedException::INVALID, ['field' => 'description']);
        }
    }

    private function nextPosition(?string $tenantKey): int
    {
        $last = -1;
        foreach ($this->folders($tenantKey) as $folder) {
            $last = max($last, $folder->getPosition());
        }

        return $last + 1;
    }

    /**
     * Runs `$change` and flushes in a transaction of its own (a savepoint inside the caller's).
     *
     * @param callable(): void $change
     */
    private function write(callable $change, bool $discardOnFailure = false): void
    {
        $connection = $this->entityManager->getConnection();
        $level      = $connection->getTransactionNestingLevel();
        $connection->beginTransaction();
        $this->events?->begin();
        try {
            $change();
            RecoveringFlusher::flush($this->entityManager, $this->managerRegistry);
            $connection->commit();
        } catch (Throwable $failure) {
            $this->events?->rollBack();
            // Since 2.20.0 (audit PX-L6): back to the entry level; the connection is closed only if the server ended it.
            TransactionRollback::toLevel($connection, $level);
            // A multi-step write (transactional()) may have changed entities in memory before it failed: the manager is
            // closed so no later flush writes half of it, then reset (worker mode with kernel reset off).
            if ($discardOnFailure && $this->entityManager->isOpen()) {
                $this->entityManager->close();
            }
            RecoveringFlusher::resetIfClosed($this->entityManager, $this->managerRegistry);

            throw $failure;
        }
        $this->events?->commit(false);
    }

    /**
     * @template T of object
     *
     * @param T $row
     *
     * @return T
     */
    private function own(object $row): object
    {
        return $this->rows instanceof TaskBoardEntityManager ? $this->rows->attach($row) : $row;
    }
}
