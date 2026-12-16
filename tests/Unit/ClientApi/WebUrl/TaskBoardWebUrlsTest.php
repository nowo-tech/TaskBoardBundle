<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\ClientApi\WebUrl;

use Nowo\TaskBoardBundle\Api\Hook\TaskApiUsersInterface;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskBoardWebUrlResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskBoardWebUrlTarget;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\NullTaskBoardWebUrlResolver;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\TaskBoardWebUrls;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Security\NullTaskBoardTeamMembershipResolver;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function is_string;
use function str_repeat;

/** Since 3.20.0: the URL checks of the client API's `webUrl` (ChatKit 2.18.1 ZKA-L1 hardening, https only). */
final class TaskBoardWebUrlsTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function urls(): iterable
    {
        yield 'https' => ['https://app.example/t/1', true];
        yield 'upper-case scheme' => ['HTTPS://app.example/t/1', true];
        yield 'punycode host' => ['https://xn--80ak6aa92e.com/x', true];
        yield 'at after the host' => ['https://app.example/u/@me?x=a@b#c@d', true];
        yield 'http' => ['http://app.example/t/1', false];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'relative' => ['/t/1', false];
        yield 'empty' => ['', false];
        yield 'no host' => ['https:///t', false];
        yield 'backslash' => ['https://evil.example\\good.example/', false];
        yield 'space' => ['https://app.example/a b', false];
        yield 'tab' => ["https://app.example/a\tb", false];
        yield 'nul' => ["https://app.example/a\0b", false];
        yield 'del' => ["https://app.example/a\x7Fb", false];
        yield 'rtl override' => ["https://app.example/\u{202E}gnp.exe", false];
        yield 'line separator' => ["https://app.example/\u{2028}", false];
        yield 'next line' => ["https://app.example/\u{0085}", false];
        yield 'no-break space' => ["https://app.example/\u{00A0}", false];
        yield 'invalid utf-8' => ["https://app.example/\xC3\x28", false];
        yield 'homoglyph host' => ["https://\u{0430}\u{0440}\u{0440}\u{04CF}\u{0435}.com/", false];
        yield 'percent host' => ['https://app%2Eexample/', false];
        yield 'user info' => ['https://good.example@evil.example/', false];
        yield 'user and password' => ['https://u:p@app.example/', false];
        yield 'too long' => ['https://app.example/' . str_repeat('a', TaskBoardWebUrls::MAX_LENGTH), false];
        yield 'unparsable' => ['https://:80', false];
    }

    #[DataProvider('urls')]
    public function testIsAcceptable(string $url, bool $expected): void
    {
        self::assertSame($expected, TaskBoardWebUrls::isAcceptable($url));
    }

    public function testACommentIsItsTasksUrlWithItsAnchor(): void
    {
        self::assertSame('https://app.example/t/1#nowo-task-comment-c9', TaskBoardWebUrls::comment('https://app.example/t/1', 'c9'));
        self::assertSame('https://app.example/t/1#nowo-task-comment-c9', TaskBoardWebUrls::comment('https://app.example/t/1#history', 'c9'));
        self::assertNull(TaskBoardWebUrls::comment(null, 'c9'));
        self::assertNull(TaskBoardWebUrls::comment('https://app.example/t/1', "c\u{202E}9"));
    }

    public function testTheDefaultResolverHasNoUrl(): void
    {
        self::assertNull((new NullTaskBoardWebUrlResolver())->urlFor(new TaskBoardWebUrlTarget(TaskBoardWebUrlTarget::BOARD, 'u1', 'b1')));
    }

    /** The bundle's own page: null without a router, without a route name, or when the route cannot be built. */
    public function testTheBundlesOwnPageNeedsARouterAndARouteItCanBuild(): void
    {
        $failing = $this->createStub(UrlGeneratorInterface::class);
        $failing->method('generate')->willThrowException(new RuntimeException('tenantSlug missing'));
        $working = $this->createStub(UrlGeneratorInterface::class);
        $working->method('generate')->willReturn('https://app.example/b/1');

        self::assertNull($this->own(null, 'board'));
        self::assertNull($this->own($working, null));
        self::assertNull($this->own($working, ''));
        self::assertNull($this->own($failing, 'board'));
        self::assertSame('https://app.example/b/1', $this->own($working, 'board'));
    }

    /** ZKQ-L-1: a users hook that refuses the reader gives null (and a log line), not an error. */
    public function testAUsersHookThatRefusesTheReaderGivesNull(): void
    {
        $users = $this->createStub(TaskApiUsersInterface::class);
        $users->method('apiId')->willThrowException(new TaskApiRefusal(403, 'FORBIDDEN', 'unknown reader'));
        $resolver = $this->createMock(TaskBoardWebUrlResolverInterface::class);
        $resolver->expects(self::never())->method('urlFor');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('error')->with(self::anything(), self::callback(static fn (array $context): bool => ($context['exception'] ?? null) === TaskApiRefusal::class));
        $webUrls = $this->webUrls($resolver, $users, null, $logger);
        $board   = $this->board();

        self::assertNull($webUrls->board(new TestUser('1', 'a@example.com'), $board));
        self::assertNull($webUrls->task(new TestUser('1', 'a@example.com'), $this->task($board)));
    }

    /** A host resolver gets the reader's public id and the target. */
    public function testAHostResolverReceivesTheTarget(): void
    {
        $users = $this->createStub(TaskApiUsersInterface::class);
        $users->method('apiId')->willReturn('u-1');
        $seen     = [];
        $resolver = $this->createStub(TaskBoardWebUrlResolverInterface::class);
        $resolver->method('urlFor')->willReturnCallback(static function (TaskBoardWebUrlTarget $target) use (&$seen): string {
            $seen[] = $target;

            return 'https://app.example/x';
        });
        $webUrls = $this->webUrls($resolver, $users);
        $board   = $this->board();
        $task    = $this->task($board);

        self::assertSame('https://app.example/x', $webUrls->board(new TestUser('1', 'a@example.com'), $board));
        self::assertSame('https://app.example/x', $webUrls->task(new TestUser('1', 'a@example.com'), $task));
        self::assertSame([TaskBoardWebUrlTarget::BOARD, TaskBoardWebUrlTarget::TASK], [$seen[0]->type, $seen[1]->type]);
        self::assertSame(['u-1', 'u-1'], [$seen[0]->viewerPublicId, $seen[1]->viewerPublicId]);
        self::assertSame($task->getId(), $seen[1]->taskId);
    }

    /** ZKQ-L-1: the default resolver never reads the target, so the reader's id is not looked up (and may even be refused). */
    public function testTheDefaultResolverDoesNotLookUpTheReader(): void
    {
        $users = $this->createMock(TaskApiUsersInterface::class);
        $users->expects(self::never())->method('apiId');
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://app.example/b/1');
        $webUrls = $this->webUrls(new NullTaskBoardWebUrlResolver(), $users, $urls);
        $board   = $this->board();

        self::assertSame('https://app.example/b/1', $webUrls->board(new TestUser('1', 'a@example.com'), $board));
        self::assertSame('https://app.example/b/1', $webUrls->task(new TestUser('1', 'a@example.com'), $this->task($board)));
    }

    private function webUrls(TaskBoardWebUrlResolverInterface $resolver, TaskApiUsersInterface $users, ?UrlGeneratorInterface $urls = null, ?LoggerInterface $logger = null): TaskBoardWebUrls
    {
        return new TaskBoardWebUrls(
            $resolver,
            new TaskBoardResourceAccessChecker($this->createStub(TeamMemberRepositoryInterface::class), new NullTaskBoardTeamMembershipResolver(), scopingEnabled: false),
            $users,
            $urls,
            'board',
            'task',
            $logger,
        );
    }

    private function board(): TaskBoard
    {
        return new TaskBoard('Roadmap', 'roadmap', new TestUser('9', 'owner@example.com'));
    }

    private function task(TaskBoard $board): Task
    {
        return new Task($board, 'Task', new TestUser('9', 'owner@example.com'));
    }

    private function own(?UrlGeneratorInterface $urls, ?string $route): ?string
    {
        $webUrls = new TaskBoardWebUrls(
            new NullTaskBoardWebUrlResolver(),
            new TaskBoardResourceAccessChecker($this->createStub(TeamMemberRepositoryInterface::class), new NullTaskBoardTeamMembershipResolver()),
            $this->createStub(TaskApiUsersInterface::class),
            $urls,
        );
        $result = (new ReflectionMethod($webUrls, 'own'))->invoke($webUrls, $route, ['boardId' => '1']);
        self::assertTrue($result === null || is_string($result));

        return $result;
    }
}
