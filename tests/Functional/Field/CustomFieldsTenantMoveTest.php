<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Field;

use Nowo\AuditKitBundle\Timeline\TimelineCriteria;
use Nowo\AuditKitBundle\Timeline\TimelineSubject;
use Nowo\TaskBoardBundle\Bridge\AuditKit\TaskTimelineSource;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Enum\CustomFieldOperator;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldCondition;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldPersonalData;
use Nowo\TaskBoardBundle\Move\TaskMover;
use Nowo\TaskBoardBundle\Search\Header\TaskTextMatch;
use Nowo\TaskBoardBundle\Tests\Functional\Copy\CopyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use function array_column;
use function array_map;
use function explode;
use function iterator_to_array;
use function sort;
use function strval;

/**
 * Since 3.35.0: a task moved to a board of another tenant takes only the custom field values the new board has, and a
 * value an earlier move left is read by nothing but the personal data tools.
 */
#[CoversClass(TaskCustomFieldManager::class)]
#[CoversClass(TaskMover::class)]
#[CoversClass(TaskTextMatch::class)]
final class CustomFieldsTenantMoveTest extends CopyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function tenants(): iterable
    {
        yield 'two tenants' => ['acme', 'globex'];
        yield 'to no tenant' => ['acme', null];
        yield 'from no tenant' => [null, 'globex'];
    }

    #[DataProvider('tenants')]
    public function testSharedValuesGoToTheFieldsOfTheNewBoardOrAreDropped(?string $from, ?string $to): void
    {
        $source = $this->board('Source', tenantKey: $from);
        $target = $this->board('Target', tenantKey: $to);
        $task   = $this->task($source, 'T');
        $team   = $this->field(null, $from, 'Team');
        $region = $this->field(null, $from, 'Region');
        $margin = $this->field(null, $from, 'Margin', CustomFieldType::Number);
        $layer  = $this->field(null, $from, 'Layer', CustomFieldType::Dropdown, ['infra', 'web']);
        $stage  = $this->field(null, $from, 'Stage', CustomFieldType::Dropdown, ['won']);
        $local  = $this->field($source, $from, 'Contact');
        // The board's own field first, then its tenant's; the same name with another type is no match.
        $this->field($target, $to, 'Team');
        $this->field(null, $to, 'Team');
        $this->field(null, $to, 'Region');
        $this->field(null, $to, 'Margin');
        $this->field(null, $to, 'Layer', CustomFieldType::Dropdown, ['web', 'infra']);
        $this->field($target, $to, 'Stage', CustomFieldType::Dropdown, ['lost']);
        $this->field(null, $to, 'Contact');
        foreach ([[$team, 'core'], [$region, 'north'], [$margin, '12.5'], [$layer, 'infra'], [$stage, 'won'], [$local, 'Ana']] as [$field, $value]) {
            $this->fields()->setField($task, $field->getId(), $value, $this->owner);
        }

        $this->moveTo($task, $target);

        self::assertSame(['board Team:core', 'tenant Contact:Ana', 'tenant Layer:infra', 'tenant Region:north'], $this->stored($task));
        foreach ($this->em->getRepository(TaskCustomFieldValue::class)->findBy(['task' => $task->getId()]) as $value) {
            self::assertSame($to, $value->getField()->getTenantKey());
        }
        self::assertSame(['Margin:', 'Stage:'], $this->droppedHistory($task));
        self::assertFalse($this->fields()->hasValues($team));
    }

    public function testWithinOneTenantTheSharedValuesStay(): void
    {
        $source = $this->board('Source', tenantKey: 'acme');
        $target = $this->board('Target', tenantKey: 'acme');
        $task   = $this->task($source, 'T');
        $team   = $this->field(null, 'acme', 'Team');
        $local  = $this->field($source, 'acme', 'Region');
        $this->field($target, 'acme', 'Team');
        $this->field(null, 'acme', 'Region');
        $this->fields()->setField($task, $team->getId(), 'core', $this->owner);
        $this->fields()->setField($task, $local->getId(), 'north', $this->owner);

        $this->moveTo($task, $target);

        self::assertSame(['tenant Team:core'], $this->stored($task), 'the shared value stays; a board value goes to a board field only');
        self::assertSame(['Region:north'], $this->droppedHistory($task));
        self::assertTrue($this->fields()->hasValues($team));
    }

    public function testSubtasksFollowTheSameRule(): void
    {
        $source = $this->board('Source', tenantKey: 'acme');
        $target = $this->board('Target', tenantKey: 'globex');
        $task   = $this->task($source, 'Parent');
        $child  = $this->task($source, 'Child', 0, $task);
        $grand  = $this->task($source, 'Grandchild', 0, $child);
        $team   = $this->field(null, 'acme', 'Team');
        $margin = $this->field(null, 'acme', 'Margin');
        $this->field(null, 'globex', 'Team');
        foreach ([$task, $child, $grand] as $node) {
            $this->fields()->setField($node, $team->getId(), $node->getTitle(), $this->owner);
            $this->fields()->setField($node, $margin->getId(), 'm', $this->owner);
        }
        $this->clear();

        $this->moveTo($this->reload($task), $target);

        foreach ([$task, $child, $grand] as $node) {
            self::assertSame(['tenant Team:' . $node->getTitle()], $this->stored($node));
            self::assertSame(['Margin:'], $this->droppedHistory($node));
        }
        self::assertFalse($this->fields()->hasValues($team));
    }

    /** One value per field: the old board's own field first; the shared one of the same name takes the next field or is dropped. */
    public function testTwoValuesOfOneNameNeverShareAField(): void
    {
        $source = $this->board('Source', tenantKey: 'acme');
        $target = $this->board('Target', tenantKey: 'globex');
        $task   = $this->task($source, 'T');
        foreach (['Team', 'Region'] as $name) {
            $this->fields()->setField($task, $this->field(null, 'acme', $name)->getId(), 'shared', $this->owner);
            $this->fields()->setField($task, $this->field($source, 'acme', $name)->getId(), 'own', $this->owner);
            $this->field($target, 'globex', $name);
        }
        $this->field(null, 'globex', 'Team');

        $this->moveTo($task, $target);

        self::assertSame(['board Region:own', 'board Team:own', 'tenant Team:shared'], $this->stored($task));
        self::assertSame(['Region:'], $this->droppedHistory($task));
    }

    public function testThereAndBackKeepsOneRowPerField(): void
    {
        $source = $this->board('Source', tenantKey: 'acme');
        $target = $this->board('Target', tenantKey: 'globex');
        $task   = $this->task($source, 'T');
        $team   = $this->field(null, 'acme', 'Team');
        $margin = $this->field(null, 'acme', 'Margin');
        $theirs = $this->field(null, 'globex', 'Team');
        // As a version before 3.35.0 left it: the task on the other tenant's board, with the first tenant's values.
        $this->moveTo($task, $target);
        $this->leave($task, $team, 'old');
        $this->leave($task, $margin, 'kept');
        $this->fields()->setField($this->reload($task), $theirs->getId(), 'new', $this->owner);

        $this->moveTo($this->reload($task), $source);

        self::assertSame(['tenant Margin:kept', 'tenant Team:new'], $this->stored($task), 'the value people saw last wins, on the row already there');
        self::assertSame(['Team:old>new'], $this->history($task, 'old'));

        $this->moveTo($this->reload($task), $target);
        $this->moveTo($this->reload($task), $source);
        self::assertSame(['tenant Team:new'], $this->stored($task));
        self::assertSame(['Margin:'], $this->droppedHistory($task));
    }

    /** A value of a third tenant is neither carried nor told to the new one. */
    public function testAValueOfNeitherBoardIsLeftUnread(): void
    {
        $source = $this->board('Source', tenantKey: 'acme');
        $target = $this->board('Target', tenantKey: 'globex');
        $task   = $this->task($source, 'T');
        $this->leave($task, $this->field(null, 'initech', 'Team'), 'third');
        $this->field(null, 'globex', 'Team');

        $this->moveTo($this->reload($task), $target);

        self::assertSame(['tenant Team:third'], $this->stored($task));
        self::assertSame([], $this->fields()->valuesOf([$task->getId()]));
        self::assertSame([], $this->droppedHistory($task));
    }

    public function testAMoveToTheSameBoardChangesNothing(): void
    {
        $board = $this->board('Source', tenantKey: 'acme');
        $task  = $this->task($board, 'T');
        $this->fields()->setField($task, $this->field($board, 'acme', 'Team')->getId(), 'core', $this->owner);

        self::assertSame([], $this->fields()->followBoardMove($task, $board, $this->owner));
        $this->em->flush();
        self::assertSame(['board Team:core'], $this->stored($task));
    }

    /** The history row of a dropped value names the field, not the value: a reader of the new board never sees it. */
    public function testAReaderOfTheNewBoardSeesNoDroppedValue(): void
    {
        $ana    = $this->user('ana@example.com');
        $source = $this->board('Source', tenantKey: 'acme');
        $target = $this->board('Target', creator: $ana, tenantKey: 'globex');
        $task   = $this->task($source, 'T');
        // Values as an import or a host writes them: no earlier history row.
        $this->leave($task, $this->field(null, 'acme', 'Budget'), 'dropped-shared');
        $this->leave($task, $this->field($source, 'acme', 'Contact'), 'dropped-own');
        $stage = $this->field(null, 'acme', 'Stage', CustomFieldType::Dropdown, ['dropped-option']);
        $this->leave($task, $stage, $stage->optionNamed('dropped-option')['id'] ?? '');

        $this->moveTo($this->reload($task), $target);

        self::assertSame([], $this->stored($task));
        $rows = $this->em->getRepository(TaskChangeHistory::class)->findBy(['task' => $task->getId(), 'changeType' => TaskChangeType::CustomField]);
        self::assertCount(3, $rows);
        foreach ($rows as $row) {
            self::assertSame([null, null], [$row->getOldValue(), $row->getNewValue()]);
        }
        self::assertSame(['Budget:', 'Contact:', 'Stage:'], $this->droppedHistory($task));

        $this->login($ana);
        foreach (['', '/panel'] as $suffix) {
            $this->client->request('GET', '/tools/task-board/task/' . $task->getId() . $suffix);
            self::assertResponseIsSuccessful();
            $html = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString('changed the field “Budget”: its value was not kept when the task moved to another board', $html);
            self::assertStringNotContainsString('dropped-', $html);
        }

        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($ana, 'main', $ana->getRoles()));
        $timeline = self::getContainer()->get('app.timeline_source');
        self::assertInstanceOf(TaskTimelineSource::class, $timeline);
        $events = $timeline->page(new TimelineSubject(TaskTimelineSource::SUBJECT_TASK, $task->getId()), new TimelineCriteria(kinds: ['task.custom_field']), null, 50);
        self::assertCount(3, $events);
        foreach ($events as $event) {
            self::assertSame(['custom_field' => ['from' => null, 'to' => null]], $event->changes);
        }
    }

    #[DataProvider('tenants')]
    public function testReadersIgnoreAValueAnEarlierMoveLeft(?string $here, ?string $there): void
    {
        $board  = $this->board('Here', tenantKey: $here);
        $other  = $this->board('There', tenantKey: $there);
        $task   = $this->task($board, 'T');
        $mine   = $this->field(null, $here, 'Team');
        $own    = $this->field($board, $here, 'Contact');
        $shared = $this->field(null, $there, 'Team');
        $theirs = $this->field($other, $there, 'Contact');
        $this->fields()->setField($task, $mine->getId(), 'visible team', $this->owner);
        $this->fields()->setField($task, $own->getId(), 'visible contact', $this->owner);
        $this->leave($task, $shared, 'leftover team');
        $this->leave($task, $theirs, 'leftover contact');

        $values = $this->fields()->valuesOf([$task->getId()])[$task->getId()] ?? [];
        self::assertSame(['visible team', 'visible contact'], array_map($this->fields()->display(...), $values));
        self::assertSame([true, true, false, false], array_map($this->fields()->hasValues(...), [$mine, $own, $shared, $theirs]));

        // The header search and SearchKit's task group.
        self::assertSame(['T'], $this->textMatches('visible'));
        self::assertSame([], $this->textMatches('leftover'));

        // The Task API's `custom_fields` filter over boards of both tenants.
        self::assertSame(['T'], $this->filtered($mine, CustomFieldOperator::IsSet));
        self::assertSame(['T'], $this->filtered($own, CustomFieldOperator::Equals, ['visible contact']));
        foreach ([$shared, $theirs] as $field) {
            self::assertSame([], $this->filtered($field, CustomFieldOperator::IsSet));
            self::assertSame(['T'], $this->filtered($field, CustomFieldOperator::IsNotSet));
        }
        self::assertSame([], $this->filtered($shared, CustomFieldOperator::Equals, ['leftover team']));
    }

    /** An access request and an erasure still reach a value no reader shows. */
    public function testThePersonalDataToolsStillReachIt(): void
    {
        $board = $this->board('Here', tenantKey: 'acme');
        $task  = $this->task($board, 'T');
        $this->fields()->setField($task, $this->field(null, 'acme', 'Team')->getId(), 'visible', $this->owner);
        $this->leave($task, $this->field(null, 'globex', 'Team'), 'leftover');
        $personal = self::getContainer()->get(TaskCustomFieldPersonalData::class);
        self::assertInstanceOf(TaskCustomFieldPersonalData::class, $personal);

        self::assertSame(['leftover'], array_column(iterator_to_array($personal->exportByValue('leftover', null), false), 'value'));
        $all = array_column(iterator_to_array($personal->exportBoard($board), false), 'value');
        sort($all);
        self::assertSame(['leftover', 'visible'], $all);
        self::assertSame(1, $personal->eraseByValue('leftover', $board));
        self::assertSame(['tenant Team:visible'], $this->stored($task));
    }

    /** @param list<string> $options */
    private function field(?TaskBoard $board, ?string $tenant, string $name, CustomFieldType $type = CustomFieldType::Text, array $options = []): TaskCustomField
    {
        return $this->fields()->define($this->owner, $board, $tenant, $name, $type, array_map(static fn (string $option): array => ['name' => $option], $options));
    }

    /** The row a move of an earlier version left: written past the manager, which refuses a field of another board. */
    private function leave(Task $task, TaskCustomField $field, string $text): void
    {
        $value = new TaskCustomFieldValue($this->reload($task), $this->em->find(TaskCustomField::class, $field->getId()) ?? $field);
        $value->change($text, null);
        $this->em->persist($value);
        $this->em->flush();
    }

    private function moveTo(Task $task, TaskBoard $target): void
    {
        $target = $this->em->find(TaskBoard::class, $target->getId());
        self::assertInstanceOf(TaskBoard::class, $target);
        $this->mover()->move($task, $target, [], $this->planner()->plan($task, $target)->fingerprint, $this->owner);
        $this->clear();
    }

    /**
     * Every row of the task, whatever its field's board.
     *
     * @return list<string>
     */
    private function stored(Task $task): array
    {
        $rows = array_map(fn (TaskCustomFieldValue $value): string => ($value->getField()->getBoardId() !== null ? 'board ' : 'tenant ') . $value->getField()->getName() . ':' . $this->fields()->display($value), $this->em->getRepository(TaskCustomFieldValue::class)->findBy(['task' => $task->getId()]));
        sort($rows);

        return $rows;
    }

    /** @return list<string> */
    private function droppedHistory(Task $task): array
    {
        $rows = array_map(self::spelled(...), $this->em->getRepository(TaskChangeHistory::class)->findBy(['task' => $task->getId(), 'changeType' => TaskChangeType::CustomField, 'newValue' => null]));
        sort($rows);

        return $rows;
    }

    /** @return list<string> */
    private function history(Task $task, string $before): array
    {
        return array_map(static fn (TaskChangeHistory $row): string => self::spelled($row) . '>' . $row->getNewValue(), $this->em->getRepository(TaskChangeHistory::class)->findBy(['task' => $task->getId(), 'changeType' => TaskChangeType::CustomField, 'oldValue' => $before]));
    }

    /** The field's name (the context is `field:<id> <name>`) and the value before. */
    private static function spelled(TaskChangeHistory $row): string
    {
        return explode(' ', (string) $row->getContext(), 2)[1] . ':' . $row->getOldValue();
    }

    /** @return list<string> */
    private function textMatches(string $text): array
    {
        $qb = $this->em->createQueryBuilder()->select('t.title')->from(Task::class, 't');
        (new TaskTextMatch(customFields: true))->apply($qb, $text);

        return array_map(strval(...), $qb->getQuery()->getSingleColumnResult());
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function filtered(TaskCustomField $field, CustomFieldOperator $operator, array $values = []): array
    {
        $qb = $this->em->createQueryBuilder()->select('t.title')->from(Task::class, 't');
        $this->fields()->filter($qb, 't', [new TaskCustomFieldCondition($field->getId(), $operator, $values)], [$field->getId() => $field]);

        return array_map(strval(...), $qb->getQuery()->getSingleColumnResult());
    }

    private function fields(): TaskCustomFieldManager
    {
        $service = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $service);

        return $service;
    }
}
