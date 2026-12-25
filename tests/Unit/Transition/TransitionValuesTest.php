<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Transition;

use Nowo\TaskBoardBundle\Api\TaskApiInput;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\TaskApiTransitionInput;
use Nowo\TaskBoardBundle\ClientApi\TaskClientApiException;
use Nowo\TaskBoardBundle\ClientApi\TaskClientInput;
use Nowo\TaskBoardBundle\Exception\ColumnTransitionRefusedException;
use Nowo\TaskBoardBundle\Transition\NoColumnTransitionRequirements;
use Nowo\TaskBoardBundle\Transition\TransitionCheck;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Transition\TransitionFieldKind;
use Nowo\TaskBoardBundle\Transition\TransitionInput;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function array_combine;
use function array_fill;
use function array_map;
use function range;
use function str_repeat;

/**
 * Since 3.27.0 (Beacon minor B): the values of a column transition's required fields and how both APIs read the
 * `transition` object of a write.
 */
final class TransitionValuesTest extends TestCase
{
    public function testTheFieldsAndTheCheckAsTheApisAnswerThem(): void
    {
        $reason   = TransitionField::reason('Reason');
        $dropdown = new TransitionField(TransitionFieldKind::CustomField, 'f1', 'Severity', 'dropdown', [['id' => 'o1', 'name' => 'High']]);
        $text     = new TransitionField(TransitionFieldKind::CustomField, 'f2', 'Cause', 'text', [['id' => 'x', 'name' => 'never shown']]);

        self::assertSame(['kind' => 'reason', 'id' => 'reason', 'name' => 'Reason', 'type' => null], $reason->toArray(true));
        self::assertSame(['kind' => 'custom_field', 'id' => 'f1', 'name' => 'Severity', 'type' => 'dropdown'], $dropdown->toArray());
        self::assertSame(['kind' => 'custom_field', 'id' => 'f1', 'name' => 'Severity', 'type' => 'dropdown', 'options' => [['id' => 'o1', 'name' => 'High']]], $dropdown->toArray(true));
        self::assertSame(['kind' => 'custom_field', 'id' => 'f2', 'name' => 'Cause', 'type' => 'text'], $text->toArray(true), 'options for a dropdown only');
        self::assertSame(['kind' => 'custom_field', 'id' => 'f3', 'name' => '', 'type' => null], TransitionField::customField('f3')->toArray());

        $ready = new TransitionCheck([$reason], [], ColumnTransitionDecision::allow());
        self::assertTrue($ready->isReady());
        self::assertSame(['required' => [$reason->toArray()], 'missing' => [], 'allowed' => true, 'code' => null], $ready->toArray());

        $full = new TransitionCheck([$dropdown], [$dropdown], ColumnTransitionDecision::wipLimit('Full', 3));
        self::assertFalse($full->isReady());
        self::assertSame(['required' => [$dropdown->toArray(true)], 'missing' => [$dropdown->toArray(true)], 'allowed' => false, 'code' => 'WIP_LIMIT'], $full->toArray(true));
        self::assertFalse((new TransitionCheck([$reason], [$reason], ColumnTransitionDecision::allow()))->isReady());

        $transition = (new ReflectionClass(ColumnTransition::class))->newInstanceWithoutConstructor();
        $wip        = new ColumnTransitionRefusedException($transition, ColumnTransitionDecision::wipLimit('Full', 3));
        self::assertSame([true, []], [$wip->isWipLimit(), $wip->missingFields()]);
        $fields = new ColumnTransitionRefusedException($transition, ColumnTransitionDecision::fieldsRequired([$reason], 'Fill'));
        self::assertSame([false, [$reason]], [$fields->isWipLimit(), $fields->missingFields()]);

        self::assertSame([], (new NoColumnTransitionRequirements())->requiredFieldsFor((new ReflectionClass(ColumnTransition::class))->newInstanceWithoutConstructor()));
    }

    public function testTheInputTrimsTheReasonAndKnowsWhichValuesWereSent(): void
    {
        self::assertTrue(TransitionInput::none()->isEmpty());
        self::assertNull(TransitionInput::none()->reasonText());
        self::assertTrue((new TransitionInput('   '))->isEmpty());

        $input = new TransitionInput('  Ready  ', ['a' => ' ', 'b' => 0, 'c' => 'x', 'd' => null]);
        self::assertSame('Ready', $input->reasonText());
        self::assertFalse($input->isEmpty());
        self::assertSame([false, true, true, false, false], [$input->hasValue('a'), $input->hasValue('b'), $input->hasValue('c'), $input->hasValue('d'), $input->hasValue('e')]);
        self::assertFalse((new TransitionInput(null, ['a' => null]))->isEmpty());
    }

    public function testBlankIsReadWithUnicodeWhiteSpaceAsTheLockedCheckReadsIt(): void
    {
        // Audit ZQC: a no-break space, an ideographic space, a zero-width space and a byte order mark are blank too.
        $input = new TransitionInput("\u{00A0}Ready\u{3000}", ['a' => "\u{00A0}\u{2003}", 'b' => "\u{200B}\u{FEFF}", 'c' => "\u{00A0}x"]);
        self::assertSame('Ready', $input->reasonText());
        self::assertSame([false, false, true], [$input->hasValue('a'), $input->hasValue('b'), $input->hasValue('c')]);
        self::assertNull((new TransitionInput("\u{3000}\t\n"))->reasonText());
        self::assertTrue(TransitionInput::isBlank("\u{00A0} \u{200B}"));
        self::assertFalse(TransitionInput::isBlank(' x '));
        // Not UTF-8: the ASCII trim.
        self::assertSame("\xFF", TransitionInput::trim(" \xFF "));
    }

    public function testTheTaskApiReadsTheTransitionObject(): void
    {
        self::assertTrue(TaskApiTransitionInput::read(new TaskApiInput([]))->isEmpty());
        self::assertTrue(TaskApiTransitionInput::read(new TaskApiInput(['transition' => null]))->isEmpty());
        self::assertTrue(TaskApiTransitionInput::read(new TaskApiInput(['transition' => []]))->isEmpty());

        $input = TaskApiTransitionInput::read(new TaskApiInput(['transition' => ['reason' => 'Ready', 'custom_fields' => [['id' => 'f1', 'value' => 'Cache'], ['id' => 'f2', 'value' => 3], ['id' => 'f3', 'value' => 1.5], ['id' => 'f4']]]]));
        self::assertSame('Ready', $input->reason);
        self::assertSame(['f1' => 'Cache', 'f2' => 3, 'f3' => 1.5, 'f4' => null], $input->customFields);
        self::assertSame(str_repeat('x', 1000), TaskApiTransitionInput::read(new TaskApiInput(['transition' => ['reason' => str_repeat('x', 1000)]]))->reason);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function badTaskApiTransitions(): iterable
    {
        yield 'a string' => ['ready'];
        yield 'a list' => [['ready']];
        yield 'an unknown key' => [['reason' => 'x', 'other' => 1]];
        yield 'a reason that is no string' => [['reason' => 5]];
        yield 'a reason too long' => [['reason' => str_repeat('x', 1001)]];
        yield 'fields that are no list' => [['custom_fields' => ['f1' => 'x']]];
        yield 'fields that are a string' => [['custom_fields' => 'x']];
        yield 'a field that is no object' => [['custom_fields' => ['x']]];
        yield 'a field without id' => [['custom_fields' => [['value' => 'x']]]];
        yield 'a field with an empty id' => [['custom_fields' => [['id' => '', 'value' => 'x']]]];
        yield 'a field with another key' => [['custom_fields' => [['id' => 'f1', 'value' => 'x', 'name' => 'y']]]];
        yield 'a field value that is a list' => [['custom_fields' => [['id' => 'f1', 'value' => ['x']]]]];
        yield 'a field value that is a boolean' => [['custom_fields' => [['id' => 'f1', 'value' => true]]]];
        yield 'more fields than any board needs' => [['custom_fields' => array_fill(0, TransitionInput::MAX_FIELDS + 1, ['id' => 'f1', 'value' => 'x'])]];
    }

    #[DataProvider('badTaskApiTransitions')]
    public function testTheTaskApiRefusesAnyOtherShape(mixed $transition): void
    {
        try {
            TaskApiTransitionInput::read(new TaskApiInput(['transition' => $transition]));
            self::fail('INPUT_002 expected');
        } catch (TaskApiRefusal $refusal) {
            self::assertSame([400, 'INPUT_002', 'Invalid transition'], [$refusal->status, $refusal->ecode, $refusal->getMessage()]);
        }
    }

    public function testTheClientApiReadsTheTransitionObject(): void
    {
        self::assertTrue(TaskClientInput::transition([])->isEmpty());
        self::assertTrue(TaskClientInput::transition(['transition' => null])->isEmpty());
        self::assertTrue(TaskClientInput::transition(['transition' => []])->isEmpty());

        $input = TaskClientInput::transition(['transition' => ['reason' => 'Ready', 'customFields' => ['f1' => 'Cache', 'f2' => 3, 'f3' => 1.5, 'f4' => null]]]);
        self::assertSame('Ready', $input->reason);
        self::assertSame(['f1' => 'Cache', 'f2' => 3, 'f3' => 1.5, 'f4' => null], $input->customFields);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function badClientTransitions(): iterable
    {
        yield 'a string' => ['ready'];
        yield 'a list' => [['ready']];
        yield 'an unknown key' => [['reason' => 'x', 'custom_fields' => []]];
        yield 'a reason that is no string' => [['reason' => 5]];
        yield 'a reason too long' => [['reason' => str_repeat('x', 1001)]];
        yield 'fields that are a list' => [['customFields' => ['x']]];
        yield 'fields that are a string' => [['customFields' => 'x']];
        yield 'a bad field id' => [['customFields' => ['not an id' => 'x']]];
        yield 'a value that is a list' => [['customFields' => ['f1' => ['x']]]];
        yield 'a value that is a boolean' => [['customFields' => ['f1' => false]]];
        yield 'more fields than any board needs' => [['customFields' => array_combine(array_map(static fn (int $i): string => 'f' . $i, range(0, TransitionInput::MAX_FIELDS)), array_fill(0, TransitionInput::MAX_FIELDS + 1, 'x'))]];
    }

    #[DataProvider('badClientTransitions')]
    public function testTheClientApiRefusesAnyOtherShape(mixed $transition): void
    {
        try {
            TaskClientInput::transition(['transition' => $transition]);
            self::fail('invalid_field expected');
        } catch (TaskClientApiException $refusal) {
            self::assertSame(['invalid_field', ['field' => 'transition']], [$refusal->error, $refusal->extra]);
        }
    }
}
