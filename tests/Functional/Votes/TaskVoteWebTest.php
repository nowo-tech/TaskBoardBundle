<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Votes;

use DateTimeImmutable;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Events;
use Exception;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Controller\TaskVoteController;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Dto\TaskCriteria;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskVote;
use Nowo\TaskBoardBundle\Enum\TaskSort;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Event\TaskUnvotedEvent;
use Nowo\TaskBoardBundle\Event\TaskVotedEvent;
use Nowo\TaskBoardBundle\Exception\TaskVoteRefusedException;
use Nowo\TaskBoardBundle\Service\TaskBoardQueryInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardSettingsEditorInterface;
use Nowo\TaskBoardBundle\Service\TaskVoteManager;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\View\TaskView;
use RuntimeException;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

use function array_map;
use function array_values;
use function json_decode;
use function str_contains;
use function trim;

/**
 * Since 3.21.0 (spec 301 of the host, T010): votes on the cards of a board that has them on — one per person and task
 * (toggle), the count on cards, list rows and the API, the sort by votes, the access rules, the events, the concurrent
 * double vote and the personal-data hooks.
 */
final class TaskVoteWebTest extends FunctionalTestCase
{
    private TaskBoard $board;

    private Task $first;

    private Task $second;

    private AppUser $ana;

    private AppUser $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana      = $this->user('ana@example.com');
        $this->stranger = $this->user('stranger@example.com');
        $this->board    = $this->board('Feedback');
        $this->board->setVotesEnabled(true);
        $this->em->flush();
        $this->first  = $this->task($this->board, 'Dark mode', position: 0);
        $this->second = $this->task($this->board, 'Export to CSV', position: 1);
        // The host's roles: Ana may see (and only read) the board; the stranger sees nothing of it.
        $anaId = $this->ana->getId();
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event) use ($anaId): void {
            $subject = $event->getSubject();
            if ($subject instanceof AppUser && $subject->getId() === $anaId) {
                $event->grant();
                $event->markReadOnly();
            }
        });
    }

    public function testVotingIsIdempotentAndCountedPerPerson(): void
    {
        $votes = $this->votes();
        $ana   = $this->reload($this->ana);
        $owner = $this->reload($this->owner);

        self::assertTrue($votes->vote($this->reloadTask($this->first), $ana));
        self::assertFalse($votes->vote($this->reloadTask($this->first), $ana), 'a second vote of the same person changes nothing');
        self::assertTrue($votes->vote($this->reloadTask($this->first), $owner));
        self::assertSame(2, $votes->count($this->first->getId()));
        self::assertSame([$this->first->getId() => 2], $votes->counts([$this->first->getId(), $this->second->getId()]));
        self::assertSame([$this->first->getId() => true], $votes->votedBy($ana, [$this->first->getId(), $this->second->getId()]));
        self::assertSame([], $votes->votedBy($ana, []));
        self::assertSame([], $votes->votedBy(new stdClass(), [$this->first->getId()]));

        self::assertTrue($votes->unvote($this->reloadTask($this->first), $ana));
        self::assertFalse($votes->unvote($this->reloadTask($this->first), $ana), 'taking back a vote there is none changes nothing');
        self::assertSame(1, $votes->count($this->first->getId()));
        self::assertSame(0, $votes->count($this->second->getId()));
    }

    public function testTheEventsFollowOnlyARealChange(): void
    {
        $seen = [];
        $this->dispatcher()->addListener(TaskBoardEvents::TASK_VOTED, static function (TaskVotedEvent $event) use (&$seen): void {
            $seen[] = ['voted', $event->getTaskId(), $event->getVoterId(), $event->getVotes()];
        });
        $this->dispatcher()->addListener(TaskBoardEvents::TASK_UNVOTED, static function (TaskUnvotedEvent $event) use (&$seen): void {
            $seen[] = ['unvoted', $event->getTaskId(), $event->getVoterId(), $event->getVotes()];
        });
        $ana = $this->reload($this->ana);

        $this->votes()->vote($this->reloadTask($this->first), $ana);
        $this->votes()->vote($this->reloadTask($this->first), $ana);
        $this->votes()->unvote($this->reloadTask($this->first), $ana);
        $this->votes()->unvote($this->reloadTask($this->first), $ana);

        $id = (string) $this->ana->getId();
        self::assertSame([['voted', $this->first->getId(), $id, 1], ['unvoted', $this->first->getId(), $id, 0]], $seen);
    }

    public function testTheUniqueIndexHoldsOneRowPerPersonAndTask(): void
    {
        $this->votes()->vote($this->reloadTask($this->first), $this->reload($this->ana));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->getConnection()->insert('task_board_task_votes', ['id' => 'second-row', 'created_at' => '2026-12-16 10:00:00', 'task_id' => $this->first->getId(), 'user_id' => $this->ana->getId()]);
    }

    public function testAConcurrentDoubleVoteAnswersAlreadyVotedAndKeepsTheManagerUsable(): void
    {
        $ana  = $this->reload($this->ana);
        $task = $this->reloadTask($this->first);
        // Another request stored the same person's vote between the check and this flush: the unique index answers.
        $this->em->getEventManager()->addEventListener(Events::onFlush, new class {
            public function onFlush(): never
            {
                throw new UniqueConstraintViolationException(new class('duplicate entry') extends Exception implements DriverException {
                    public function getSQLState(): string
                    {
                        return '23000';
                    }
                }, null);
            }
        });

        self::assertFalse($this->votes()->vote($task, $ana), 'the unique index answers: already voted');
        self::assertTrue($this->em->isOpen(), 'the private manager is usable afterwards');
        self::assertSame(0, $this->em->getConnection()->getTransactionNestingLevel(), 'the transaction was rolled back');
    }

    public function testAFailureThatIsNotAUniqueViolationIsRethrown(): void
    {
        $this->em->getEventManager()->addEventListener(Events::onFlush, new class {
            public function onFlush(): never
            {
                throw new RuntimeException('disk full');
            }
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('disk full');
        $this->votes()->vote($this->reloadTask($this->first), $this->reload($this->ana));
    }

    public function testABoardWithVotesOffAndAnArchivedTaskTakeNoVote(): void
    {
        $ana = $this->reload($this->ana);
        $this->votes()->vote($this->reloadTask($this->first), $ana);
        $task = $this->reloadTask($this->first);
        $task->archive();
        $this->em->flush();
        try {
            $this->votes()->unvote($this->reloadTask($this->first), $ana);
            self::fail('an archived task keeps its votes');
        } catch (TaskVoteRefusedException $refused) {
            self::assertSame(TaskVoteRefusedException::ARCHIVED, $refused->reason);
        }
        self::assertSame(1, $this->votes()->count($this->first->getId()), 'the votes stay');

        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $board->setVotesEnabled(false);
        $this->em->flush();
        try {
            $this->votes()->vote($this->reloadTask($this->second), $ana);
            self::fail('a board with votes off takes none');
        } catch (TaskVoteRefusedException $refused) {
            self::assertSame(TaskVoteRefusedException::DISABLED, $refused->reason);
        }
    }

    public function testAUserWithoutAnIdCannotVote(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->votes()->vote($this->reloadTask($this->first), new stdClass());
    }

    public function testTheVoteButtonTogglesAndTheCountShowsOnTheBoardAndTheList(): void
    {
        $this->login($this->ana);
        $this->post($this->first, 'up');
        self::assertResponseRedirects('/tools/task-board/board/' . $this->board->getId(), 303);

        foreach (['/tools/task-board/board/' . $this->board->getId() . '?view=board', '/tools/task-board/board/' . $this->board->getId() . '/list'] as $url) {
            $crawler = $this->client->request('GET', $url);
            $buttons = $crawler->filter('[data-testid="nowo-task-vote"]');
            self::assertCount(2, $buttons, $url);
            $votedButton = $buttons->reduce(static fn ($node): bool => $node->attr('aria-pressed') === 'true');
            self::assertCount(1, $votedButton, $url);
            self::assertSame('down', $votedButton->attr('value'));
            self::assertSame('nowo-task-vote-form', $votedButton->attr('form'));
            self::assertStringContainsString('/task/' . $this->first->getId() . '/vote', (string) $votedButton->attr('formaction'));
            self::assertSame('1', trim($votedButton->filter('.nowo-task-vote__count')->text()));
            self::assertStringContainsString('Dark mode', $votedButton->filter('.nowo-task-sr-only')->text());
            self::assertCount(1, $crawler->filter('#nowo-task-vote-form input[name="_token"]'), 'one shared CSRF form');
        }

        $this->post($this->first, 'down');
        self::assertSame(0, $this->votes()->count($this->first->getId()));
    }

    public function testTheBoardAndTheListSortByVotes(): void
    {
        $votes = $this->votes();
        $votes->vote($this->reloadTask($this->second), $this->reload($this->ana));
        $votes->vote($this->reloadTask($this->second), $this->reload($this->owner));
        $votes->vote($this->reloadTask($this->first), $this->reload($this->owner));
        $this->login($this->ana);

        // The tasks' own order (position) first, most votes first with ?sort=votes.
        foreach (['/tools/task-board/board/' . $this->board->getId() . '?view=board' => '.nowo-task-card__title', '/tools/task-board/board/' . $this->board->getId() . '/list' => '.nowo-task-list__title a'] as $url => $title) {
            $plain = $this->client->request('GET', $url);
            self::assertSame(['Dark mode', 'Export to CSV'], array_map(trim(...), $plain->filter($title)->extract(['_text'])), $url);
            self::assertStringContainsString('sort=votes', (string) $plain->filter('[data-testid="nowo-task-vote-sort-link"]')->attr('href'));

            $sorted = $this->client->request('GET', $url . (str_contains($url, '?') ? '&' : '?') . 'sort=votes');
            self::assertSame(['Export to CSV', 'Dark mode'], array_map(trim(...), $sorted->filter($title)->extract(['_text'])), $url);
            self::assertSame('true', $sorted->filter('[data-testid="nowo-task-vote-sort-link"]')->attr('aria-current'));
        }
    }

    public function testABoardWithVotesOffShowsNoVoteControl(): void
    {
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $board->setVotesEnabled(false);
        $this->em->flush();
        $this->login($this->ana);

        foreach (['?view=board', '/list?sort=votes'] as $suffix) {
            $crawler = $this->client->request('GET', '/tools/task-board/board/' . $this->board->getId() . $suffix);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('[data-testid="nowo-task-vote"], [data-testid="nowo-task-vote-sort"], #nowo-task-vote-form'), $suffix);
        }
        $this->post($this->first, 'up');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheVoteRouteRefusesWhatItMust(): void
    {
        // Not signed in.
        $this->post($this->first, 'up');
        self::assertResponseStatusCodeSame(401);
        $this->login($this->stranger);
        // Someone who cannot see the board is told nothing: 404 for the task and for what it has.
        $this->post($this->first, 'up');
        self::assertResponseStatusCodeSame(404);
        $this->post($this->first, 'up', taskId: 'no-such-task');
        self::assertResponseStatusCodeSame(404);

        $this->login($this->ana);
        $this->post($this->first, 'up', token: 'wrong');
        self::assertResponseStatusCodeSame(403);
        $this->post($this->first, 'sideways');
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->votes()->count($this->first->getId()), 'nothing was written');
    }

    public function testAnArchivedCardAnswersAFlashAndKeepsItsVotes(): void
    {
        $this->votes()->vote($this->reloadTask($this->first), $this->reload($this->ana));
        $task = $this->reloadTask($this->first);
        $task->archive();
        $this->em->flush();
        $this->login($this->ana);

        $this->post($this->first, 'down');
        self::assertResponseRedirects();
        $session = $this->client->getRequest()->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        self::assertSame(['error' => ['task_board.vote.flash.archived']], $session->getFlashBag()->all());
        self::assertSame(1, $this->votes()->count($this->first->getId()));
    }

    public function testTheTargetPathIsLocalAndAJsonClientGetsTheCount(): void
    {
        $this->login($this->ana);
        $this->post($this->first, 'up', query: '?_target_path=/tools/task-board/board/' . $this->board->getId() . '/list');
        self::assertResponseRedirects('/tools/task-board/board/' . $this->board->getId() . '/list', 303);
        $this->post($this->first, 'down', query: '?_target_path=//evil.example/x');
        self::assertResponseRedirects('/tools/task-board/board/' . $this->board->getId(), 303);

        $this->client->request('POST', '/tools/task-board/task/' . $this->first->getId() . '/vote', ['_token' => PredictableCsrfTokenManager::value(TaskVoteController::CSRF_TOKEN_ID), 'vote' => 'up'], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(['votes' => 1, 'voted' => true], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testTheSettingsSwitchAndItsDigest(): void
    {
        $editor = self::getContainer()->get(TaskBoardSettingsEditorInterface::class);
        self::assertInstanceOf(TaskBoardSettingsEditorInterface::class, $editor);
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $before = BoardSettingsDigest::of($board);

        $data = new TaskBoardFormData(name: $board->getName(), slug: $board->getSlug());
        // A caller from before 3.21 leaves the setting as it is.
        self::assertSame([], $editor->update($board, $data, $this->owner));
        self::assertTrue($board->isVotesEnabled());

        $data->votesEnabled = false;
        self::assertSame(['votes'], $editor->update($board, $data, $this->owner));
        self::assertFalse($board->isVotesEnabled());
        self::assertNotSame($before, BoardSettingsDigest::of($board));
        self::assertSame(BoardSettingsDigest::ofValues($board->getName(), null, null, $board->getSlug()), BoardSettingsDigest::of($board), 'a board with votes off keeps the digest of 3.20');

        $this->login($this->owner);
        $crawler = $this->client->request('GET', '/tools/task-board/board/' . $this->board->getId() . '/settings');
        self::assertCount(1, $crawler->filter('select[name$="[votesEnabled]"]'));
    }

    public function testTheHostReadPortSortsByVotes(): void
    {
        $this->votes()->vote($this->reloadTask($this->second), $this->reload($this->ana));
        $query = self::getContainer()->get(TaskBoardQueryInterface::class);
        self::assertInstanceOf(TaskBoardQueryInterface::class, $query);

        $page = $query->findTasks(TaskCriteria::forBoards([$this->board->getId()])->sortedBy(TaskSort::VotesDesc));
        self::assertSame([$this->second->getId(), $this->first->getId()], array_values(array_map(static fn (TaskView $view): string => $view->id, $page->items)));
    }

    /** Audit ZLG-I-1: votes cast before a board switched voting off no longer order it. */
    public function testTheHostReadPortIgnoresVotesOfABoardWithVotesOff(): void
    {
        $this->votes()->vote($this->reloadTask($this->second), $this->reload($this->ana));
        $query = self::getContainer()->get(TaskBoardQueryInterface::class);
        self::assertInstanceOf(TaskBoardQueryInterface::class, $query);
        $criteria = TaskCriteria::forBoards([$this->board->getId()])->sortedBy(TaskSort::VotesDesc);
        $voting   = array_map(static fn (TaskView $view): string => $view->id, $query->findTasks($criteria)->items);
        self::assertSame($this->second->getId(), $voting[0]);

        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $board->setVotesEnabled(false);
        $this->em->flush();
        $off     = array_map(static fn (TaskView $view): string => $view->id, $query->findTasks($criteria)->items);
        $created = array_map(static fn (TaskView $view): string => $view->id, $query->findTasks(TaskCriteria::forBoards([$this->board->getId()])->sortedBy(TaskSort::CreatedDesc))->items);
        self::assertSame($created, $off, 'with votes off the order is the default one');
    }

    public function testTheTaskAndTheUserTakeTheirVotesWithThem(): void
    {
        $this->votes()->vote($this->reloadTask($this->first), $this->reload($this->ana));
        $this->votes()->vote($this->reloadTask($this->second), $this->reload($this->ana));
        if ($this->em->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            // SQLite checks foreign keys only when asked; the other platforms always do.
            $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        }
        $this->em->clear();

        $this->em->remove($this->em->getReference(Task::class, $this->first->getId()));
        $this->em->flush();
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));

        $this->em->remove($this->em->getReference(AppUser::class, $this->ana->getId()));
        $this->em->flush();
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_task_votes'));
    }

    public function testAccountErasureDeletesTheVotes(): void
    {
        $votes = $this->votes();
        $votes->vote($this->reloadTask($this->first), $this->reload($this->ana));
        $votes->vote($this->reloadTask($this->second), $this->reload($this->ana));
        $votes->vote($this->reloadTask($this->first), $this->reload($this->owner));

        self::assertSame(2, $votes->forgetUser($this->reload($this->ana)));
        self::assertSame(0, $votes->forgetUser($this->reload($this->ana)), 'idempotent');
        self::assertSame(0, $votes->forgetUser(new stdClass()));
        self::assertSame([$this->first->getId() => 1], $votes->counts([$this->first->getId(), $this->second->getId()]));
    }

    public function testAVoteNamesItsTaskItsVoterAndWhenItWasCast(): void
    {
        $vote = new TaskVote($this->reloadTask($this->first), $this->reload($this->ana));

        self::assertNotSame('', $vote->getId());
        self::assertSame($this->first->getId(), $vote->getTask()->getId());
        self::assertSame($this->ana->getId(), $vote->getUser()->getId());
        self::assertLessThanOrEqual(new DateTimeImmutable(), $vote->getCreatedAt());
    }

    private function votes(): TaskVoteManager
    {
        $votes = self::getContainer()->get(TaskVoteManager::class);
        self::assertInstanceOf(TaskVoteManager::class, $votes);

        return $votes;
    }

    private function reload(AppUser $user): AppUser
    {
        $found = $this->em->find(AppUser::class, $user->getId());
        self::assertInstanceOf(AppUser::class, $found);

        return $found;
    }

    private function reloadTask(Task $task): Task
    {
        $found = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $found);

        return $found;
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    private function post(Task $task, string $vote, ?string $token = null, string $query = '', ?string $taskId = null): void
    {
        $this->client->request('POST', '/tools/task-board/task/' . ($taskId ?? $task->getId()) . '/vote' . $query, ['_token' => $token ?? PredictableCsrfTokenManager::value(TaskVoteController::CSRF_TOKEN_ID), 'vote' => $vote]);
    }
}
