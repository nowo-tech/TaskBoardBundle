<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Search;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Search\Header\SearchHits;
use Nowo\TaskBoardBundle\Search\Header\TaskHeaderSearch;
use Nowo\TaskBoardBundle\Search\Header\TaskSearchExtras;
use Nowo\TaskBoardBundle\Search\Header\TaskTextMatch;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\MemberTenantResolver;
use Nowo\TaskBoardBundle\Tests\Functional\Trash\TrashesRows;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

use function array_keys;
use function str_repeat;

/**
 * Since 3.25.0 (Beacon spec 240, T019): with `search_kit.comments` the header search also finds a task through one of its
 * comments that is not deleted — on the same boards, tenants and tasks as the task itself, never through a deleted
 * comment or for an archived or trashed task — and shows a plain-text excerpt of the newest matching comment, linked to
 * it. Off by default. Runs on SQLite and, in CI, on MySQL, MariaDB and PostgreSQL.
 */
final class HeaderSearchCommentsTest extends HeaderSearchTestCase
{
    use TrashesRows;

    public function testOffByDefault(): void
    {
        $task = $this->described($this->board(), 'Invoice run', null);
        $this->comment($task, 'The ledger is wrong', $this->owner);

        self::assertSame([], $this->search(false)->search($this->viewer($this->owner), 'ledger', 10)->hits);
    }

    public function testFindsATaskThroughACommentWithItsPlainExcerpt(): void
    {
        $board = $this->board();
        $task  = $this->described($board, 'Invoice run', 'Monthly');
        $this->comment($task, 'First note about something', $this->owner);
        $older = new TaskComment($task, $this->owner, 'An older ledger note', [], new DateTimeImmutable('-1 day'));
        $this->em->persist($older);
        $this->em->flush();
        $newest = $this->comment($task, '<p>The <b>ledger</b> is **wrong**</p><script>alert(1)</script>', $this->owner);
        $this->described($board, 'Ledger cleanup', 'From the title');

        $found = $this->search(true)->search($this->viewer($this->owner), 'ledger', 10);

        self::assertSame(['Invoice run', 'Ledger cleanup'], self::titles($found->hits));
        foreach ($found->hits as $hit) {
            if ($hit->title === 'Invoice run') {
                self::assertSame($newest->getId(), $hit->commentId);
                self::assertSame('The ledger is wrong', $hit->excerpt, 'plain text: tags, scripts and Markdown marks removed');
                self::assertStringEndsWith('#nowo-task-comment-' . $newest->getId(), $hit->url);
            } else {
                self::assertNull($hit->commentId, 'found through its own title: no comment excerpt');
                self::assertSame('From the title', $hit->excerpt);
            }
        }
        self::assertSame([], $this->search(true)->search($this->viewer($this->owner), 'wr', 10)->hits, 'short words never scan comments');
        $mixed = $this->search(true)->search($this->viewer($this->owner), 'invoice wrong', 10)->hits;
        self::assertSame(['Invoice run'], self::titles($mixed), 'every word, in the title or a comment');
        self::assertSame([$newest->getId(), 'The ledger is wrong'], [$mixed[0]->commentId, $mixed[0]->excerpt], 'the excerpt shows the word the title misses');
        $older = $this->search(true)->search($this->viewer($this->owner), 'older', 10)->hits;
        self::assertSame([$older[0]->commentId ?? null, 'An older ledger note'], [$older[0]->commentId ?? null, $older[0]->excerpt ?? null]);
        self::assertNotSame($newest->getId(), $older[0]->commentId ?? null, 'the newest comment that holds the missing word');
    }

    public function testNeverThroughADeletedCommentOrAnArchivedOrTrashedTask(): void
    {
        $board   = $this->board();
        $deleted = $this->described($board, 'Deleted note', null);
        $this->comment($deleted, 'ledger', $this->owner)->markDeleted();
        $archived = $this->described($board, 'Archived', null);
        $this->comment($archived, 'ledger', $this->owner);
        $archived->archive();
        $trashed = $this->described($board, 'Trashed', null);
        $this->comment($trashed, 'ledger', $this->owner);
        $this->em->flush();
        $this->trashTask($trashed);

        self::assertSame([], $this->search(true)->search($this->viewer($this->owner), 'ledger', 10)->hits);
    }

    public function testFollowsTheTaskVisibility(): void
    {
        $alice  = $this->user('alice@example.com');
        $bob    = $this->user('bob@example.com');
        $shared = $this->described($this->teamBoard('Team board', $bob, [$alice]), 'Shared', null);
        $this->comment($shared, 'budget overrun', $bob);
        $private = $this->described($this->board('Bob private', creator: $bob), 'Private', null);
        $this->comment($private, 'budget overrun', $bob);
        $hidden = $this->described($this->board('Alice board', creator: $alice), 'Hidden', null);
        $this->comment($hidden, 'budget overrun', $alice);
        $this->listen(TaskBoardEvents::TASK_ACCESS_CHECK, static function (TaskAccessCheckEvent $event) use ($hidden): void {
            if ($event->getTaskId() === $hidden->getId()) {
                $event->deny();
            }
        });

        self::assertSame(['Shared'], self::titles($this->search(true)->search($this->viewer($alice), 'overrun', 10)->hits), 'private board of another person and a denied task stay out');
        self::assertSame(['Private', 'Shared'], self::titles($this->search(true)->search($this->viewer($bob), 'overrun', 10)->hits));
        // Oracle-free: a word only in a comment the viewer cannot reach finds what an unknown word finds.
        self::assertEquals($this->search(true)->search($this->viewer($alice), 'nothing-like-this', 10), $this->search(true)->search($this->viewer($this->user('carol@example.com')), 'overrun', 10));
    }

    public function testStaysInTheTenantsOfTheViewer(): void
    {
        $this->boot(self::TENANCY);
        MemberTenantResolver::$members = ['acme' => ['owner@example.com']];
        $acme                          = $this->described($this->board('Acme board', tenantKey: 'acme'), 'Acme task', null);
        $this->comment($acme, 'quarterly forecast', $this->owner);
        $globex = $this->described($this->board('Globex board', tenantKey: 'globex'), 'Globex task', null);
        $this->comment($globex, 'quarterly forecast', $this->owner);
        $stack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        $stack->push(new Request(attributes: ['tenantSlug' => 'acme']));

        self::assertSame(['Acme task'], self::titles($this->search(true)->search($this->viewer($this->owner, 'tenant:acme'), 'forecast', 10)->hits));
        self::assertSame([], $this->search(true)->search($this->viewer($this->owner, 'tenant:globex'), 'forecast', 10)->hits, 'a tenant the viewer is not a member of');
        $stack->pop();
    }

    public function testOneQueryForTheExcerptsOfAPageAndABoundOnLongComments(): void
    {
        $board = $this->board();
        $tasks = [];
        for ($index = 0; $index < 3; ++$index) {
            $tasks[] = $task = $this->described($board, 'Task ' . $index, null);
            $this->comment($task, str_repeat('padding ', 40) . 'milestone ' . str_repeat('tail ', 40), $this->owner);
        }

        $queries = $this->queries(fn (): SearchHits => $this->search(true)->search($this->viewer($this->owner), 'milestone', 10));
        $found   = $this->search(true)->search($this->viewer($this->owner), 'milestone', 10);

        self::assertCount(3, $found->hits);
        foreach ($found->hits as $hit) {
            self::assertNotNull($hit->excerpt);
            self::assertStringContainsString('milestone', $hit->excerpt);
            self::assertStringStartsWith('…', $hit->excerpt);
            self::assertStringEndsWith('…', $hit->excerpt);
        }
        $extras = new TaskSearchExtras($this->em, null, true, 3);
        self::assertSame([], $extras->commentMatches($tasks, ['mi']), 'no word long enough');
        self::assertSame([], $extras->commentMatches([], ['milestone']));
        self::assertSame([], (new TaskSearchExtras($this->em))->commentMatches($tasks, ['milestone']), 'off');
        self::assertLessThanOrEqual(6, $queries, 'boards, tasks, assignees and one query for the comments of the page');
    }

    /** Audit ZPS-L2: a busy task that fills the first read leaves a second, bounded read for the quiet one. */
    public function testABusyTaskDoesNotStarveTheExcerptOfAQuietOne(): void
    {
        $board = $this->board();
        $quiet = $this->described($board, 'Quiet', null);
        $this->em->persist($old = new TaskComment($quiet, $this->owner, 'milestone reached', [], new DateTimeImmutable('-1 day')));
        $busy = $this->described($board, 'Busy', null);
        for ($index = 0; $index < 25; ++$index) {
            $this->em->persist(new TaskComment($busy, $this->owner, 'milestone chatter ' . $index));
        }
        $this->em->flush();

        $extras  = new TaskSearchExtras($this->em, null, true, 3);
        $queries = $this->queries(static fn (): array => $extras->commentMatches([$busy, $quiet], ['milestone']));
        $matches = $extras->commentMatches([$busy, $quiet], ['milestone']);
        self::assertSame([$old->getId(), 'milestone reached'], [$matches[$quiet->getId()]->id, $matches[$quiet->getId()]->excerpt]);
        self::assertStringStartsWith('milestone chatter', $matches[$busy->getId()]->excerpt);
        self::assertSame(2, $queries, 'one full read, then one read of the task still without a comment');
    }

    public function testEachTaskTakesTheNewestCommentHoldingAWordItsOwnTextMisses(): void
    {
        $board = $this->board();
        $first = $this->described($board, 'Task 0', null);
        // Each task's own missing words: "Planned milestone" misses only "rollout", so its newest comment (that holds
        // only "milestone", a word of the other task's query) is skipped for the older one.
        $planned = $this->described($board, 'Planned milestone', null);
        $this->comment($planned, 'rollout notes', $this->owner);
        $this->comment($first, 'rollout notes', $this->owner);
        $this->comment($planned, 'milestone only', $this->owner);
        $matches = (new TaskSearchExtras($this->em, null, true, 3))->commentMatches([$first, $planned], ['milestone', 'rollout']);
        self::assertEqualsCanonicalizing([$first->getId(), $planned->getId()], array_keys($matches));
        self::assertSame('rollout notes', $matches[$planned->getId()]->excerpt);
        self::assertSame('rollout notes', $matches[$first->getId()]->excerpt, 'the newest comment holding a missing word');
    }

    private function search(bool $comments): TaskHeaderSearch
    {
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);
        $users = self::getContainer()->get(TaskBoardUsers::class);
        self::assertInstanceOf(TaskBoardUsers::class, $users);

        return new TaskHeaderSearch($this->scope(), $this->em, $checker, $this->mapper(), 100, new TaskTextMatch(comments: $comments), new TaskSearchExtras($this->em, $users, $comments));
    }

    private function comment(Task $task, string $body, AppUser $author): TaskComment
    {
        $comment = new TaskComment($task, $author, $body);
        $this->em->persist($comment);
        $this->em->flush();

        return $comment;
    }
}
