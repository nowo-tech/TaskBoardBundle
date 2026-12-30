<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Security;

use Closure;
use Nowo\TaskBoardBundle\Dto\BoardAccessVerdictMemo;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS, Beacon 2026-12-29): the BOARD_ACCESS_CHECK verdicts of {@see TaskBoardResourceAccessChecker}
 * view verdicts for the current request — one event per (user, board, default) instead of one per card — so a page of
 * 5 000 cards asks the host once per board. The answers of the manage / column / import / connection events are never kept;
 * the view decision those checks start from is the kept one.
 *
 * Request-local by construction (FrankenPHP worker mode, kernel reset off): the verdicts live in the main request's
 * attributes ({@see BoardAccessVerdictMemo}), this service holds nothing. They are dropped on a new security token (log in,
 * log out, switch user: the memo answers only for the token it was built under) and after every Doctrine flush
 * ({@see TaskBoardAccessVerdictsFlushListener}: a write may change a membership or a board). A write that does not flush
 * (DBAL, a bulk DQL update) and a transaction rolled back after its flush do not drop them: call {@see self::forget()} when
 * the same request goes on to read. Without a request (a command,
 * a message handler) nothing is kept and every check dispatches its event, as before 3.35.0.
 *
 * @see TaskBoardEvents::BOARD_ACCESS_CHECK
 */
final readonly class TaskBoardAccessVerdicts
{
    /** The request attribute holding the memo. */
    public const ATTRIBUTE = '_nowo_task_board_access_verdicts';

    public function __construct(
        private RequestStack $requestStack,
        private ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    /**
     * The verdict of `$key` for this request, computed by `$decide` the first time.
     *
     * @param Closure(): array{0: bool, 1: bool} $decide [viewable, read-only]
     *
     * @return array{0: bool, 1: bool}
     */
    public function remember(string $key, Closure $decide): array
    {
        $memo = $this->memo();

        // @igor-ignore - the memo lives in the current Request's attributes (one per request), never in this service.
        return $memo instanceof BoardAccessVerdictMemo ? ($memo->get($key) ?? $memo->set($key, $decide())) : $decide();
    }

    /** Drops the verdicts of the current request (after a write). */
    public function forget(): void
    {
        $this->requestStack->getMainRequest()?->attributes->remove(self::ATTRIBUTE);
    }

    private function memo(): ?BoardAccessVerdictMemo
    {
        $request = $this->requestStack->getMainRequest();
        if (!$request instanceof Request) {
            return null;
        }
        $token = $this->tokenStorage?->getToken();
        $memo  = $request->attributes->get(self::ATTRIBUTE);
        if (!$memo instanceof BoardAccessVerdictMemo || !$memo->isFor($token)) {
            $memo = new BoardAccessVerdictMemo($token);
            // @igor-ignore - request-scoped state: the main Request's attributes, dropped with the request.
            $request->attributes->set(self::ATTRIBUTE, $memo);
        }

        return $memo;
    }
}
