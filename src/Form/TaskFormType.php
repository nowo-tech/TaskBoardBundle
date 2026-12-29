<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Nowo\TagInputBundle\Form\TagType;
use Nowo\TaskBoardBundle\DependencyInjection\TaskBoardExtension;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldForm;
use Nowo\TaskBoardBundle\Form\DataTransformer\MinutesToDurationTransformer;
use Nowo\TaskBoardBundle\Form\DataTransformer\TagsToStringTransformer;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Validation\TaskConstraints;
use Nowo\TiptapEditorBundle\Form\TiptapEditorType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

use function array_keys;
use function array_map;
use function class_exists;
use function is_int;
use function is_string;
use function number_format;
use function rtrim;

/**
 * @extends AbstractType<TaskFormData>
 */
#[FormKitConfig('task_board')]
final class TaskFormType extends AbstractType
{
    use FormOptionsTrait;
    /** Since 3.27.0: the unmapped reason field of the add task dialog when the start column requires one. */
    public const TRANSITION_REASON = 'transitionReason';
    /** Since 1.15: the longest title (task_board_tasks.title is VARCHAR(255)). */
    public const TITLE_MAX = TaskConstraints::TITLE_MAX;

    /** Since 1.14: a task colour is #rrggbb (the column holds 7 characters). */
    public const COLOR_PATTERN = TaskConstraints::TASK_COLOR_PATTERN;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, string> $columnChoices */
        $columnChoices = $options['column_choices'];
        $compact       = (bool) $options['compact'];

        if ($compact && (bool) $options['multi_line']) {
            // Since 3.11.0 (Beacon 2026-12-01): the quick add of a column, one task per line.
            $this->addWithDefaults($builder, 'title', TextareaType::class, [
                'empty_data'  => '',
                'label'       => 'task_board.form.task.title',
                'constraints' => TaskConstraints::quickAddTitles(),
                // Since 3.11.1 (audit ZGN-I5): the raw text is bounded in the browser too.
                'attr' => ['rows' => 1, 'maxlength' => TaskConstraints::QUICK_ADD_MAX_LENGTH],
            ]);
        } elseif ((bool) $options['wrap_title']) {
            // Since 3.19.1 (TB-NARROW): the task page's title wraps (a one-row textarea that grows); a line break is a space.
            $this->addWithDefaults($builder, 'title', TextareaType::class, [
                'empty_data'  => '',
                'label'       => 'task_board.form.task.title',
                'constraints' => TaskConstraints::taskTitle(),
                'attr'        => ['rows' => 1, 'maxlength' => self::TITLE_MAX],
            ]);
            $builder->get('title')->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
                $value = $event->getData();
                if (is_string($value)) {
                    $event->setData(trim(preg_replace('/\s*\R\s*/u', ' ', $value) ?? $value));
                }
            });
        } else {
            $this->addText($builder, 'title', [
                // Since 1.21: an empty or missing title is a NotBlank error, not a TypeError on the DTO (string).
                'empty_data'  => '',
                'label'       => 'task_board.form.task.title',
                'constraints' => TaskConstraints::taskTitle(),
                'attr'        => ['maxlength' => self::TITLE_MAX],
            ]);
        }

        if (!$compact) {
            if ((bool) $options['rich_description']) {
                $this->addWithDefaults($builder, 'description', TiptapEditorType::class, [
                    'label'    => 'task_board.form.task.description',
                    'required' => false,
                    'config'   => TaskBoardExtension::TIPTAP_TASK_PROFILE,
                    // Since 3.33.0 (TB-HEADER-FORM): `description_rows` rows of 1.5em (null: 220px, as before).
                    'min_height'         => self::descriptionMinHeight($options['description_rows']),
                    'placeholder'        => 'task_board.task.description_placeholder',
                    'translation_domain' => 'NowoTaskBoardBundle',
                ]);
            } else {
                // nowo-tech/tiptap-editor-bundle is optional (composer "suggest"): plain textarea fallback.
                $this->addWithDefaults($builder, 'description', TextareaType::class, [
                    'label'    => 'task_board.form.task.description',
                    'required' => false,
                    'attr'     => ['rows' => $options['description_rows'] ?? 8],
                ]);
            }
            $this->addWithDefaults($builder, 'priority', EnumType::class, [
                'class' => TaskPriority::class,
                'label' => 'task_board.form.task.priority',
                // Since 1.21: a submission without the field keeps the default priority (no TypeError on the DTO).
                'empty_data' => TaskPriority::Normal->value,
            ]);
        }

        if ($compact) {
            $this->addWithDefaults($builder, 'columnId', HiddenType::class, []);
        } elseif ($columnChoices !== []) {
            $shown = (bool) $options['shown_column'];
            $this->addChoice($builder, 'columnId', [
                'label'    => 'task_board.form.task.column',
                'choices'  => $columnChoices,
                'required' => false,
            ] + ($shown ? ['error_bubbling' => false] : []));
            if ($shown) {
                // Since 2.2.1: the column the page was rendered with, so a stale page does not move the task back.
                $data = $options['data'] ?? null;
                $this->addWithDefaults($builder, 'columnIdShown', HiddenType::class, [
                    'mapped' => false,
                    'data'   => $data instanceof TaskFormData ? (string) $data->columnId : '',
                ]);
            }
        }

        // Since 3.11.0 (Beacon 2026-12-01): the add task dialog chooses a parent among the board's tasks (id => label:
        // two tasks may have the same title).
        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): `parent_remote` — the parent is searched as the user types (UiKit combobox on
        // the task_choices route): parentQuery is the text field, parentId the picked task's id (hidden). The controller
        // resolves and checks it (same board, active, editable); without JavaScript the typed text is resolved.
        if (!$compact && is_string($options['parent_remote'])) {
            $this->addWithDefaults($builder, 'parentId', HiddenType::class, ['required' => false]);
            $this->addWithDefaults($builder, 'parentQuery', TextType::class, [
                'mapped'   => false,
                'required' => false,
                'label'    => 'task_board.form.task.parent',
                'help'     => 'task_board.form.task.parent_remote_help',
                'attr'     => ['placeholder' => 'task_board.form.task.parent_remote_placeholder', 'autocomplete' => 'off', 'maxlength' => self::TITLE_MAX],
            ]);
        } elseif (!$compact && $options['parent_choices'] !== []) {
            /** @var array<string, string> $parents */
            $parents = $options['parent_choices'];
            $this->addChoice($builder, 'parentId', [
                'label'                     => 'task_board.form.task.parent',
                'help'                      => 'task_board.form.task.parent_help',
                'choices'                   => array_map(strval(...), array_keys($parents)),
                'choice_label'              => static fn (string $id): string => $parents[$id] ?? $id,
                'choice_translation_domain' => false,
                'required'                  => false,
                'placeholder'               => 'task_board.form.task.parent_none',
            ]);
        }

        if (!$compact) {
            // Since 1.20 a duration ("2 h 30 min", "90", "1.5h"), shown as one; the model keeps minutes.
            $this->addWithDefaults($builder, 'estimatedMinutes', TextType::class, [
                'label'           => 'task_board.form.task.estimate',
                'required'        => false,
                'invalid_message' => 'task_board.form.task.estimate_invalid',
                'attr'            => ['placeholder' => 'task_board.form.task.estimate_placeholder', 'inputmode' => 'text', 'autocomplete' => 'off'],
            ]);
            $builder->get('estimatedMinutes')->addModelTransformer(new MinutesToDurationTransformer());
            // Since 1.15: the start date (the Gantt bar starts there); after the due date is a form error.
            $this->addWithDefaults($builder, 'startAt', DateType::class, [
                'label'           => 'task_board.form.task.start',
                'required'        => false,
                'widget'          => 'single_text',
                'input'           => 'datetime_immutable',
                'invalid_message' => 'task_board.form.task.due_invalid',
                'constraints'     => [new Callback(static function (mixed $startAt, ExecutionContextInterface $context): void {
                    $form  = $context->getObject();
                    $dueAt = $form instanceof FormInterface ? $form->getParent()?->get('dueAt')->getData() : null;
                    if (TaskConstraints::startsAfterDue($startAt, $dueAt)) {
                        $context->buildViolation('task_board.form.task.start_after_due')
                            ->setTranslationDomain('NowoTaskBoardBundle')
                            ->addViolation();
                    }
                })],
            ]);
            $this->addWithDefaults($builder, 'dueAt', DateType::class, [
                'label'           => 'task_board.form.task.due',
                'required'        => false,
                'widget'          => 'single_text',
                'input'           => 'datetime_immutable',
                'invalid_message' => 'task_board.form.task.due_invalid',
            ]);
            if ((bool) $options['tag_input']) {
                $this->addWithDefaults($builder, 'tags', TagType::class, [
                    'label'              => 'task_board.form.task.tags',
                    'translation_domain' => 'NowoTaskBoardBundle',
                    'required'           => false,
                    'input_class'        => 'form-control',
                    'max_tags'           => 20,
                    'duplicates'         => false,
                ]);
            } else {
                // nowo-tech/tag-input-bundle is optional (composer "suggest"): comma-separated text fallback.
                $this->addWithDefaults($builder, 'tags', TextType::class, [
                    'label'    => 'task_board.form.task.tags',
                    'required' => false,
                ]);
                $builder->get('tags')->addModelTransformer(new TagsToStringTransformer());
            }

            // Since 1.14: the task colour. A native colour input cannot be empty, so the value lives in a hidden field
            // (empty = no colour) that the palette swatches and the unmapped custom colour input fill (picker controller).
            $this->addWithDefaults($builder, 'color', HiddenType::class, [
                'label'       => 'task_board.form.task.color',
                'required'    => false,
                'constraints' => TaskConstraints::taskColor(),
            ]);
            $this->addWithDefaults($builder, 'customColor', ColorType::class, [
                'label'    => 'task_board.form.task.custom_color',
                'mapped'   => false,
                'required' => false,
            ]);
        }

        // Since 2.31.0 (REQ-RUNTIME-003 rule 4): the content the edit form was built from; TaskManager::update() refuses a
        // save whose task no longer has it. Rendered by form_end() (no template change).
        if ((bool) $options['base_digest']) {
            $builder->add('baseDigest', HiddenType::class, ['required' => false, 'label' => false]);
        }

        // Since 2.19.0 (Beacon spec 234, FR-028): one row per native custom field (`custom_fields`, from TaskCustomFieldForm),
        // unmapped; TaskCustomFieldForm::save() writes them through TaskCustomFieldManager::setField().
        // Since 2.31.0 (REQ-RUNTIME-003 rule 4): the custom field values the edit form showed, so TaskCustomFieldForm
        // writes only what the person changed and refuses a field someone else changed meanwhile.
        if ((bool) $options['base_digest'] && $options['custom_fields'] !== []) {
            $builder->add(TaskCustomFieldForm::BASE_FIELD, HiddenType::class, ['mapped' => false, 'required' => false, 'label' => false, 'data' => TaskCustomFieldForm::encodeBase($options['custom_fields'])]);
        }
        // Since 3.27.0 (Beacon minor B): the add task dialog's rows are the fields the start column requires (each required),
        // and the reason when it requires one (unmapped `transitionReason`).
        $required = (bool) $options['required_custom_fields'];
        if ((bool) $options['transition_reason']) {
            $builder->add(self::TRANSITION_REASON, TextareaType::class, [
                'label'       => 'task_board.transition.reason',
                'help'        => 'task_board.transition.reason_help',
                'mapped'      => false,
                'constraints' => [new NotBlank(normalizer: 'trim'), new Length(max: TransitionField::REASON_MAX)],
                'attr'        => ['class' => 'form-control', 'rows' => 3, 'maxlength' => TransitionField::REASON_MAX, 'required' => 'required'],
            ]);
        }
        foreach ($options['custom_fields'] as $definition) {
            $common = ['label' => $definition['name'], 'translation_domain' => false, 'mapped' => false, 'required' => $required, 'data' => $definition['value']] + ($required ? ['constraints' => [new NotBlank()]] : []);
            match ($definition['type']) {
                'number'   => $this->addWithDefaults($builder, $definition['name_attr'], NumberType::class, $common + ['scale' => 10, 'html5' => true, 'attr' => ['step' => 'any']]),
                'dropdown' => $this->addWithDefaults($builder, $definition['name_attr'], ChoiceType::class, $common + ['choices' => $definition['choices'], 'placeholder' => '—', 'choice_translation_domain' => false]),
                default    => $this->addWithDefaults($builder, $definition['name_attr'], TextType::class, $common + ['attr' => ['maxlength' => 5000]]),
            };
        }
    }

    /**
     * Since 3.33.0 (TB-HEADER-FORM): the Tiptap editor's min_height for `$rows` rows of 1.5em ("4.5em"), or 220px.
     */
    private static function descriptionMinHeight(mixed $rows): string
    {
        if (!is_int($rows)) {
            return '220px';
        }

        return rtrim(rtrim(number_format($rows * 1.5, 1, '.', ''), '0'), '.') . 'em';
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the remote parent picker's search URL for the template (`remote_url`, null without).
     *
     * @param FormView<mixed> $view
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $options
     */
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['remote_url'] = $options['parent_remote'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'     => TaskFormData::class,
            'column_choices' => [],
            'compact'        => false,
            // Since 2.2.1 (the edit form): also posts the column the page showed; a column error shows on the field.
            'shown_column' => false,
            // Rich widgets only when the optional bundles are installed (avoids "Could not load type").
            'rich_description'   => class_exists(TiptapEditorType::class),
            'tag_input'          => class_exists(TagType::class),
            'translation_domain' => TaskBoardBundle::TRANSLATION_DOMAIN,
            // Since 2.19.0: the board's native custom fields (TaskCustomFieldForm::options()).
            'custom_fields' => [],
            // Since 2.31.0 (the edit form): posts the content digest of the task it shows (`baseDigest`), checked on save.
            'base_digest' => false,
            // Since 3.11.0: the quick add's title takes one task per line (with `compact`).
            'multi_line' => false,
            // Since 3.19.1 (TB-NARROW): the title is a wrapping textarea (the task page and panel).
            'wrap_title' => false,
            // Since 3.11.0: the parents the add task dialog offers, task id => label ([] = no parent field).
            'parent_choices' => [],
            // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the search URL of the remote parent picker (null: parent_choices).
            'parent_remote' => null,
            // Since 3.27.0 (Beacon minor B): the start column's transition requires a reason / the `custom_fields` rows.
            'transition_reason'      => false,
            'required_custom_fields' => false,
            // Since 3.33.0 (TB-HEADER-FORM): the description's height in rows (`web_ui.add_task.description_rows`); null = 8
            // rows for the textarea, 220px for the Tiptap editor.
            'description_rows' => null,
        ]);
        $resolver->setAllowedTypes('description_rows', ['null', 'int']);
        $resolver->setAllowedTypes('transition_reason', 'bool');
        $resolver->setAllowedTypes('required_custom_fields', 'bool');
        $resolver->setAllowedTypes('multi_line', 'bool');
        $resolver->setAllowedTypes('wrap_title', 'bool');
        $resolver->setAllowedTypes('parent_choices', 'array');
        $resolver->setAllowedTypes('parent_remote', ['null', 'string']);
        $resolver->setAllowedTypes('custom_fields', 'array');
        $resolver->setAllowedTypes('shown_column', 'bool');
        $resolver->setAllowedTypes('base_digest', 'bool');
        $resolver->setAllowedTypes('rich_description', 'bool');
        $resolver->setAllowedTypes('tag_input', 'bool');
    }
}
