<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Sync\Dto\SyncError;
use Nowo\TaskBoardBundle\Sync\Dto\SyncOptions;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocation;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteLocationKind;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteSource;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Status\StatusColumns;
use Nowo\TaskBoardBundle\Tests\Functional\App\TestCredentialResolver;
use ReflectionProperty;

use function array_column;
use function array_map;
use function array_sum;
use function array_values;
use function hash;
use function json_encode;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Since 1.25 (§5.8, §15.2, §15.3, §15.5): status types decide "done", the dialog's status → column map (column,
 * `__create`, `__skip`), folder / space sources with the list tag, and the per-column totals of the report.
 */
final class SyncStatusTest extends SyncPeopleFunctionalTestCase
{
    protected static function syncConfig(): array
    {
        $config                        = parent::syncConfig();
        $config['sync']['list_as_tag'] = true;

        return $config;
    }

    public function testStatusTypesAndTheStatusMapDecideColumnsAndCompletion(): void
    {
        $board = $this->boardWithColumns('To do', 'Doing', 'Done');
        $doing = $this->column($board, 'Doing');
        $this->link($board, [
            ['status' => 'Shipped', 'column' => $doing->getId(), 'type' => 'closed'],
            ['status' => 'Ignored', 'column' => StatusColumns::SKIP],
            ['status' => 'In review', 'column' => StatusColumns::CREATE],
            ['status' => 'Doing', 'column' => StatusColumns::CREATE],
        ]);
        self::assertSame(['To do', 'Doing', 'Done', 'In review'], $this->columnNames($board), '__create makes the missing column only');

        $this->put(
            $this->row('a1', 'Shipped task', 1, 'Shipped', remoteStatus: new RemoteStatus('Shipped', RemoteStatusType::Closed)),
            $this->row('a2', 'Ignored task', 2, 'Ignored'),
            $this->row('a3', 'Review task', 3, 'In review', remoteStatus: new RemoteStatus('In review', RemoteStatusType::Custom)),
            $this->row('a4', 'Other task', 4, 'Other'),
        );
        $report = $this->sync($board);
        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->toArray()));
        self::assertSame(3, $report->created);
        self::assertSame(1, $report->stat('skipStatus'));
        self::assertContains('unmapped_status', array_map(static fn (SyncError $w): string => $w->code, $report->warnings));
        self::assertSame(3, array_sum($report->perColumn));
        self::assertSame($report->perColumn, SyncReport::fromArray($report->toArray())->perColumn);

        $this->em->clear();
        $shipped = $this->taskTitled('Shipped task');
        self::assertSame(['Doing', true], [$shipped->getColumn()?->getName(), $shipped->isCompleted()]);
        $review = $this->taskTitled('Review task');
        self::assertSame(['In review', false], [$review->getColumn()?->getName(), $review->isCompleted()], 'a custom status in a non-last column is not done');
        $other = $this->taskTitled('Other task');
        self::assertSame(['Other', true], [$other->getColumn()?->getName(), $other->isCompleted()], 'no status type: the last column rule');
        self::assertNull($this->em->getRepository(Task::class)->findOneBy(['title' => 'Ignored task']));

        // Done → open marks the task incomplete; open → done completes it.
        $this->put(
            $this->row('a1', 'Shipped task', 5, 'To do', remoteStatus: new RemoteStatus('To do', RemoteStatusType::Open)),
            $this->row('a3', 'Review task', 6, 'Shipped', remoteStatus: new RemoteStatus('Shipped', RemoteStatusType::Done)),
        );
        $report = $this->sync($board);
        self::assertSame(2, $report->updated);
        $this->em->clear();
        $shipped = $this->taskTitled('Shipped task');
        self::assertSame(['To do', false], [$shipped->getColumn()?->getName(), $shipped->isCompleted()]);
        $review = $this->taskTitled('Review task');
        self::assertSame(['Doing', true], [$review->getColumn()?->getName(), $review->isCompleted()]);

        $run = $this->em->getRepository(TaskSyncRun::class)->findOneBy([], ['startedAt' => 'DESC']);
        self::assertInstanceOf(TaskSyncRun::class, $run);
        self::assertNull($run->getTimeMode());
    }

    public function testTheMapCanBeReplacedLater(): void
    {
        $board = $this->boardWithColumns('To do', 'Done');
        self::assertNull($this->service()->updateStatusColumnMap($board, [['status' => 'Blocked', 'column' => StatusColumns::CREATE]]), 'not linked');
        $this->link($board, []);
        // Audit IM-L1: without an actor no column is created (fail closed).
        $this->service()->updateStatusColumnMap($board, [['status' => 'Blocked', 'column' => StatusColumns::CREATE]]);
        self::assertSame(['To do', 'Done'], $this->columnNames($board));
        self::assertContains('TaskBoard status map: no column created without an actor', array_column($this->logger()->records, 'message'));
        $board      = $this->freshBoard($board);
        $connection = $this->service()->updateStatusColumnMap($board, [
            ['status' => 'Blocked', 'column' => StatusColumns::CREATE],
            ['status' => 'done', 'column' => StatusColumns::CREATE, 'type' => 'done'],
            ['status' => 'bad', 'column' => 'no-such-column'],
            'not an entry',
        ], $this->owner);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertSame([
            ['status' => 'Blocked', 'column' => StatusColumns::CREATE],
            ['status' => 'done', 'column' => StatusColumns::CREATE, 'type' => 'done'],
        ], $connection->getStatusColumnMap());
        self::assertSame(['To do', 'Done', 'Blocked'], $this->columnNames($board));
        $connection->setStatusColumnMap([]);
        self::assertSame([], $connection->getStatusColumnMap());
    }

    /** Since 2.5.0 (TB-13): without the column decision, a link, a new map and a sync add no column. */
    public function testWithoutTheColumnDecisionNoColumnIsAdded(): void
    {
        $board = $this->boardWithColumns('To do', 'Done');
        $this->dispatcher()->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, static function (BoardAccessCheckEvent $event): void {
            if ($event->getAction() === BoardAccessCheckEvent::ACTION_MANAGE_COLUMNS) {
                $event->deny();
            }
        });
        $this->link($board, [['status' => 'In review', 'column' => StatusColumns::CREATE]]);
        self::assertSame(['To do', 'Done'], $this->columnNames($board), 'the link keeps the board\'s columns');

        $connection = $this->service()->updateStatusColumnMap($board, [['status' => 'Blocked', 'column' => StatusColumns::CREATE]], $this->owner);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertSame(['To do', 'Done'], $this->columnNames($board), 'nor does a new map from a person');

        $this->put($this->row('c1', 'Blocked task', 1, 'Blocked'), $this->row('c2', 'Open task', 2, 'Elsewhere'));
        $report = $this->sync($board);
        self::assertSame(['To do', 'Done'], $this->columnNames($board), 'nor does the sync');
        self::assertContains('status_without_column', array_map(static fn (SyncError $w): string => $w->code, $report->warnings));
        self::assertSame(0, $report->columnsCreated);
    }

    public function testAFolderSourceReadsEveryListTagsTheListAndArchivesDeletions(): void
    {
        $board = $this->boardWithColumns('To do', 'Done');
        $this->provider->addSource(new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, '77'), 'Folder', null, ['Space 1']), [self::LIST, 'L2']);
        $this->provider->putTask(self::LIST, $this->row('f1', 'First', 1, listName: 'Backlog'));
        $this->provider->putTask('L2', $this->row('f2', 'Second', 2, listName: 'Ideas'));

        $report = $this->runOn($board, 'f:77');
        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->toArray()));
        self::assertSame(2, $report->created);
        $connection = $this->connectionOf($board);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertSame(['folder', '77'], [$connection->getLocation()->kind->value, $connection->getLocation()->id]);
        $this->em->clear();
        self::assertSame(['list:Backlog'], $this->taskTitled('First')->getTags());
        self::assertSame(['list:Ideas'], $this->taskTitled('Second')->getTags());

        $this->provider->removeTask('L2', 'f2');
        $report = $this->runOn($board, 'f:77');
        self::assertSame(1, $report->archived);
        self::assertContains('existingSourceTaskIds:f:77', $this->provider->calls);

        $other  = $this->boardWithColumns('To do');
        $report = $this->runOn($other, 's:404');
        self::assertSame(SyncStatus::Failed, $report->status);
        self::assertSame('not_found', $report->errors[0]->code ?? null);
    }

    /**
     * Unreleased (F4, Q-IU-6): the list tag survives a later tag change in the provider, and a sync's own choice (set
     * by an import plan) wins over the global `sync.list_as_tag` in both directions; the service keeps no state.
     */
    public function testTheListTagSurvivesTagChangesAndTheSyncsOwnChoiceWins(): void
    {
        $board = $this->boardWithColumns('To do', 'Done');
        $this->provider->addSource(new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, '77'), 'Folder', null, ['Space 1']), [self::LIST]);
        $this->provider->putTask(self::LIST, $this->row('t1', 'Tagged', 1, listName: 'Backlog'));
        $this->runOn($board, 'f:77');
        $this->em->clear();
        self::assertSame(['list:Backlog'], $this->taskTitled('Tagged')->getTags());

        $this->provider->putTask(self::LIST, $this->withTags($this->row('t1', 'Tagged', 2, listName: 'Backlog'), ['urgent']));
        $this->runOn($board, 'f:77');
        $this->em->clear();
        self::assertSame(['list:Backlog', 'urgent'], $this->taskTitled('Tagged')->getTags(), 'a provider tag change keeps the list tag');

        // The connection says no: no tag although the global flag is on.
        $off = $this->boardWithColumns('To do');
        $this->provider->addSource(new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, '78'), 'Other', null, ['Space 1']), ['L3']);
        $this->provider->putTask('L3', $this->row('t3', 'Untagged', 1, listName: 'Ideas'));
        $this->service()->link($this->freshBoard($off), $this->provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), new RemoteContainer('f:78', 'Other', ContainerType::Folder, 's:1', true, true), $this->owner, [TaskBoardConnection::OPTION_LIST_AS_TAG => false]);
        $connection = $this->connectionOf($off);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertFalse($connection->listAsTag());
        self::assertSame(SyncStatus::Succeeded, $this->service()->runLinked($this->freshBoard($off), new SyncOptions(actor: $this->owner))->status);
        $this->em->clear();
        self::assertSame([], $this->taskTitled('Untagged')->getTags());

        // A run's own option on (no connection choice) on a board of the same kernel: the writer reads it per run.
        $on = $this->boardWithColumns('To do');
        $this->provider->addSource(new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, '79'), 'Third', null, ['Space 1']), ['L4']);
        $this->provider->putTask('L4', $this->row('t4', 'Own choice', 1, listName: 'Later'));
        $this->service()->run($this->freshBoard($on), $this->provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), 'f:79', new SyncOptions(actor: $this->owner, listAsTag: false));
        $this->refreshOwner();
        $this->em->clear();
        self::assertSame([], $this->taskTitled('Own choice')->getTags());
        $connection = $this->connectionOf($on);
        self::assertInstanceOf(TaskBoardConnection::class, $connection);
        self::assertNull($connection->listAsTag(), 'without a plan the sync keeps the global flag');
    }

    /**
     * Unreleased (F4 upgrade, audit ZPY M1): a task written before the list tag took part in updates has a tags baseline
     * without it — none at all when the provider had no tags, the provider's own tags otherwise. The next update keeps
     * every local tag (local ∪ remote, the list tag included), writes no conflict note and stores the new baseline.
     */
    public function testATaskTaggedBeforeTheListTagWasUpdatedKeepsItsOwnTags(): void
    {
        $board = $this->boardWithColumns('To do');
        $this->provider->addSource(new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, '80'), 'Folder', null, ['Space 1']), ['L5']);
        $this->provider->putTask('L5', $this->row('t5', 'No tags', 1, listName: 'Ideas'));
        $this->provider->putTask('L5', $this->withTags($this->row('t6', 'Own tags', 1, listName: 'Ideas'), ['ux']));
        $this->runOn($board, 'f:80');

        // What a pre-F4 run left behind, plus a tag added here on each task.
        $this->em->clear();
        $this->taskTitled('No tags')->setTags(['list:Ideas', 'mine']);
        $this->taskTitled('Own tags')->setTags(['list:Ideas', 'ux', 'mine']);
        $this->legacyBaseline('t5', null);
        $this->legacyBaseline('t6', [self::tagsHash(['ux']), self::tagsHash(['list:Ideas', 'ux'])]);
        $this->em->flush();

        $this->provider->putTask('L5', $this->row('t5', 'No tags', 2, listName: 'Ideas'));
        $this->provider->putTask('L5', $this->withTags($this->row('t6', 'Own tags', 2, listName: 'Ideas'), ['ux']));
        $report = $this->runOn($board, 'f:80');
        self::assertSame(SyncStatus::Succeeded, $report->status, (string) json_encode($report->toArray()));
        self::assertSame([], $report->conflicts, 'no conflict note for an old baseline');
        $this->em->clear();
        self::assertSame(['list:Ideas', 'mine'], $this->taskTitled('No tags')->getTags());
        self::assertSame(['list:Ideas', 'mine', 'ux'], $this->taskTitled('Own tags')->getTags());
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));
        $item = $this->em->getRepository(TaskSyncItem::class)->findOneBy(['externalId' => 't6']);
        self::assertInstanceOf(TaskSyncItem::class, $item);
        self::assertSame(self::tagsHash(['list:Ideas', 'ux']), $item->baseline('tags')[0] ?? null, 'the new remote value is the baseline');

        // From now on the per-field rule applies again: a local edit and an unchanged provider keep the local tags.
        $this->taskTitled('Own tags')->setTags(['list:Ideas', 'ux']);
        $this->em->flush();
        $this->provider->putTask('L5', $this->withTags($this->row('t6', 'Own tags', 3, listName: 'Ideas'), ['ux']));
        $report = $this->runOn($board, 'f:80');
        self::assertSame([], $report->conflicts);
        $this->em->clear();
        self::assertSame(['list:Ideas', 'ux'], $this->taskTitled('Own tags')->getTags());
    }

    /**
     * Audit ZPY-v N1: a provider tag equal to the list tag is no old baseline — a tag deleted here stays deleted.
     */
    public function testAProviderTagEqualToTheListTagIsNoOldBaseline(): void
    {
        $board = $this->boardWithColumns('To do');
        $this->provider->addSource(new RemoteSource(new RemoteLocation(RemoteLocationKind::Folder, '81'), 'Folder', null, ['Space 1']), ['L6']);
        $this->provider->putTask('L6', $this->withTags($this->row('t7', 'Same tag', 1, listName: 'Ideas'), ['list:Ideas']));
        $this->runOn($board, 'f:81');
        $this->em->clear();
        self::assertSame(['list:Ideas'], $this->taskTitled('Same tag')->getTags());
        $this->taskTitled('Same tag')->setTags([]);
        $this->em->flush();

        for ($run = 2; $run <= 3; ++$run) {
            $this->provider->putTask('L6', $this->withTags($this->row('t7', 'Same tag', $run, listName: 'Ideas'), ['list:Ideas']));
            $report = $this->runOn($board, 'f:81');
            self::assertSame([], $report->conflicts);
            $this->em->clear();
            self::assertSame([], $this->taskTitled('Same tag')->getTags(), 'run ' . $run);
        }
    }

    /**
     * @param array{0: string, 1: string}|null $pair
     */
    private function legacyBaseline(string $externalId, ?array $pair): void
    {
        $item = $this->em->getRepository(TaskSyncItem::class)->findOneBy(['externalId' => $externalId]);
        self::assertInstanceOf(TaskSyncItem::class, $item);
        $property = new ReflectionProperty(TaskSyncItem::class, 'fieldHashes');
        $hashes   = $property->getValue($item);
        self::assertIsArray($hashes);
        if ($pair === null) {
            unset($hashes['tags']);
        } else {
            $hashes['tags'] = $pair;
        }
        $property->setValue($item, $hashes);
    }

    /**
     * The writer's hash of a (sorted) tag list.
     *
     * @param list<string> $tags
     */
    private static function tagsHash(array $tags): string
    {
        return hash('sha256', (string) json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * @param list<string> $tags
     */
    private function withTags(RemoteTask $remote, array $tags): RemoteTask
    {
        return new RemoteTask(task: $remote->task->withTags($tags), remoteUpdatedAt: $remote->remoteUpdatedAt, listName: $remote->listName);
    }

    private function runOn(TaskBoard $board, string $containerId): SyncReport
    {
        $board = $this->em->find(TaskBoard::class, $board->getId());
        self::assertInstanceOf(TaskBoard::class, $board);
        $report = $this->service()->run($board, $this->provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), $containerId, new SyncOptions(actor: $this->owner));
        $this->refreshOwner();

        return $report;
    }

    /**
     * @param list<array<string, string>> $map
     */
    private function link(TaskBoard $board, array $map): void
    {
        $this->service()->link($board, $this->provider, new ProviderCredential(TestCredentialResolver::$secret, 'conn-1'), new RemoteContainer(self::LIST, 'Backlog', ContainerType::List, 's:1', true, false), $this->owner, [], $map);
    }

    private function column(TaskBoard $board, string $name): BoardColumn
    {
        foreach ($board->getColumns() as $column) {
            if ($column->getName() === $name) {
                return $column;
            }
        }
        self::fail($name);
    }

    /**
     * @return list<string>
     */
    private function columnNames(TaskBoard $board): array
    {
        $board = $this->freshBoard($board);

        return array_values(array_map(static fn (BoardColumn $c): string => $c->getName(), $board->getColumns()->toArray()));
    }
}
