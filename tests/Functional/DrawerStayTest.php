<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskLinkType;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\KernelInterface;

use function rawurlencode;

/**
 * Since 3.16.0 (TB-DRAWER-STAY, `web_ui.drawer_stay`): every dialog opened from the task panel carries `_drawer=1`; a
 * saved write answers the page behind with `nowo_task` / `nowo_task_section`, so the panel stays on the task (refreshed
 * by task-board.js) or a page that loads can open its drawer again; a 422 stays in the dialog; the panel loaded with
 * `_drawer=1` shows the write's flash. Off by default: the 3.15 answers.
 */
final class DrawerStayTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    /** @var array<string, mixed> */
    private static array $webUi = ['drawer_stay' => true];

    protected static function createKernel(array $options = []): KernelInterface
    {
        self::$taskBoardConfig = ['web_ui' => self::$webUi];

        return parent::createKernel($options);
    }

    protected function tearDown(): void
    {
        self::$webUi = ['drawer_stay' => true];
        parent::tearDown();
    }

    public function testThePanelAndItsDialogOpenersCarryTheDrawerMarker(): void
    {
        $task = $this->crowdedTask();
        $this->login($this->owner);
        $list = $this->listPath($task);

        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/panel?_target_path=' . rawurlencode($list), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseIsSuccessful();
        $crawler = $this->client->getCrawler();
        $panel   = $crawler->filter('[data-nowo-task-panel]');
        self::assertNotNull($panel->attr('data-nowo-task-drawer-stay'));
        self::assertStringContainsString('_drawer=1', (string) $panel->attr('data-nowo-task-panel-url'));
        self::assertStringContainsString('/task/' . $task->getId() . '/panel', (string) $panel->attr('data-nowo-task-panel-url'));
        foreach (['nowo-task-members-open', 'nowo-task-priority-open', 'nowo-task-time-open', 'nowo-task-dependency-open', 'nowo-task-link-add'] as $testId) {
            self::assertStringContainsString('_drawer=1', (string) $crawler->filter('[data-testid="' . $testId . '"]')->attr('href'), $testId);
        }
        foreach (['people', 'priority', 'subtasks', 'time', 'links', 'dependencies'] as $section) {
            self::assertCount(1, $crawler->filter('[data-nowo-task-panel] [data-nowo-task-section="' . $section . '"]'), $section);
        }
        // The full task page is no drawer: no marker on its links.
        $this->client->request('GET', self::BASE . '/task/' . $task->getId());
        self::assertStringNotContainsString('_drawer=1', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function dialogForms(): iterable
    {
        yield 'members' => ['/member', 'form[id^="nowo-task-members-add-"]'];
        yield 'priority' => ['/priority', 'form[id^="nowo-task-board-priority-form-"]'];
        yield 'import subtasks' => ['/import', 'form[id^="nowo-task-subtask-import-form-"]'];
        yield 'log time' => ['/time', 'form[id^="nowo-task-time-form-"]'];
        yield 'add dependency' => ['/dependency', 'form[id^="nowo-task-dependency-form-"]'];
        yield 'add link' => ['/link', 'form#nowo-task-link-form'];
    }

    #[DataProvider('dialogForms')]
    public function testADialogOpenedFromThePanelPostsWithTheMarker(string $path, string $form): void
    {
        $task = $this->crowdedTask();
        $this->login($this->owner);

        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . $path . '?_drawer=1&_target_path=' . rawurlencode($this->listPath($task)), server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $action = (string) $this->client->getCrawler()->filter($form)->attr('action');
        self::assertStringContainsString('_drawer=1', $action);
        self::assertStringContainsString('_target_path=', $action);
    }

    public function testEveryDialogWriteFromThePanelNamesTheTaskAndItsSection(): void
    {
        $task  = $this->crowdedTask();
        $other = $this->task($task->getBoard(), 'Blocker', position: 2);
        $id    = $task->getId();
        $this->login($this->owner);
        $query = '?_drawer=1&_target_path=' . rawurlencode($this->listPath($task));

        $this->dialogPost('/task/' . $id . '/time' . $query, ['task_time_entry' => ['minutes' => '15', 'loggedAt' => '2026-11-04', 'note' => '', '_token' => PredictableCsrfTokenManager::value('task_time_entry')]]);
        $this->assertStays($task, 'time');

        $this->dialogPost('/task/' . $id . '/priority' . $query, ['priority' => 'high', '_token' => PredictableCsrfTokenManager::value('task_board_task_priority')]);
        $this->assertStays($task, 'priority');

        $this->dialogPost('/task/' . $id . '/member' . $query, ['task_member_form' => ['user' => (string) $this->owner->getId(), 'memberRole' => 'assignee', '_token' => PredictableCsrfTokenManager::value('task_member_form')]]);
        $this->assertStays($task, 'people');

        $this->dialogPost('/task/' . $id . '/link' . $query, ['task_link_form' => ['linkType' => 'url', 'url' => 'https://example.test/new', '_token' => PredictableCsrfTokenManager::value('task_link_form')]]);
        $this->assertStays($task, 'links');

        $this->dialogPost('/task/' . $id . '/dependency' . $query, ['task_dependency' => ['type' => 'blocks', 'taskId' => $other->getId(), '_token' => PredictableCsrfTokenManager::value('task_dependency')]]);
        $this->assertStays($task, 'dependencies');

        $task = $this->reload($task);
        $link = $task->getLinks()->first();
        self::assertInstanceOf(TaskLink::class, $link);
        $this->dialogPost('/task/' . $id . '/link/' . $link->getId() . $query, ['task_link_form' => ['linkType' => 'url', 'url' => 'https://example.test/edited', '_token' => PredictableCsrfTokenManager::value('task_link_form')]]);
        $this->assertStays($task, 'links');

        $member = $task->getMembers()->first();
        self::assertInstanceOf(TaskMember::class, $member);
        $this->dialogPost('/task/' . $id . '/member/' . $member->getId() . '/remove' . $query, ['_token' => PredictableCsrfTokenManager::value('task_board_task_member_remove_' . $member->getId())]);
        $this->assertStays($task, 'people');

        $entry = $this->em->getRepository(TaskTimeEntry::class)->findOneBy(['description' => 'Mine']);
        self::assertInstanceOf(TaskTimeEntry::class, $entry);
        $this->dialogPost('/task/' . $id . '/time/' . $entry->getId() . '/void' . $query, ['task_time_void' => ['reason' => 'Wrong task', '_token' => PredictableCsrfTokenManager::value('task_time_void')]]);
        $this->assertStays($task, 'time');
        $this->dialogPost('/task/' . $id . '/time/' . $entry->getId() . '/unvoid' . $query, ['task_time_void' => ['reason' => 'Right task', '_token' => PredictableCsrfTokenManager::value('task_time_void')]]);
        $this->assertStays($task, 'time');

        // The link removal of the edit dialog posts natively: the page loads with the task to open again.
        $this->client->request('POST', self::BASE . '/task/' . $id . '/link/' . $link->getId() . '/remove' . $query, ['_token' => PredictableCsrfTokenManager::value('task_board_task_link_remove')]);
        self::assertResponseRedirects($this->listPath($task) . '?nowo_task=' . $id . '&nowo_task_section=links');
    }

    public function testARefusedDependencyStaysInTheDialog(): void
    {
        $task = $this->crowdedTask();
        $this->login($this->owner);

        $this->dialogPost('/task/' . $task->getId() . '/dependency?_drawer=1&_target_path=' . rawurlencode($this->listPath($task)), ['task_dependency' => ['type' => 'blocks', 'taskId' => $task->getId(), '_token' => PredictableCsrfTokenManager::value('task_dependency')]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('_drawer=1', (string) $this->client->getCrawler()->filter('form[id^="nowo-task-dependency-form-"]')->attr('action'));
    }

    public function testThePanelLoadedFromTheDrawerShowsTheWriteFlash(): void
    {
        $task = $this->crowdedTask();
        $this->login($this->owner);
        $list = $this->listPath($task);

        $this->dialogPost('/task/' . $task->getId() . '/priority?_drawer=1&_target_path=' . rawurlencode($list), ['priority' => 'high', '_token' => PredictableCsrfTokenManager::value('task_board_task_priority')]);
        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/panel?_drawer=1&_target_path=' . rawurlencode($list), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $flash = $this->client->getCrawler()->filter('[data-testid="nowo-task-panel-flash"]');
        self::assertCount(1, $flash);
        self::assertSame('status', $flash->attr('role'));
        // Consumed: the next load shows it no more; a panel without the marker never shows flashes.
        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/panel?_drawer=1&_target_path=' . rawurlencode($list), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="nowo-task-panel-flash"]'));
        $this->dialogPost('/task/' . $task->getId() . '/priority?_target_path=' . rawurlencode($list), ['priority' => 'low', '_token' => PredictableCsrfTokenManager::value('task_board_task_priority')]);
        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/panel?_target_path=' . rawurlencode($list), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="nowo-task-panel-flash"]'));
    }

    public function testWithoutATargetTheTaskPageStaysTheAnswer(): void
    {
        $task = $this->crowdedTask();
        $this->login($this->owner);

        $this->dialogPost('/task/' . $task->getId() . '/priority?_drawer=1', ['priority' => 'high', '_token' => PredictableCsrfTokenManager::value('task_board_task_priority')]);
        self::assertSame(self::BASE . '/task/' . $task->getId(), $this->client->getResponse()->headers->get('X-Nowo-Redirect'));
    }

    /** ZHU-I2: an unsafe `_target_path` with the marker falls back to the task page, never to the target. */
    #[DataProvider('unsafeTargets')]
    public function testAnUnsafeTargetFallsBackToTheTaskPage(string $target): void
    {
        $task = $this->crowdedTask();
        $this->login($this->owner);

        $this->dialogPost('/task/' . $task->getId() . '/priority?_drawer=1&_target_path=' . rawurlencode($target), ['priority' => 'high', '_token' => PredictableCsrfTokenManager::value('task_board_task_priority')]);
        self::assertSame(self::BASE . '/task/' . $task->getId(), $this->client->getResponse()->headers->get('X-Nowo-Redirect'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeTargets(): iterable
    {
        yield 'protocol-relative' => ['//evil.test/x'];
        yield 'backslash' => ['/\\evil.test/x'];
        yield 'absolute' => ['https://evil.test/x'];
        yield 'parent segment' => ['/../evil'];
    }

    public function testOffByDefaultTheMarkerChangesNothing(): void
    {
        self::$webUi = [];
        self::ensureKernelShutdown();
        $this->setUp();
        $task = $this->crowdedTask();
        $this->login($this->owner);
        $list = $this->listPath($task);

        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/panel?_target_path=' . rawurlencode($list), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertNull($this->client->getCrawler()->filter('[data-nowo-task-panel]')->attr('data-nowo-task-drawer-stay'));
        self::assertStringNotContainsString('_drawer=1', (string) $this->client->getResponse()->getContent());

        $this->dialogPost('/task/' . $task->getId() . '/priority?_drawer=1&_target_path=' . rawurlencode($list), ['priority' => 'high', '_token' => PredictableCsrfTokenManager::value('task_board_task_priority')]);
        self::assertSame($list, $this->client->getResponse()->headers->get('X-Nowo-Redirect'));
        $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/priority?_drawer=1&_target_path=' . rawurlencode($list), server: self::DIALOG);
        self::assertStringNotContainsString('_drawer=1', (string) $this->client->getCrawler()->filter('form[id^="nowo-task-board-priority-form-"]')->attr('action'));
    }

    private function assertStays(Task $task, string $section): void
    {
        self::assertResponseStatusCodeSame(204);
        self::assertSame($this->listPath($task) . '?nowo_task=' . $task->getId() . '&nowo_task_section=' . $section, $this->client->getResponse()->headers->get('X-Nowo-Redirect'));
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function dialogPost(string $path, array $parameters): void
    {
        $this->client->request('POST', self::BASE . $path, $parameters, server: self::DIALOG);
    }

    private function listPath(Task $task): string
    {
        return self::BASE . '/board/' . $task->getBoard()->getId() . '/list';
    }

    private function reload(Task $task): Task
    {
        $fresh = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(Task::class, $fresh);

        return $fresh;
    }

    private function crowdedTask(): Task
    {
        $board = $this->board();
        $task  = $this->task($board, 'Crowded');
        $this->task($board, 'Other', position: 1);
        $task->addLink(new TaskLink($task, TaskLinkType::Url, 'https://example.test/0', 'Link 0'));
        $task->addMember(new TaskMember($task, $this->user('member@example.com'), TaskMemberRole::Watcher));
        $this->em->persist(new TaskTimeEntry($task, $this->owner, 30, new DateTimeImmutable('2026-11-02'), 'Mine'));
        $this->em->flush();

        return $task;
    }
}
