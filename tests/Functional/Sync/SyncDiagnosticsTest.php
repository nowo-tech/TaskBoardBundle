<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Sync\Diagnostics\Entity\TaskSyncCapture;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncDiagnostics;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncDirectory;
use Nowo\TaskBoardBundle\Sync\Event\SyncPersonAnonymisedEvent;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_filter;
use function array_replace_recursive;
use function array_values;
use function explode;
use function file_get_contents;
use function json_decode;
use function str_contains;
use function str_starts_with;
use function strpos;
use function substr;
use function trim;

/**
 * Since 3.28.0 (ClickUp P0, `sync.diagnostics`): the diagnostic run of a linked board over HTTP and the console — who may
 * start it, CSRF, what is kept (shapes, never a token or a value in `shape` mode), the Verification panel and its JSON
 * download, the eraser paths (unlink, a forgotten person, the retention) and the UPGRADING DDL.
 */
final class SyncDiagnosticsTest extends SyncFunctionalTestCase
{
    private const BASE = '/tools/task-board/board/';

    private const SECRET_VALUE = 'Ada Lovelace private note';

    protected static function syncConfig(): array
    {
        return array_replace_recursive(parent::syncConfig(), ['sync' => ['diagnostics' => ['enabled' => true, 'samples_per_kind' => 2]]]);
    }

    public function testADiagnosticRunKeepsShapesAndShowsTheChecks(): void
    {
        $board = $this->linkedBoard();
        $this->provider
            ->withRawAnswer('listContainers:', 'team', ['teams' => [['id' => '9000001', 'name' => 'Team', 'members' => [['user' => ['id' => 7, 'username' => self::SECRET_VALUE, 'email' => 'ada@example.com', 'role' => 3]]]]]])
            ->withRawAnswer('fetchTasks:' . self::LIST, 'list/' . self::LIST . '/task', ['tasks' => [[
                'id'                     => 'p1',
                'name'                   => self::SECRET_VALUE,
                'sharing'                => ['public' => true, 'token' => 'share-token-1234'],
                'custom_fields'          => [['id' => 'f1', 'type' => 'drop_down', 'value' => 0]],
                'time_estimates_by_user' => [['user' => ['id' => 7], 'time_estimate' => 5_400_000]],
                'attachments'            => [['id' => 'a1', 'url' => 'https://t000.p.clickup-attachments.com/x/y.png?sig=abc']],
            ]], 'last_page' => true])
            ->withRawAnswer('fetchComments:p1', 'task/p1/comment', ['comments' => [['id' => 'c1', 'reply_count' => '2', 'resolved' => false, 'comment' => [['text' => self::SECRET_VALUE, 'type' => 'attachment']]]]]);
        $this->login($this->owner);
        $url = self::BASE . $board->getId() . '/connection';

        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-testid="nowo-task-sync-diagnose"]');
        self::assertSelectorExists('[data-testid="nowo-task-sync-diagnostics-none"]');
        self::assertSelectorNotExists('[data-testid="nowo-task-sync-diagnostics-download"]');

        // CSRF first; then the run: nothing imported, no cursor moved.
        $this->client->request('POST', $url . '/diagnose');
        self::assertResponseStatusCodeSame(403);
        $tasksBefore = (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks');
        $this->client->request('POST', $url . '/diagnose', ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnose')]);
        self::assertResponseRedirects();
        self::assertSame($tasksBefore, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_tasks'));
        self::assertNull($this->em->getConnection()->fetchOne('SELECT running_run_id FROM task_board_connections'), 'the lock is released');

        $crawler = $this->client->request('GET', $url);
        self::assertSelectorExists('[data-testid="nowo-task-sync-diagnostics-download"]');
        self::assertSame('seen', $crawler->filter('[data-diagnostic-check="V2"]')->attr('data-diagnostic-status'));
        self::assertStringContainsString('string(numeric)', $crawler->filter('[data-diagnostic-check="V2"]')->text());
        self::assertSame('seen', $crawler->filter('[data-diagnostic-check="V7"]')->attr('data-diagnostic-status'));
        self::assertSame('seen', $crawler->filter('[data-diagnostic-check="V8"]')->attr('data-diagnostic-status'));
        self::assertStringContainsString('url@t000.p.clickup-attachments.com', $crawler->filter('[data-diagnostic-check="V10"]')->text());
        self::assertStringContainsString('string=drop_down', $crawler->filter('[data-diagnostic-check="V11"]')->text());
        self::assertSame('absent', $crawler->filter('[data-diagnostic-check="V6"]')->attr('data-diagnostic-status'), 'comments read, no reactions key');
        self::assertSame('not_sampled', $crawler->filter('[data-diagnostic-check="V12"]')->attr('data-diagnostic-status'));
        self::assertSame('Comments and replies: read', trim($crawler->filter('[data-diagnostic-step="comments"]')->text()));

        // The download: an attachment, never cached, no value of the answers (shape mode), no token.
        $this->client->request('GET', $url . '/diagnostics.json');
        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertStringStartsWith('attachment; filename=task-board-diagnostics-', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $body = (string) $response->getContent();
        foreach ([self::SECRET_VALUE, 'ada@example.com', 'share-token-1234', 'sig=abc', 'pk_test_token', 'p1'] as $leak) {
            self::assertStringNotContainsString($leak, $body, $leak);
        }
        $json = json_decode($body, true);
        self::assertIsArray($json);
        self::assertSame('nowo_task_board.sync_diagnostics.v1', $json['format']);
        self::assertSame(['redacted'], $json['samples']['tasks'][0]['payload']['paths']['tasks[].sharing']);
        self::assertSame('list/{id}/task', $json['samples']['tasks'][0]['endpoint']);
    }

    public function testOnlyManagersReachItAndAFailedStepIsSaid(): void
    {
        $board = $this->linkedBoard();
        $this->login($this->user('reader@example.com'));
        $this->client->request('POST', self::BASE . $board->getId() . '/connection/diagnose', ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnose')]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::BASE . $board->getId() . '/connection/diagnostics.json');
        self::assertResponseStatusCodeSame(404);

        // No run yet: no download.
        $this->login($this->owner);
        $this->client->request('GET', self::BASE . $board->getId() . '/connection/diagnostics.json');
        self::assertResponseStatusCodeSame(404);

        // A refused step records its code and the run goes on; a rate limit stops it.
        $this->provider->failOn('fetchTasks:' . self::LIST, new ProviderException(ProviderErrorCode::AuthFailed));
        $result = $this->diagnostics()->diagnose($this->fresh($board), $this->owner);
        self::assertSame(SyncDiagnostics::STATUS_DONE, $result->status);
        self::assertSame(ProviderErrorCode::AuthFailed->value, $result->steps['tasks']);
        self::assertSame(SyncDiagnostics::STEP_OK, $result->steps['containers']);
        self::assertArrayHasKey('fields', $result->steps);

        // A running sync holds the lock: busy, nothing kept.
        $this->em->getConnection()->executeStatement("UPDATE task_board_connections SET running_run_id = 'other-run', heartbeat_at = CURRENT_TIMESTAMP");
        $before = $this->captures();
        self::assertSame(SyncDiagnostics::STATUS_BUSY, $this->diagnostics()->diagnose($this->fresh($board), $this->owner)->status);
        self::assertSame($before, $this->captures());
    }

    public function testTheSamplesGoWithTheConnectionAPersonAndTheirRetention(): void
    {
        $board = $this->linkedBoard();
        $this->provider->withRawAnswer('fetchTasks:' . self::LIST, 'list/' . self::LIST . '/task', ['tasks' => [['id' => 'p1']]]);
        $this->diagnostics()->diagnose($this->fresh($board), $this->owner);
        self::assertGreaterThan(1, $this->captures());

        // Past ttl_days: the next run removes them (it keeps its own).
        $this->em->getConnection()->executeStatement("UPDATE task_board_sync_captures SET created_at = '2020-01-01 00:00:00'");
        $this->diagnostics()->diagnose($this->fresh($board), $this->owner);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM task_board_sync_captures WHERE created_at < '2021-01-01 00:00:00'"));
        self::assertGreaterThan(0, $this->captures());

        // A person of the connection's directory forgotten: every sample of its connections goes.
        $directory = new TaskSyncDirectory('clickup', 'clickup', '9000001');
        $this->em->persist($directory);
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE task_board_connections SET directory_id = ?', [$directory->getId()]);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new SyncPersonAnonymisedEvent('another-directory', 'p', null), TaskBoardEvents::SYNC_PERSON_ANONYMISED);
        self::assertGreaterThan(0, $this->captures(), 'another directory: kept');
        $dispatcher->dispatch(new SyncPersonAnonymisedEvent($directory->getId(), 'p', null), TaskBoardEvents::SYNC_PERSON_ANONYMISED);
        self::assertSame(0, $this->captures());

        // Unlink: the connection's samples go with it.
        $this->diagnostics()->diagnose($this->fresh($board), $this->owner);
        self::assertGreaterThan(0, $this->captures());
        $this->service()->unlink($this->fresh($board), $this->owner);
        self::assertSame(0, $this->captures());
    }

    public function testAManagerDeletesTheSamplesAndAConnectionKeepsOnlyItsLatestRun(): void
    {
        // Since 3.28.0 (Q-CK-2): "Delete samples" (managers, CSRF) and one run per connection.
        $board = $this->linkedBoard();
        $first = $this->diagnostics()->diagnose($this->fresh($board), $this->owner)->runId;
        $last  = $this->diagnostics()->diagnose($this->fresh($board), $this->owner)->runId;
        self::assertNotSame($first, $last);
        self::assertSame([$last], $this->em->getConnection()->fetchFirstColumn('SELECT DISTINCT run_id FROM ' . TaskSyncCapture::TABLE));

        $url = self::BASE . $board->getId() . '/connection/diagnostics/delete';
        $this->login($this->user('reader@example.com'));
        $this->client->request('POST', $url, ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnostics_delete')]);
        self::assertResponseStatusCodeSame(404);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', self::BASE . $board->getId() . '/connection');
        self::assertCount(1, $crawler->filter('[data-testid="nowo-task-sync-diagnostics-delete"]'));
        $this->client->request('POST', $url);
        self::assertResponseStatusCodeSame(403);
        self::assertGreaterThan(0, $this->captures());
        $this->client->request('POST', $url, ['_token' => PredictableCsrfTokenManager::value('task_board_connection_diagnostics_delete')]);
        self::assertResponseRedirects();
        self::assertSame(0, $this->captures());
        $this->client->request('GET', self::BASE . $board->getId() . '/connection/diagnostics.json');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheCommandRunsItAsJson(): void
    {
        $board  = $this->linkedBoard();
        $runs   = (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_sync_runs');
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('nowo:task-board:sync'));
        $tester->execute(['boardId' => $board->getId(), '--diagnose' => true, '--format' => 'json']);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $json = json_decode($tester->getDisplay(), true);
        self::assertIsArray($json);
        self::assertSame('done', $json['status']);
        self::assertCount(13, $json['checks']);
        self::assertSame($runs, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM task_board_sync_runs'), 'no sync run was started');

        $tester->execute(['boardId' => $board->getId(), '--diagnose' => true]);
        self::assertStringContainsString('Diagnostic run done', $tester->getDisplay());
    }

    /**
     * The DDL of UPGRADING "Schema change when you turn diagnostics on", applied on the database of the run, leaves
     * nothing for `SchemaTool` to change on the table.
     */
    public function testTheUpgradingDdlMatchesTheMapping(): void
    {
        $connection = $this->em->getConnection();
        $platform   = $connection->getDatabasePlatform();
        $section    = $platform instanceof AbstractMySQLPlatform ? 'MySQL' : ($platform instanceof PostgreSQLPlatform ? 'PostgreSQL' : 'SQLite');
        $connection->executeStatement('DROP TABLE ' . TaskSyncCapture::TABLE);
        $statements = $this->ddl($section);
        self::assertNotSame([], $statements);
        foreach ($statements as $sql) {
            $connection->executeStatement($sql);
        }
        $diff = array_values(array_filter(
            (new SchemaTool($this->em))->getUpdateSchemaSql($this->em->getMetadataFactory()->getAllMetadata()),
            static fn (string $sql): bool => str_contains($sql, TaskSyncCapture::TABLE),
        ));
        self::assertSame([], $diff, $section);
    }

    private function linkedBoard(): TaskBoard
    {
        $board = $this->board();
        $this->put($this->remote('p1', 'Plan', 1));
        $this->sync($board);
        $this->provider->calls = [];

        return $this->fresh($board);
    }

    private function fresh(TaskBoard $board): TaskBoard
    {
        return $this->freshBoard($board);
    }

    private function diagnostics(): SyncDiagnostics
    {
        $service = self::getContainer()->get(SyncDiagnostics::class);
        self::assertInstanceOf(SyncDiagnostics::class, $service);

        return $service;
    }

    private function captures(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . TaskSyncCapture::TABLE);
    }

    /**
     * @return list<string>
     */
    private function ddl(string $section): array
    {
        $upgrading = (string) file_get_contents(__DIR__ . '/../../../docs/UPGRADING.md');
        $start     = (int) strpos($upgrading, '### Schema change when you turn diagnostics on');
        $block     = substr($upgrading, (int) strpos($upgrading, '```sql', $start) + 6);
        $block     = substr($block, 0, (int) strpos($block, '```'));
        $current   = null;
        $found     = [];
        foreach (explode("\n", $block) as $line) {
            $line = trim($line);
            if (str_starts_with($line, '-- ')) {
                $current = str_starts_with($line, '-- ' . $section) ? $section : null;
            } elseif ($line !== '' && $current !== null) {
                $found[] = substr($line, 0, -1);
            }
        }

        return $found;
    }
}
