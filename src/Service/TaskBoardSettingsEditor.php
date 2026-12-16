<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\TaskBoardBundle\Doctrine\RecoveringFlusher;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Doctrine\TransactionRollback;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardUpdatedEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Exception\TaskBoardSettingsRefusedException;
use Nowo\TaskBoardBundle\Support\BoardColumnWidth;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;
use Nowo\TaskBoardBundle\Support\ExactKey;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function array_filter;
use function array_keys;
use function hash_equals;
use function is_array;
use function is_string;
use function trim;

/**
 * Since 3.11.0 (Beacon 2026-12-01): the board settings dialog's write — name, icon, description, slug and, since 3.14.0, the columns' width — in one
 * transaction on the locked board row (REQ-RUNTIME-003):
 *
 * - the row is read with a write lock and compared with the digest the dialog showed (`baseDigest`, rule 4): a board
 *   saved (or deleted) meanwhile is refused, nothing written;
 * - a slug another board of the same tenant holds is refused (also when a concurrent write takes it between the check
 *   and the flush: the unique index answers and the transaction is rolled back);
 * - a failure rolls back to the level the caller entered at, closes the connection when that rollback fails at the
 *   outermost level, and the original exception is rethrown.
 *
 * {@see TaskBoardEvents::BOARD_UPDATED} follows the commit when something changed. Stateless (FrankenPHP worker mode).
 */
final readonly class TaskBoardSettingsEditor implements TaskBoardSettingsEditorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ?ManagerRegistry $managerRegistry = null,
    ) {
    }

    public function update(TaskBoard $board, TaskBoardFormData $data, object $actor): array
    {
        $board       = $this->entityManager instanceof TaskBoardEntityManager ? $this->entityManager->attach($board) : $board;
        $name        = trim($data->name);
        $icon        = $data->icon !== null && trim($data->icon) !== '' ? trim($data->icon) : null;
        $description = $data->description !== null && trim($data->description) !== '' ? $data->description : null;
        $asked       = trim($data->slug);
        // A slug that cannot be matched exactly (REQ-SEC-006) or an empty one keeps the board's slug.
        $slug = $asked !== '' && ExactKey::isUsable($asked, 255) ? $asked : $board->getSlug();
        // Since 3.14.0: the columns' width, only when the caller's data carries it (a caller from before keeps the board's); an
        // invalid one keeps the board's.
        // A stored value that is not valid (written outside the setter) counts as none, so the setter below never throws.
        $current = BoardColumnWidth::isValid($board->getColumnWidth()) ? BoardColumnWidth::normalize($board->getColumnWidth()) : null;
        $width   = $data->withColumnWidth && BoardColumnWidth::isValid($data->storedColumnWidth()) ? BoardColumnWidth::normalize($data->storedColumnWidth()) : $current;

        // Since 3.21.0: votes on or off, only when the caller's data carries it (null keeps the board's setting).
        $votes = $data->votesEnabled ?? $board->isVotesEnabled();

        $connection = $this->entityManager->getConnection();
        $level      = $connection->getTransactionNestingLevel();
        $connection->beginTransaction();
        try {
            $this->assertUnchanged($board, $data->baseDigest);
            if ($slug !== $board->getSlug() && $this->slugTaken($board, $slug)) {
                throw new TaskBoardSettingsRefusedException(TaskBoardSettingsRefusedException::SLUG_TAKEN);
            }
            $changed = array_keys(array_filter([
                'name'         => $board->getName() !== $name,
                'icon'         => $board->getIcon() !== $icon,
                'description'  => $board->getDescription() !== $description,
                'slug'         => $board->getSlug() !== $slug,
                'column_width' => $board->getColumnWidth() !== $width,
                'votes'        => $board->isVotesEnabled() !== $votes,
            ]));
            if ($changed !== []) {
                // @igor-ignore - Request data: the row the caller passed, or the private manager's copy of it; not service state.
                $board->setName($name)->setIcon($icon)->setDescription($description)->setSlug($slug)->setColumnWidth($width)->setVotesEnabled($votes);
                RecoveringFlusher::flush($this->entityManager, $this->managerRegistry);
            }
            $connection->commit();
        } catch (Throwable $failure) {
            // Back to the entry level; the connection is closed only if the server already ended the transaction.
            TransactionRollback::toLevel($connection, $level);
            RecoveringFlusher::resetIfClosed($this->entityManager, $this->managerRegistry);
            if ($failure instanceof UniqueConstraintViolationException) {
                throw new TaskBoardSettingsRefusedException(TaskBoardSettingsRefusedException::SLUG_TAKEN, $failure);
            }

            throw $failure;
        }
        if ($changed !== []) {
            $this->eventDispatcher?->dispatch(new BoardUpdatedEvent($board, $actor, $changed), TaskBoardEvents::BOARD_UPDATED);
        }

        return $changed;
    }

    /**
     * The committed settings, read with a write lock (kept until the transaction ends), must be the loaded ones and,
     * with a base digest, the ones the form showed.
     *
     * @throws TaskBoardSettingsRefusedException
     */
    private function assertUnchanged(TaskBoard $board, ?string $baseDigest): void
    {
        $row = $this->entityManager->createQueryBuilder()
            ->select('b.name', 'b.icon', 'b.description', 'b.slug', 'b.columnWidth', 'b.votesEnabled')
            ->from(TaskBoard::class, 'b')
            ->where('b.id = :id')
            ->setParameter('id', $board->getId())
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
        if (!is_array($row)) {
            throw new TaskBoardSettingsRefusedException(TaskBoardSettingsRefusedException::CHANGED);
        }
        $committed = BoardSettingsDigest::ofValues((string) $row['name'], is_string($row['icon']) ? $row['icon'] : null, is_string($row['description']) ? $row['description'] : null, (string) $row['slug'], is_string($row['columnWidth']) ? $row['columnWidth'] : null, (bool) $row['votesEnabled']);
        $loaded    = BoardSettingsDigest::of($board);
        if (!hash_equals($committed, $loaded) || ($baseDigest !== null && $baseDigest !== '' && !hash_equals($committed, $baseDigest))) {
            throw new TaskBoardSettingsRefusedException(TaskBoardSettingsRefusedException::CHANGED);
        }
    }

    /** Another board of the board's tenant holds the slug (as the unique index compares it). */
    private function slugTaken(TaskBoard $board, string $slug): bool
    {
        $builder = $this->entityManager->createQueryBuilder()
            ->select('COUNT(b.id)')
            ->from(TaskBoard::class, 'b')
            ->where('b.slug = :slug')
            ->andWhere('b.id <> :id')
            ->setParameter('slug', $slug)
            ->setParameter('id', $board->getId());
        $tenantKey = $board->getTenantKey();
        if ($tenantKey === null) {
            $builder->andWhere('b.tenantKey IS NULL');
        } else {
            $builder->andWhere('b.tenantKey = :tenantKey')->setParameter('tenantKey', $tenantKey);
        }

        return (int) $builder->getQuery()->getSingleScalarResult() > 0;
    }
}
