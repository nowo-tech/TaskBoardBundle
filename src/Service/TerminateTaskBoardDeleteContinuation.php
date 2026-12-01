<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Service;

use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * Since 3.11.0 (Beacon 2026-12-01): the default {@see TaskBoardDeleteContinuationInterface}. A deletion scheduled during
 * a request goes on at `kernel.terminate` (after the response was sent; before the realtime collector publishes and
 * before the request boundary clears the private manager), one eraser slice after another, with the same person, until
 * the board is gone or {@see self::MAX_SLICES} slices ran. A board still there afterwards keeps its remaining tasks:
 * deleting it again goes on from there. A failure is logged by class and never reaches the response.
 *
 * Since 3.11.1 (audit ZGN-L4): before each slice the board's provider link is read again ({@see SyncStore::findConnection()});
 * a board linked to a provider since the delete was confirmed stops the deletion with a warning (the slice would unlink
 * it silently): its remaining tasks stay, and the *Delete board* dialog refuses it until it is unlinked.
 *
 * It runs after the response, with no current request (audits ZGN-I2, ZGN-I3): the worker (or PHP-FPM process) stays
 * busy for up to {@see self::MAX_SLICES} eraser time budgets, a mod_php client may wait for it, and a host access
 * listener that reads the current request sees none. Big boards are better finished by a Messenger handler through
 * `board.delete_continuation`.
 *
 * Worker mode (REQ-RUNTIME-003): the scheduled deletions belong to the running request only; they are taken at its
 * terminate and dropped by {@see self::reset()} between requests.
 */
final class TerminateTaskBoardDeleteContinuation implements TaskBoardDeleteContinuationInterface, EventSubscriberInterface, ResetInterface
{
    /** Slices run after a response, each within the eraser's time budget. */
    public const MAX_SLICES = 15;

    /** @var list<array{0: TaskBoard, 1: object, 2: EraseCursor}> */
    private array $pending = [];

    public function __construct(
        private readonly TaskBoardEraser $eraser,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly int $batchSize = 200,
        // Since 3.11.1 (audit ZGN-L4): the provider link, read again before each slice (null: sync is not wired).
        private readonly ?SyncStore $syncStore = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // After the response; before TaskBoardChangeCollector (-1024) and the request boundary (-4096).
        return [KernelEvents::TERMINATE => ['onTerminate', -512]];
    }

    public function schedule(TaskBoard $board, object $actor, EraseCursor $cursor): void
    {
        // @igor-ignore - Held for the running request only: taken at its terminate and emptied by reset() between worker requests.
        $this->pending[] = [$board, $actor, $cursor];
    }

    /** `kernel.terminate` is the main request's only. */
    public function onTerminate(): void
    {
        $pending       = $this->pending;
        $this->pending = [];
        foreach ($pending as [$board, $actor, $cursor]) {
            $this->finish($board, $actor, $cursor);
        }
    }

    public function reset(): void
    {
        $this->pending = [];
    }

    private function finish(TaskBoard $board, object $actor, EraseCursor $cursor): void
    {
        $boardId = $board->getId();
        try {
            for ($slice = 0; $slice < self::MAX_SLICES; ++$slice) {
                if ($this->syncStore?->findConnection($board) instanceof TaskBoardConnection) {
                    $this->logger->warning('TaskBoard: a board deletion stopped after the response: the board was linked to a provider meanwhile; unlink it and delete it again.', ['bundle' => 'nowo_task_board', 'board_id' => $boardId]);

                    return;
                }
                $progress = $this->eraser->deleteBoard($board, $actor, $this->batchSize, $cursor);
                if ($progress->done || !$progress->cursor instanceof EraseCursor) {
                    $this->logger->info('TaskBoard write: {action}', ['bundle' => 'nowo_task_board', 'action' => 'board_delete_continued', 'board_id' => $boardId]);

                    return;
                }
                $cursor = $progress->cursor;
            }
            $this->logger->warning('TaskBoard: a board deletion did not finish after the response; delete the board again to go on.', ['bundle' => 'nowo_task_board', 'board_id' => $boardId]);
        } catch (Throwable $failure) {
            $this->logger->error('TaskBoard: a board deletion failed after the response; delete the board again to go on.', ['bundle' => 'nowo_task_board', 'board_id' => $boardId, 'exception_class' => $failure::class]);
        }
    }
}
