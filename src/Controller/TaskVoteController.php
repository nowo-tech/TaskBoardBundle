<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Controller;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Exception\TaskVoteRefusedException;
use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Repository\TaskRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskCommentPolicy;
use Nowo\TaskBoardBundle\Service\TaskVoteManager;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\UiKitBundle\Dialog\RemoteDialogTarget;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function is_object;
use function is_string;
use function preg_match;
use function str_starts_with;

/**
 * Since 3.21.0: vote for a card or take the vote back. One POST route for the page's one CSRF-only form (REQ-TWIG-005):
 * each vote button is a submit button of that form with its own `formaction` and `vote=up|down` (an explicit state, so a
 * double click or a retry is idempotent). Who may: anyone who may see the task, on a board that has votes on (a board with
 * votes off, and a task the person cannot see, answer 404 alike: nothing tells that the card exists or has votes); an
 * archived card keeps its votes and takes no change (a flash). The CSRF token is {@see self::CSRF_TOKEN_ID}. Answers JSON
 * (`votes`, `voted`) to a client that asks for it, else goes back to the local `_target_path`, else the task's board.
 * Stateless.
 */
#[AsWriteChannel(WriteChannel::Web)]
final class TaskVoteController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'task_board_vote';

    public const UP = 'up';

    public const DOWN = 'down';

    /**
     * @param array<string, array{path: string, name: string}> $routes
     */
    public function __construct(
        private readonly TaskBoardAccessCheckerInterface $accessChecker,
        private readonly TaskBoardResourceAccessChecker $resourceAccessChecker,
        private readonly TaskRepositoryInterface $taskRepository,
        private readonly TaskVoteManager $votes,
        private readonly TaskCommentPolicy $comments,
        private readonly array $routes,
        private readonly ?TaskBoardTenantContext $tenantContext = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[Route('/tools/task-board/task/{taskId}/vote', name: 'nowo_task_board_task_vote', methods: ['POST'])]
    public function vote(string $taskId, Request $request): Response
    {
        $user = $this->getUser();
        if (!is_object($user) || !$this->accessChecker->canAccess($user)) {
            throw $this->createAccessDeniedException();
        }
        $task = $this->taskRepository->findById($taskId);
        if (!$task instanceof Task || $this->tenantContext?->owns($task->getBoard(), $user) === false || !$this->resourceAccessChecker->canViewTask($user, $task) || !$task->getBoard()->isVotesEnabled()) {
            throw new NotFoundHttpException('Task not found.');
        }
        // Since 3.21.0 (ZLG-L-1): voting takes the comment right too, as the Task API does; a reader who may not comment gets 403.
        if (!$this->comments->canVote($user, $task)) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->logger->warning('TaskBoard write refused: {reason}', ['bundle' => 'nowo_task_board', 'reason' => 'csrf_invalid', 'route' => 'task_vote']);

            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $wanted = $request->request->getString('vote');
        if ($wanted !== self::UP && $wanted !== self::DOWN) {
            throw new BadRequestHttpException('Unknown vote.');
        }

        try {
            $changed = $wanted === self::UP ? $this->votes->vote($task, $user) : $this->votes->unvote($task, $user);
            if ($changed) {
                $this->logger->info('TaskBoard write: {action}', ['bundle' => 'nowo_task_board', 'action' => 'task_vote_' . $wanted, 'task_id' => $taskId, 'board_id' => $task->getBoard()->getId()]);
            }
        } catch (TaskVoteRefusedException $refused) {
            // Since 3.21.0 (ZLG-I-2): voting switched off between the check and the vote says so, not "archived".
            $this->addFlash('error', $refused->reason === TaskVoteRefusedException::DISABLED ? 'task_board.vote.flash.disabled' : 'task_board.vote.flash.archived');
        }

        if ($request->getPreferredFormat() === 'json') {
            return new JsonResponse(['votes' => $this->votes->count($taskId), 'voted' => $this->votes->votedBy($user, [$taskId]) !== []]);
        }

        return $this->back($request, $task);
    }

    private function back(Request $request, Task $task): RedirectResponse
    {
        $target = $request->query->get('_target_path');
        $target = is_string($target) && str_starts_with($target, '/') && preg_match('#^//|\\\\|[\x00-\x1f]#', $target) !== 1 ? RemoteDialogTarget::tryPath($target, null) : null;

        return $target !== null
            ? $this->redirect($target, Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute($this->routes['board']['name'], ['boardId' => $task->getBoard()->getId()], Response::HTTP_SEE_OTHER);
    }
}
