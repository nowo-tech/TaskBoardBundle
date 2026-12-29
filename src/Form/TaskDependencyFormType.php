<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Nowo\TaskBoardBundle\Dto\TaskDependencyFormData;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

use function is_string;

/**
 * Since 1.15: the "Add dependency" dialog of the task detail — the relation and the other task of the board, picked
 * from a list the unmapped `search` field filters as you type (`nowo-task-board-option-filter` controller).
 *
 * Option `task_choices`: label => task id (the board's other tasks). Since 3.35.0 option `remote` (a search URL): the
 * other task is searched as the user types instead (`search` text + hidden `taskId`).
 *
 * @extends AbstractType<TaskDependencyFormData>
 */
#[FormKitConfig('task_board')]
final class TaskDependencyFormType extends AbstractType
{
    use FormOptionsTrait;

    private const FILTER = 'nowo-task-board-option-filter';

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, string> $taskChoices */
        $taskChoices = $options['task_choices'];

        $builder->add('type', EnumType::class, [
            'class'        => TaskDependencyType::class,
            'label'        => 'task_board.dependency.form.type',
            'choice_label' => static fn (TaskDependencyType $type): string => 'task_board.dependency.relation.' . $type->relation(),
            'attr'         => ['class' => 'form-select'],
        ]);

        // Since 3.35.0 (TB-VIEWS-ALL-TASKS): `remote` — the other task is searched as the user types (UiKit combobox on the
        // task_choices route) instead of a list of every task of the board: search is the text field, taskId the picked
        // task's id (hidden). The controller resolves and checks it; without JavaScript the typed text is resolved.
        if (is_string($options['remote'])) {
            $builder
                ->add('search', TextType::class, [
                    'mapped'   => false,
                    'required' => false,
                    'label'    => 'task_board.dependency.form.task',
                    'help'     => 'task_board.dependency.form.remote_help',
                    'attr'     => ['class' => 'form-control', 'placeholder' => 'task_board.dependency.form.search_placeholder', 'autocomplete' => 'off', 'maxlength' => 255],
                ])
                ->add('taskId', HiddenType::class, ['required' => false]);

            return;
        }

        $builder
            ->add('search', SearchType::class, [
                'mapped'   => false,
                'required' => false,
                'label'    => 'task_board.dependency.form.search',
                'attr'     => [
                    'class'                            => 'form-control',
                    'placeholder'                      => 'task_board.dependency.form.search_placeholder',
                    'autocomplete'                     => 'off',
                    'data-' . self::FILTER . '-target' => 'search',
                    'data-action'                      => 'input->' . self::FILTER . '#filter keydown.enter->' . self::FILTER . '#prevent',
                ],
            ])
            ->add('taskId', ChoiceType::class, [
                'label'                     => 'task_board.dependency.form.task',
                'choices'                   => $taskChoices,
                'choice_translation_domain' => false,
                'placeholder'               => false,
                'constraints'               => [new NotBlank()],
                'attr'                      => [
                    'class'                            => 'form-select nowo-task-dependency-picker',
                    'size'                             => 8,
                    'data-' . self::FILTER . '-target' => 'select',
                ],
            ]);
    }

    /**
     * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the remote picker's search URL for the template (`remote_url`, null without).
     *
     * @param FormView<mixed> $view
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['remote_url'] = $options['remote'];
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => TaskDependencyFormData::class,
            'translation_domain' => TaskBoardBundle::TRANSLATION_DOMAIN,
            'task_choices'       => [],
            // Since 3.35.0 (TB-VIEWS-ALL-TASKS): the search URL of the remote picker (null: task_choices).
            'remote' => null,
        ]);
        $resolver->setAllowedTypes('task_choices', 'array');
        $resolver->setAllowedTypes('remote', ['null', 'string']);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'task_dependency';
    }
}
