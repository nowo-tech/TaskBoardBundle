<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Transition;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Exception\TaskChangedException;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldForm;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldRefusedException;
use Nowo\TaskBoardBundle\Port\Internal\TaskMentionCandidatesResolverInterface;
use Nowo\TaskBoardBundle\Service\TaskCommentManager;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransitionDecision;

use function array_keys;
use function array_values;
use function count;
use function in_array;
use function is_string;
use function str_contains;

/**
 * Since 3.27.0 (Beacon minor B): the fields a column transition requires, as the bundle uses them. It asks the host's
 * {@see ColumnTransitionRequirementsInterface}, keeps only what the task's board shows (the reason, and custom fields
 * of the board or its tenant: a field id of another board is never asked for nor named), finds the empty ones, and
 * writes what the caller sent (custom field values through `TaskCustomFieldManager::setField()`, the reason as a
 * comment through `TaskCommentManager::add()`, with its mentions, as any comment). Stateless.
 *
 * @internal used by the bundle's task writes and requirement reads
 */
final readonly class TransitionFields
{
    /** The reason's label when the host gave none (the APIs' `name`; the pages translate it). */
    public const REASON_LABEL = 'Reason';

    public function __construct(
        private ColumnTransitionRequirementsInterface $requirements,
        private TaskCustomFieldManager $fields,
        private TaskCommentManager $comments,
        private TaskMentionCandidatesResolverInterface $mentions,
    ) {
    }

    /**
     * The fields `$transition` requires that the board shows, once each, with their labels and types.
     *
     * @return list<TransitionField>
     */
    public function required(ColumnTransition $transition, TaskBoard $board): array
    {
        $asked = $this->requirements->requiredFieldsFor($transition);

        return $asked === [] ? [] : $this->visible($asked, $board);
    }

    /**
     * `$fields` as the board shows them, once each: the reason, and the custom fields of the board or its tenant with
     * their labels, types and options. Any other field id (another board's, another tenant's, unknown) is dropped, so
     * neither the requirements nor a policy's {@see ColumnTransitionDecision::fieldsRequired()}
     * ever name a field the actor does not see on the board.
     *
     * @param list<TransitionField> $fields
     *
     * @return list<TransitionField>
     */
    public function visible(array $fields, TaskBoard $board): array
    {
        $definitions = [];
        foreach ($this->fields->fieldsFor($board) as $definition) {
            $definitions[$definition->getId()] = $definition;
        }
        $visible = [];
        foreach ($fields as $field) {
            if ($field->kind === TransitionFieldKind::Reason) {
                $visible[TransitionField::REASON_KEY] ??= new TransitionField(TransitionFieldKind::Reason, TransitionField::REASON_KEY, $field->label !== '' ? $field->label : self::REASON_LABEL);

                continue;
            }
            $definition = $definitions[$field->id] ?? null;
            if ($definition !== null) {
                $options = [];
                foreach ($definition->getOptions() as $option) {
                    $options[] = ['id' => $option['id'], 'name' => $option['name']];
                }
                $visible['cf:' . $field->id] ??= new TransitionField(TransitionFieldKind::CustomField, $field->id, $field->label !== '' ? $field->label : $definition->getName(), $definition->getType()->value, $options);
            }
        }

        return array_values($visible);
    }

    /**
     * The fields of `$required` that are empty: the reason when `$input` has none; a custom field when `$input` sends
     * no value and the task holds none (always, for a task being created). With `$locked` the task's values are read
     * under locks ({@see TaskCustomFieldManager::lockedFilledFieldIds()}; the caller holds the task's row lock).
     *
     * @param list<TransitionField> $required
     *
     * @return list<TransitionField>
     */
    public function missing(array $required, TransitionInput $input, ?Task $task, bool $locked): array
    {
        $wanted = [];
        $empty  = [];
        foreach ($required as $field) {
            if ($field->kind === TransitionFieldKind::Reason) {
                if ($input->reasonText() === null) {
                    $empty[] = $field;
                }
            } elseif (!$input->hasValue($field->id)) {
                $wanted[$field->id] = $field;
            }
        }
        if ($wanted !== [] && $task instanceof Task) {
            $filled = $locked ? $this->fields->lockedFilledFieldIds($task, array_keys($wanted)) : $this->storedFieldIds($task);
            foreach (array_keys($wanted) as $fieldId) {
                if (in_array($fieldId, $filled, true)) {
                    unset($wanted[$fieldId]);
                }
            }
        }

        return [...$empty, ...array_values($wanted)];
    }

    /**
     * Since 3.27.0 (audit ZQC M1): what `$input` may write for a transition that requires `$required` (from
     * {@see self::required()}, under the write's locks): a value for each custom field it names, never for another field
     * (a token that changes statuses must not set or clear any field of the board through `transition`), never an empty
     * value (that would clear a field the task holds), at most {@see TransitionInput::MAX_FIELDS} of them. A reason is
     * always taken (it is a comment by the actor, and a policy may ask for one). Nothing is written when it refuses.
     *
     * @param list<TransitionField> $required
     *
     * @throws TaskCustomFieldRefusedException `not_allowed`
     */
    public function assertWritable(array $required, TransitionInput $input): void
    {
        $allowed = [];
        foreach ($required as $field) {
            if ($field->kind === TransitionFieldKind::CustomField) {
                $allowed[$field->id] = true;
            }
        }
        if (count($input->customFields) > TransitionInput::MAX_FIELDS) {
            throw new TaskCustomFieldRefusedException(TaskCustomFieldRefusedException::NOT_ALLOWED);
        }
        foreach (array_keys($input->customFields) as $fieldId) {
            if (!isset($allowed[(string) $fieldId]) || !$input->hasValue((string) $fieldId)) {
                throw new TaskCustomFieldRefusedException(TaskCustomFieldRefusedException::NOT_ALLOWED);
            }
        }
    }

    /**
     * Writes what `$input` sends, once {@see self::assertWritable()} took it for `$required` (the fields the transition
     * requires, asked under the write's locks): each custom field value, then the reason as a comment by `$actor` (its
     * "@Name" mentions of the task's candidates are mentions, as in the comment box). Inside the caller's transaction.
     *
     * @param list<TransitionField> $required
     *
     * @throws TaskCustomFieldRefusedException `not_allowed` (see assertWritable()), or a value the field does not take
     * @throws TaskChangedException since 3.27.0 (audit ZQC L3-b), a value of `$input->expected` someone changed meanwhile
     *
     * @return string|null the reason written, trimmed
     */
    public function write(Task $task, TransitionInput $input, object $actor, array $required = []): ?string
    {
        $this->assertWritable($required, $input);
        foreach ($input->customFields as $fieldId => $value) {
            $expected = $input->expected[(string) $fieldId] ?? null;
            if ($expected === null) {
                // @igor-ignore - A write of the task's value through the stateless field service, not a change of its state.
                $this->fields->setField($task, (string) $fieldId, $value, $actor);

                continue;
            }
            // Since 3.27.0 (audit ZQC L3-b): only while the stored value is still the one the caller's form showed.
            // @igor-ignore - A write of the task's value through the stateless field service, not a change of its state.
            $this->fields->setFieldUnlessChanged($task, (string) $fieldId, $value, $actor, static fn (?TaskCustomFieldValue $current): bool => TaskCustomFieldForm::spelledStored($current) === $expected);
        }
        $reason = $input->reasonText();
        if ($reason !== null) {
            $mentioned = [];
            foreach ($this->mentions->candidates($task) as $candidate) {
                if (str_contains($reason, '@' . $candidate->label)) {
                    $mentioned[] = $candidate->id;
                }
            }
            // @igor-ignore - A new comment through the stateless comment service, not a change of its state.
            $this->comments->add($task, $actor, $reason, $mentioned);
        }

        return $reason;
    }

    /**
     * @return list<string>
     */
    private function storedFieldIds(Task $task): array
    {
        $ids = [];
        foreach ($this->fields->valuesOf([$task->getId()])[$task->getId()] ?? [] as $value) {
            // Since 3.27.0 (audit ZQC): a blank stored text is empty, as the locked check reads it.
            $text = $value->getTextValue();
            if ($value->getNumberValue() !== null || (is_string($text) && !TransitionInput::isBlank($text))) {
                $ids[] = $value->getField()->getId();
            }
        }

        return $ids;
    }
}
