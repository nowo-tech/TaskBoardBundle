<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HostPorts;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskBoardAccessDeniedException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionPolicy;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedTransitionRequirements;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\Transition\TaskTransitionRequirementsInterface;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionVia;
use Nowo\TaskBoardBundle\ValueObject\UserRef;

use function array_column;

/**
 * Since 3.27.0 (Beacon minor B, Q-B-13): the port a DDD host asks what a move needs and moves with the fields, with the
 * access of TaskCommandsInterface (the edit right on the task, a column of its board, a board the actor may edit).
 */
final class TaskTransitionRequirementsPortTest extends FunctionalTestCase
{
    private TaskTransitionRequirementsInterface $port;

    private TaskBoard $board;

    private string $causeId;

    protected function setUp(): void
    {
        self::$taskBoardConfig               = ['column_transition_policy' => 'app.transition_policy', 'column_transition_requirements' => 'app.transition_requirements'];
        ScriptedTransitionPolicy::$asked     = [];
        ScriptedTransitionPolicy::$meanwhile = null;
        ScriptedTransitionPolicy::$limit     = 2;
        ScriptedTransitionRequirements::reset();
        parent::setUp();
        $port = self::getContainer()->get(TaskTransitionRequirementsInterface::class);
        self::assertInstanceOf(TaskTransitionRequirementsInterface::class, $port);
        $this->port  = $port;
        $this->board = $this->board('Flow', ['To do', 'Review', 'Limited']);
        $fields      = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        $this->causeId                          = $fields->define($this->owner, $this->board, null, 'Root cause', CustomFieldType::Text)->getId();
        ScriptedTransitionRequirements::$fields = ['Review' => [TransitionField::reason(), TransitionField::customField($this->causeId)]];
    }

    protected function tearDown(): void
    {
        ScriptedTransitionRequirements::reset();
        parent::tearDown();
    }

    public function testItAnswersWhatAMoveAndACreateNeedAndMovesWithTheFields(): void
    {
        $task   = $this->task($this->board, 'Fix');
        $review = $this->column('Review')->getId();

        $check = $this->port->requiredFieldsFor($this->ref($this->owner), $task->getId(), $review);
        self::assertSame(['reason', $this->causeId], array_column($check->toArray()['missing'], 'id'));
        self::assertSame('Root cause', $check->toArray()['required'][1]['name']);
        self::assertFalse($check->isReady());
        self::assertSame(ColumnTransitionVia::WEB, ScriptedTransitionPolicy::$asked[0]->via->channel);

        $create = $this->port->requiredFieldsForCreate($this->ref($this->owner), $this->board->getId(), $review, ['a', 'b'], ColumnTransitionVia::MCP);
        self::assertSame(['reason', $this->causeId], array_column($create->toArray()['required'], 'id'));
        self::assertSame([ColumnTransitionVia::MCP, ColumnTransitionVia::OP_CREATE, ['a', 'b']], [ScriptedTransitionPolicy::$asked[1]->via->channel, ScriptedTransitionPolicy::$asked[1]->via->operation, ScriptedTransitionPolicy::$asked[1]->tags]);

        try {
            $this->port->moveTask($this->ref($this->owner), $task->getId(), $review, 0, TransitionInput::none());
            self::fail('Fields required expected');
        } catch (ColumnTransitionRefusedException $refused) {
            self::assertTrue($refused->decision->requiresFields());
        }

        $view = $this->port->moveTask($this->ref($this->owner), $task->getId(), $review, -3, new TransitionInput('Ready', [$this->causeId => 'Cache']), 1);
        self::assertSame($review, $view->columnId);
        self::assertSame(1, $this->em->getRepository(TaskComment::class)->count([]));
    }

    public function testItRefusesWhatTheActorMayNotReachAndAColumnOfAnotherBoard(): void
    {
        $task    = $this->task($this->board, 'Fix');
        $review  = $this->column('Review')->getId();
        $other   = $this->board('Other', ['Elsewhere']);
        $foreign = $other->getColumns()->first();
        self::assertInstanceOf(BoardColumn::class, $foreign);
        $stranger = $this->ref($this->user('stranger@example.com'));

        foreach ([
            'a stranger asks a move'   => fn (): mixed => $this->port->requiredFieldsFor($stranger, $task->getId(), $review),
            'a stranger asks a create' => fn (): mixed => $this->port->requiredFieldsForCreate($stranger, $this->board->getId(), $review),
            'a stranger moves'         => fn (): mixed => $this->port->moveTask($stranger, $task->getId(), $review, 0, new TransitionInput('Ready', [$this->causeId => 'x'])),
            'another board\'s column'  => fn (): mixed => $this->port->requiredFieldsFor($this->ref($this->owner), $task->getId(), $foreign->getId()),
            'a create in it'           => fn (): mixed => $this->port->requiredFieldsForCreate($this->ref($this->owner), $this->board->getId(), $foreign->getId()),
            'a move into it'           => fn (): mixed => $this->port->moveTask($this->ref($this->owner), $task->getId(), $foreign->getId(), 0, TransitionInput::none()),
            'an unknown task'          => fn (): mixed => $this->port->requiredFieldsFor($this->ref($this->owner), 'missing', $review),
        ] as $case => $call) {
            try {
                $call();
                self::fail('Refused expected: ' . $case);
            } catch (TaskBoardAccessDeniedException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame(0, $this->em->getRepository(TaskComment::class)->count([]));
    }

    private function column(string $name): BoardColumn
    {
        foreach ($this->board->getColumns() as $column) {
            if ($column->getName() === $name) {
                return $column;
            }
        }
        self::fail('No column ' . $name);
    }

    private function ref(AppUser $user): UserRef
    {
        return UserRef::ofId((string) $user->getId());
    }
}
