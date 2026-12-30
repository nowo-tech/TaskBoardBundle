<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Views;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskDependency;
use Nowo\TaskBoardBundle\Repository\TaskPageTreeInterface;
use Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository\NarrowingTaskRepository;
use Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository\OtherStoreTaskRepository;
use Nowo\TaskBoardBundle\Tests\Fixtures\TaskRepository\ViewPortsTaskRepository;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

use function array_column;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.35.0 (audit ZRZ-M1): a host's own TaskRepositoryInterface decides which tasks there are, also with
 * `board.views.query: auto`: a repository without the new read ports keeps the 3.34 queries and lists, one that
 * implements them is asked through them.
 */
final class HostTaskRepositoryTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    private TaskBoard $board;

    private Task $main;

    private Task $veiled;

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function pickers(): iterable
    {
        yield 'auto' => [[]];
        yield 'remote asked for' => [['board' => ['views' => ['pickers' => 'remote']]]];
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('pickers')]
    public function testARepositoryThatNarrowsIsNotBypassed(array $config): void
    {
        $this->boot(['__task_repository' => ['decorate', NarrowingTaskRepository::class]] + $config);

        $this->assertThePagesHideTheVeiledTasks();
        self::assertSame('choices', self::getContainer()->getParameter('nowo_task_board.board.views.pickers_resolved'));
        // The lists of 3.34: only the repository's tasks, and no search route.
        self::assertSame(['Main', 'Seen'], $this->options('/board/' . $this->board->getId() . '/task/new', 'task_form[parentId]'));
        self::assertSame(['Seen'], $this->options('/task/' . $this->main->getId() . '/dependency', 'task_dependency[taskId]'));
        $this->client->request('GET', $this->choicesUrl());
        self::assertResponseStatusCodeSame(404);
        $this->assertTheVeiledTaskCannotBePicked(['taskId' => $this->veiled->getId()]);
    }

    public function testARepositoryWithTheReadPortsIsAskedThroughThem(): void
    {
        $this->boot(['__task_repository' => ['decorate', ViewPortsTaskRepository::class]]);

        self::assertInstanceOf(ViewPortsTaskRepository::class, self::getContainer()->get(TaskPageTreeInterface::class));
        $this->assertThePagesHideTheVeiledTasks();
        self::assertSame('remote', self::getContainer()->getParameter('nowo_task_board.board.views.pickers_resolved'));
        $this->client->request('GET', $this->choicesUrl());
        self::assertResponseIsSuccessful();
        /** @var array{options: list<array{label: string}>} $json */
        $json = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['Main', 'Seen'], array_column($json['options'], 'label'));
        $this->assertTheVeiledTaskCannotBePicked(['taskId' => $this->veiled->getId()]);
        $this->assertTheVeiledTaskCannotBePicked(['search' => 'Veiled']);
    }

    public function testARepositoryOverAnotherStoreKeepsItsTasks(): void
    {
        $this->boot(['__task_repository' => ['alias', OtherStoreTaskRepository::class]]);

        self::assertSame(['Stored elsewhere'], $this->options('/board/' . $this->board->getId() . '/task/new', 'task_form[parentId]'));
    }

    private function assertThePagesHideTheVeiledTasks(): void
    {
        foreach (['/task/' . $this->main->getId(), '/task/' . $this->main->getId() . '/panel', '/board/' . $this->board->getId() . '/list', '/board/' . $this->board->getId() . '/gantt'] as $page) {
            $this->client->request('GET', self::BASE . $page);
            self::assertResponseIsSuccessful($page);
            self::assertStringNotContainsString('Veiled', (string) $this->client->getResponse()->getContent(), $page);
        }
        $crawler = $this->client->request('GET', self::BASE . '/task/' . $this->main->getId());
        self::assertSame('Seen', $crawler->filter('[data-nowo-task-nav="view"] a[rel="next"]')->attr('data-title'));
    }

    /** @param array<string, string> $pick */
    private function assertTheVeiledTaskCannotBePicked(array $pick): void
    {
        $this->client->request('POST', self::BASE . '/task/' . $this->main->getId() . '/dependency', ['task_dependency' => ['type' => 'blocks', '_token' => PredictableCsrfTokenManager::value('task_dependency')] + $pick], server: self::DIALOG);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->em->getRepository(TaskDependency::class)->findAll());
    }

    /** @return list<string> */
    private function options(string $path, string $field): array
    {
        $crawler = $this->client->request('GET', self::BASE . $path, server: self::DIALOG);
        self::assertResponseIsSuccessful();

        return $crawler->filter('select[name="' . $field . '"] option[value!=""]')->each(static fn (Crawler $option): string => $option->text());
    }

    private function choicesUrl(): string
    {
        return '/api/taskboard/v1/board/' . $this->board->getId() . '/task-choices?purpose=parent';
    }

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = $config;
        $this->setUp();
        $this->board  = $this->board();
        $this->main   = $this->task($this->board, 'Main');
        $this->veiled = $this->task($this->board, 'Veiled', position: 1);
        $this->task($this->board, 'Veiled step', parent: $this->main, position: 2);
        $this->task($this->board, 'Seen', position: 3);
        $this->login($this->owner);
    }
}
