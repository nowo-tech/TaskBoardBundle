<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\WebUrl;

use Nowo\TaskBoardBundle\Api\Hook\TaskApiUsersInterface;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskBoardWebUrlResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskBoardWebUrlTarget;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

use function is_array;
use function is_string;
use function parse_url;
use function preg_match;
use function str_contains;
use function strlen;
use function strstr;
use function strtolower;

/**
 * Since 3.20.0 (Beacon Desktop): the client API's `webUrl` of a board, a task or a comment.
 *
 * - With a host {@see TaskBoardWebUrlResolverInterface} (`client_api.web_url_resolver`), its answer; null stays null.
 * - Without one (the default {@see NullTaskBoardWebUrlResolver}), the bundle's own board and task pages (`routes.board`,
 *   `routes.task`, absolute): the task detail has linked the task page since 3.4.0. A route that needs more than the id
 *   (a tenant path) gives null.
 * - A comment's URL is its task's URL with `#` and {@see TaskBoardWebUrlTarget::commentAnchor()} (a fragment the task's
 *   URL had is replaced).
 * - Null whenever the reader may not open the page in the web UI (the board's or the task's view check), and for any URL
 *   {@see self::isAcceptable()} refuses. A resolver that throws, or a users hook that refuses the
 *   reader's id, is logged by class name only and gives null.
 *
 * Stateless (worker mode): nothing is kept between calls.
 */
final readonly class TaskBoardWebUrls
{
    /** Longest URL kept. */
    public const MAX_LENGTH = 2048;

    /**
     * @param TaskBoardWebUrlResolverInterface $resolver The application's resolver (default: none)
     * @param TaskBoardResourceAccessChecker $access Whether the reader may open the board or the task in the web UI
     * @param TaskApiUsersInterface $users The reader's public id
     * @param UrlGeneratorInterface|null $urls The router, for the bundle's own pages
     * @param string|null $boardRoute The name of the board route (`routes.board`)
     * @param string|null $taskRoute The name of the task route (`routes.task`)
     * @param LoggerInterface|null $logger Where a failing resolver is reported
     */
    public function __construct(
        private TaskBoardWebUrlResolverInterface $resolver,
        private TaskBoardResourceAccessChecker $access,
        private TaskApiUsersInterface $users,
        private ?UrlGeneratorInterface $urls = null,
        private ?string $boardRoute = null,
        private ?string $taskRoute = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The URL of a board, for a reader who may open it.
     */
    public function board(object $reader, TaskBoard $board, ?string $contextKey = null): ?string
    {
        if (!$this->access->canViewBoard($reader, $board)) {
            return null;
        }

        return $this->resolve($reader, TaskBoardWebUrlTarget::BOARD, $board, null, $contextKey, $this->boardRoute, ['boardId' => $board->getId()]);
    }

    /**
     * The URL of a task, for a reader who may open it.
     */
    public function task(object $reader, Task $task, ?string $contextKey = null): ?string
    {
        if (!$this->access->canViewTask($reader, $task)) {
            return null;
        }
        $board = $task->getBoard();

        return $this->resolve($reader, TaskBoardWebUrlTarget::TASK, $board, $task->getId(), $contextKey, $this->taskRoute, ['taskId' => $task->getId()]);
    }

    /**
     * A comment's URL from its task's (already checked for the reader): the task's URL and the comment's anchor.
     *
     * @param string|null $taskUrl The task's `webUrl`
     */
    public static function comment(?string $taskUrl, string $commentId): ?string
    {
        if ($taskUrl === null) {
            return null;
        }
        $base = strstr($taskUrl, '#', true);
        $url  = (is_string($base) ? $base : $taskUrl) . '#' . TaskBoardWebUrlTarget::commentAnchor($commentId);

        return self::isAcceptable($url) ? $url : null;
    }

    /**
     * Whether a URL may be handed to a client (the hardening of ChatKit 2.18.1, audit ZKA-L1, https only):
     * - absolute `https:` with a host, at most MAX_LENGTH bytes;
     * - no backslash anywhere (WHATWG parsers read `\` as `/` in an http URL: `https://evil.example\good.example`);
     * - no whitespace, control, format or separator character anywhere (ASCII and Unicode: `[\p{C}\p{Z}]`, which covers
     *   U+202E RIGHT-TO-LEFT OVERRIDE, U+2028 LINE SEPARATOR and U+0085 NEXT LINE); a URL that is not valid UTF-8 is refused;
     * - an ASCII host only, without `%` (an internationalised host must be given in punycode, `xn--…`; a percent-encoded
     *   host is read differently by different parsers, ZKC-I1): a homoglyph host such as Cyrillic `аррӏе.com` is refused;
     * - no user info (`https://good.example@evil.example` names the host `evil.example`).
     * A `@` after the host (path, query or fragment) is accepted: every parser reads the host before it.
     */
    public static function isAcceptable(string $url): bool
    {
        if ($url === '' || strlen($url) > self::MAX_LENGTH || str_contains($url, '\\') || preg_match('/[\s\x00-\x1F\x7F]/', $url) !== 0
            || preg_match('/[\p{C}\p{Z}]/u', $url) !== 0) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = is_string($parts['scheme'] ?? null) ? strtolower($parts['scheme']) : '';
        $host   = $parts['host'] ?? '';

        return $scheme === 'https' && $host !== '' && preg_match('/^[\x21-\x7E]+$/D', $host) === 1 && !str_contains($host, '%')
            && !isset($parts['user']) && !isset($parts['pass']);
    }

    /**
     * The target is built inside the `try` (audit ZKQ-L-1): the users hook's `apiId()` may refuse a reader (`TaskApiRefusal`),
     * which must give `null`, not an error page. The default resolver never reads the target, so the reader's id is not
     * looked up for it.
     *
     * @param array<string, string> $parameters
     */
    private function resolve(object $reader, string $kind, TaskBoard $board, ?string $taskId, ?string $contextKey, ?string $route, array $parameters): ?string
    {
        try {
            $url = $this->resolver instanceof NullTaskBoardWebUrlResolver
                ? $this->own($route, $parameters)
                : $this->resolver->urlFor(new TaskBoardWebUrlTarget($kind, $this->users->apiId($reader), $board->getId(), $board->getTenantKey(), $taskId, $contextKey));
        } catch (Throwable $exception) {
            // Class names only: the message could hold ids.
            $this->logger?->error('TaskBoard web URL resolver {resolver} failed ({exception}).', ['bundle' => 'nowo_task_board', 'resolver' => $this->resolver::class, 'exception' => $exception::class]);

            return null;
        }

        return $url !== null && self::isAcceptable($url) ? $url : null;
    }

    /**
     * The bundle's own page; null without a router or when the route needs more than the id (a tenant path).
     *
     * @param array<string, string> $parameters
     */
    private function own(?string $route, array $parameters): ?string
    {
        if (!$this->urls instanceof UrlGeneratorInterface || $route === null || $route === '') {
            return null;
        }
        try {
            return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (Throwable) {
            return null;
        }
    }
}
