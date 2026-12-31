<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Event\TaskAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_column;
use function in_array;
use function json_decode;
use function preg_replace;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS, Beacon 2026-12-29): the remote pickers (`board.views.pickers` auto → remote). The
 * Add task dialog's parent and the Add dependency dialog's task are searched on the task_choices route
 * (/api/taskboard/v1/board/{boardId}/task-choices) instead of a list of every task of the board; the posted pick is
 * checked again (same board, active, the right access), and without JavaScript the typed text is resolved.
 */
final class TaskRemotePickersTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    private TaskBoard $board;

    protected function setUp(): void
    {
        self::$taskBoardConfig = self::$taskBoardConfig !== [] ? self::$taskBoardConfig : ['task_numbers' => ['enabled' => true]];
        parent::setUp();
        $this->board = $this->board();
    }

    public function testTheDialogsHaveTheComboboxAndNoListOfTasks(): void
    {
        $task = $this->task($this->board, 'Main');
        $this->task($this->board, 'Other');
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('select[name="task_form[parentId]"]'));
        $picker = $crawler->filter('[data-testid="nowo-task-remote-picker-parentId"] [data-nowo-ui-combobox]');
        self::assertCount(1, $picker);
        self::assertSame('/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=parent', $picker->attr('data-nowo-ui-combobox-url'));
        self::assertSame('task_form_parentId', $picker->attr('data-nowo-ui-combobox-value-input'));
        self::assertCount(1, $crawler->filter('input[type="hidden"][name="task_form[parentId]"]'));
        self::assertCount(1, $crawler->filter('input[name="task_form[parentQuery]"]'));

        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/dependency', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('select[name="task_dependency[taskId]"]'));
        $picker = $crawler->filter('[data-testid="nowo-task-remote-picker-taskId"] [data-nowo-ui-combobox]');
        self::assertSame('/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=dependency&task=' . $task->getId(), $picker->attr('data-nowo-ui-combobox-url'));
        self::assertCount(1, $crawler->filter('input[name="task_dependency[search]"][autofocus]'));

        // The pages load the combobox runtime.
        $page = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/list');
        self::assertCount(1, $page->filter('script[src*="nowo-ui-combobox.js"]'));
    }

    public function testTheChoicesAreSearchedByTitleOrNumberAndNeverCached(): void
    {
        $main  = $this->task($this->board, 'Main');
        $alpha = $this->task($this->board, 'Alpha 100% done', position: 1);
        $this->task($this->board, 'Beta', position: 2);
        $other = $this->board('Other');
        $this->task($other, 'Alpha elsewhere');
        $this->login($this->owner);

        self::assertSame(['Alpha 100% done'], $this->labels($this->choices('parent', '100%')));
        self::assertSame(['Alpha 100% done'], $this->labels($this->choices('parent', 'alpha')));
        $response = $this->client->getResponse();
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        // By number (#n), with the column as the description.
        $options = $this->choices('parent', '#' . $alpha->getNumber());
        self::assertSame([$alpha->getId()], array_column($options, 'value'));
        self::assertSame('To do', $options[0]['description']);
        // Everything for an empty term; the dependency's own task is left out.
        self::assertCount(3, $this->choices('parent', ''));
        self::assertSame(['Alpha 100% done', 'Beta'], $this->labels($this->choices('dependency', '', $main)));
    }

    public function testTheChoicesAreDeniedByDefault(): void
    {
        $main   = $this->task($this->board, 'Main');
        $hidden = $this->task($this->board, 'Hidden', position: 1);
        $locked = $this->task($this->board, 'Locked', position: 2);
        $this->listen(static function (TaskAccessCheckEvent $event) use ($hidden, $locked): void {
            if ($event->getTaskId() === $hidden->getId()) {
                $event->deny();
            } elseif ($event->getTaskId() === $locked->getId()) {
                $event->grant();
                $event->markReadOnly();
            }
        });
        $stranger = $this->user('stranger@example.com');
        $this->login($this->owner);

        // Parents: only tasks the user may edit; dependencies: the tasks the user may view.
        self::assertSame(['Main'], $this->labels($this->choices('parent', '')));
        self::assertSame(['Locked'], $this->labels($this->choices('dependency', '', $main)));

        // An unknown purpose, a task of another board, a missing task: not found.
        $this->client->request('GET', '/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=everything');
        self::assertResponseStatusCodeSame(404);
        $foreign = $this->task($this->board('Other'), 'Foreign');
        $this->client->request('GET', '/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=dependency&task=' . $foreign->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=dependency');
        self::assertResponseStatusCodeSame(404);

        // A user who may not see the board gets nothing.
        $this->login($stranger);
        $this->client->request('GET', '/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=parent&q=Main');
        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404]);
    }

    /** Neither the list, a refusal nor the field itself tells that a task the person may not pick exists. */
    public function testThePickersDoNotShowThatAnotherTaskExists(): void
    {
        $main   = $this->task($this->board, 'Main');
        $veiled = $this->task($this->board, 'Veiled', position: 1);
        $this->task($this->board, 'Below', parent: $veiled, position: 2);
        $twin = $this->task($this->board, 'Twin', position: 3);
        $dup  = $this->task($this->board, 'Twin', position: 4);
        $deny = [$veiled->getId(), $dup->getId()];
        $this->listen(static function (TaskAccessCheckEvent $event) use (&$deny): void {
            if (in_array($event->getTaskId(), $deny, true)) {
                $event->deny();
            }
        });
        $this->login($this->owner);

        // No level, no place left empty, no more tasks than those.
        self::assertSame(['Main', 'Below', 'Twin'], $this->labels($this->choices('parent', '')));
        self::assertSame(['Below', 'Twin'], $this->labels($this->choices('dependency', '', $main)));
        self::assertSame([], $this->choices('parent', '#' . $veiled->getNumber()));
        self::assertSame([], $this->choices('dependency', 'veil', $main));
        // The typed title of two tasks, one of them readable: that one.
        $this->create('Under twin', ['parentQuery' => 'twin']);
        self::assertResponseRedirects();
        self::assertSame($twin->getId(), $this->taskNamed('Under twin')?->getParent()?->getId());
        $this->depend($main, ['search' => 'Twin']);
        self::assertResponseRedirects();
        self::assertSame($twin->getId(), $this->em->getRepository(TaskDependency::class)->findAll()[0]->getTargetTask()->getId());
        // A refused task answers as an unknown one.
        $answers = [];
        foreach (['#' . $veiled->getNumber(), '#999'] as $typed) {
            $this->depend($main, ['search' => $typed], self::DIALOG);
            $answers[] = [$this->client->getResponse()->getStatusCode(), $this->client->getCrawler()->filter('[data-testid="nowo-task-remote-picker-taskId"] .invalid-feedback, [data-testid="nowo-task-remote-picker-taskId"] ul li')->text()];
        }
        self::assertSame($answers[1], $answers[0]);

        // Nothing to pick: no parent field, as on a board without tasks.
        foreach ($this->em->getRepository(Task::class)->findAll() as $task) {
            $deny[] = $task->getId();
        }
        $crawler = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-remote-picker-parentId"]'));
    }

    /** A number is found behind any count of titles that contain it. */
    public function testTheTaskWithTheTypedNumberComesFirst(): void
    {
        for ($i = 1; $i <= 41; ++$i) {
            $task = $this->task($this->board, 'Phase 42 step', position: $i);
        }
        $last = $this->task($this->board, 'Last', position: 99);
        self::assertSame(42, $last->getNumber());
        $this->login($this->owner);

        self::assertSame($last->getId(), $this->choices('parent', '42')[0]['value']);
        $this->create('Under last', ['parentQuery' => '42']);
        self::assertResponseRedirects();
        self::assertSame($last->getId(), $this->taskNamed('Under last')?->getParent()?->getId());
    }

    /** Audit ZRZ-I4: a text names a task only when one task alone has it, as its number or as its title. */
    public function testTheTypedTextNamesATaskOnlyWithoutAmbiguity(): void
    {
        $board = $this->em->find(TaskBoard::class, $this->board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $board->setNumberPrefix('PRJ-X');
        $first = $this->task($board, 'First');
        $year  = $this->task($board, '2026', position: 1);
        $this->task($board, (string) $first->getNumber(), position: 2);
        $other = $this->task($board, 'ABC-' . $year->getNumber(), position: 3);
        $this->login($this->owner);

        foreach (['2026' => $year, 'prj-x-' . $first->getNumber() => $first, '#' . $first->getNumber() => $first, 'ABC-' . $year->getNumber() => $other] as $typed => $parent) {
            $this->create('Under ' . $typed, ['parentQuery' => (string) $typed]);
            self::assertResponseRedirects();
            self::assertSame($parent->getId(), $this->taskNamed('Under ' . $typed)?->getParent()?->getId(), (string) $typed);
        }
        // A number that is another task's title, and the number of another prefix.
        foreach ([(string) $first->getNumber(), 'XYZ-' . $first->getNumber()] as $typed) {
            $this->create('Refused', ['parentQuery' => $typed], self::DIALOG);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame([], $this->choices('parent', 'XYZ-' . $first->getNumber()));
    }

    /** The route has its copy under each tenant path, and serves only the boards of that tenant. */
    public function testTheRouteServesTheBoardsOfItsTenantOnly(): void
    {
        self::$taskBoardConfig = ['tenancy' => ['enabled' => true, 'tenant_paths' => [['path' => '/t/{tenantSlug}', 'name_prefix' => 't_']]]];
        self::ensureKernelShutdown();
        parent::setUp();
        $board = $this->board(tenantKey: 'acme');
        $this->task($board, 'Main');
        $this->login($this->owner);

        $crawler = $this->client->request('GET', '/t/acme/board/' . $board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $url = (string) $crawler->filter('[data-testid="nowo-task-remote-picker-parentId"] [data-nowo-ui-combobox]')->attr('data-nowo-ui-combobox-url');
        self::assertStringStartsWith('/t/acme/api/taskboard/v1/board/', $url);
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Main', (string) $this->client->getResponse()->getContent());
        foreach (['/t/other', ''] as $prefix) {
            $this->client->request('GET', $prefix . '/api/taskboard/v1/board/' . $board->getId() . '/task-choices?purpose=parent');
            self::assertResponseStatusCodeSame(404, $prefix);
        }
    }

    public function testThePickedParentIsCheckedAndTheTypedTextResolved(): void
    {
        $epic   = $this->task($this->board, 'Epic');
        $denied = $this->task($this->board, 'Denied', position: 1);
        $this->task($this->board, 'Twin', position: 2);
        $this->task($this->board, 'Twin', position: 3);
        $this->listen(static function (TaskAccessCheckEvent $event) use ($denied): void {
            if ($event->getTaskId() === $denied->getId()) {
                $event->deny();
            }
        });
        $this->login($this->owner);

        // The combobox's pick.
        $this->create('Story', ['parentId' => $epic->getId()]);
        self::assertResponseRedirects();
        self::assertSame($epic->getId(), $this->taskNamed('Story')?->getParent()?->getId());
        // Without JavaScript: a whole title only one task has, or a number.
        $this->create('Chapter', ['parentQuery' => 'epic']);
        self::assertResponseRedirects();
        self::assertSame($epic->getId(), $this->taskNamed('Chapter')?->getParent()?->getId());
        $this->create('Page', ['parentQuery' => '#' . $epic->getNumber()]);
        self::assertResponseRedirects();
        self::assertSame($epic->getId(), $this->taskNamed('Page')?->getParent()?->getId());
        // No parent at all.
        $this->create('Loose', []);
        self::assertResponseRedirects();
        self::assertNull($this->taskNamed('Loose')?->getParent());

        // Refused: a denied task, a task of another board, an unknown id, two tasks with the typed title, an unknown text.
        $foreign = $this->task($this->board('Other'), 'Foreign');
        foreach ([['parentId' => $denied->getId()], ['parentId' => $foreign->getId()], ['parentId' => 'missing'], ['parentQuery' => 'Twin'], ['parentQuery' => 'Nothing like it'], ['parentQuery' => '#999']] as $i => $pick) {
            $this->create('Refused ' . $i, $pick, self::DIALOG);
            self::assertResponseStatusCodeSame(422);
            self::assertStringContainsString('Choose a parent task from the list', (string) $this->client->getResponse()->getContent());
            self::assertNull($this->taskNamed('Refused ' . $i));
        }
    }

    public function testThePickedDependencyIsCheckedAndTheTypedTextResolved(): void
    {
        $main = $this->task($this->board, 'Main');
        $this->task($this->board, 'Other', position: 1);
        $hidden = $this->task($this->board, 'Hidden', position: 2);
        $this->listen(static function (TaskAccessCheckEvent $event) use ($hidden): void {
            if ($event->getTaskId() === $hidden->getId()) {
                $event->deny();
            }
        });
        $this->login($this->owner);

        $this->depend($main, ['search' => 'other']);
        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(TaskDependency::class)->findAll());

        foreach ([['taskId' => $hidden->getId()], ['taskId' => $main->getId()], ['search' => ''], ['search' => 'Nobody']] as $pick) {
            $this->depend($main, $pick, self::DIALOG);
            self::assertResponseStatusCodeSame(422);
            self::assertGreaterThan(0, $this->client->getCrawler()->filter('[data-testid="nowo-task-remote-picker-taskId"] .invalid-feedback, [data-testid="nowo-task-remote-picker-taskId"] ul li')->count());
        }
        self::assertCount(1, $this->em->getRepository(TaskDependency::class)->findAll());
    }

    public function testChoicesKeepsTheListAndTheRouteAnswersNotFound(): void
    {
        self::$taskBoardConfig = ['board' => ['views' => ['pickers' => 'choices']]];
        self::ensureKernelShutdown();
        $this->setUp();
        $task = $this->task($this->board, 'Main');
        $this->task($this->board, 'Other');
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/task/' . $task->getId() . '/dependency', server: self::DIALOG);
        self::assertCount(1, $crawler->filter('select[name="task_dependency[taskId]"]'));
        $this->client->request('GET', '/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=parent');
        self::assertResponseStatusCodeSame(404);
        $page = $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/list');
        self::assertCount(0, $page->filter('script[src*="nowo-ui-combobox.js"]'));
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    private function choices(string $purpose, string $term, ?Task $for = null): array
    {
        $this->client->request('GET', '/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices', ['purpose' => $purpose, 'q' => $term] + ($for instanceof Task ? ['task' => $for->getId()] : []));
        self::assertResponseIsSuccessful();
        $json = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        self::assertIsArray($json['options'] ?? null);

        /** @var list<array{value: string, label: string, description: string}> $options */
        $options = $json['options'];

        return $options;
    }

    /**
     * @param list<array{value: string, label: string, description: string}> $options
     *
     * @return list<string>
     */
    private function labels(array $options): array
    {
        $labels = [];
        foreach ($options as $option) {
            $labels[] = (string) preg_replace('/^#\d+ /', '', $option['label']);
        }

        return $labels;
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $server
     */
    private function create(string $title, array $fields, array $server = []): void
    {
        $this->client->request('POST', self::BASE . '/board/' . $this->board->getId() . '/create', ['task_form' => ['title' => $title, 'priority' => 'normal', '_token' => PredictableCsrfTokenManager::value('task_form')] + $fields], server: $server);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $server
     */
    private function depend(Task $task, array $fields, array $server = []): void
    {
        $this->client->request('POST', self::BASE . '/task/' . $task->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', '_token' => PredictableCsrfTokenManager::value('task_dependency')] + $fields], server: $server);
    }

    private function taskNamed(string $title): ?Task
    {
        $this->em->clear();
        $task = $this->em->getRepository(Task::class)->findOneBy(['title' => $title]);

        return $task instanceof Task ? $task : null;
    }

    private function listen(callable $listener): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::TASK_ACCESS_CHECK, $listener);
    }
}
