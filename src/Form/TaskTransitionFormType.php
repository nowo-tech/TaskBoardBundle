<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Nowo\TaskBoardBundle\Dto\TaskTransitionFormData;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Since 3.27.0 (Beacon minor B): the "Move task" dialog of a column whose transition requires fields — one form for the
 * remote dialog and the page without JavaScript. `reason` (a textarea of at most {@see TransitionField::REASON_MAX}
 * characters) when the transition requires one; one row per required custom field (`custom_fields`: the rows of
 * `TaskCustomFieldForm::options()` the transition requires, unmapped `cf_<id>`, as on the task form), each required.
 * CSRF token id {@see self::CSRF_TOKEN_ID}.
 *
 * @extends AbstractType<TaskTransitionFormData>
 */
#[FormKitConfig('task_board')]
final class TaskTransitionFormType extends AbstractType
{
    use FormOptionsTrait;

    public const CSRF_TOKEN_ID = 'task_board_task_transition';

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ((bool) $options['reason']) {
            $builder->add('reason', TextareaType::class, [
                'label'       => 'task_board.transition.reason',
                'help'        => 'task_board.transition.reason_help',
                'constraints' => [new NotBlank(normalizer: 'trim'), new Length(max: TransitionField::REASON_MAX)],
                'attr'        => ['class' => 'form-control', 'rows' => 3, 'maxlength' => TransitionField::REASON_MAX, 'required' => 'required'],
            ]);
        }
        /** @var list<array{id: string, name: string, name_attr: string, type: string, value: float|string|null, choices: array<string, string>}> $rows */
        $rows = $options['custom_fields'];
        foreach ($rows as $definition) {
            $common = ['label' => $definition['name'], 'translation_domain' => false, 'mapped' => false, 'required' => true, 'data' => $definition['value'], 'constraints' => [new NotBlank()]];
            match ($definition['type']) {
                'number'   => $this->addWithDefaults($builder, $definition['name_attr'], NumberType::class, $common + ['scale' => 10, 'html5' => true, 'attr' => ['step' => 'any']]),
                'dropdown' => $this->addWithDefaults($builder, $definition['name_attr'], ChoiceType::class, $common + ['choices' => $definition['choices'], 'placeholder' => '—', 'choice_translation_domain' => false]),
                default    => $this->addWithDefaults($builder, $definition['name_attr'], TextType::class, $common + ['attr' => ['maxlength' => 5000]]),
            };
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => TaskTransitionFormData::class,
            'translation_domain' => TaskBoardBundle::TRANSLATION_DOMAIN,
            'csrf_token_id'      => self::CSRF_TOKEN_ID,
            // Whether the transition requires a reason.
            'reason' => false,
            // The custom field rows the transition requires (TaskCustomFieldForm::options(), filtered).
            'custom_fields' => [],
        ]);
        $resolver->setAllowedTypes('reason', 'bool');
        $resolver->setAllowedTypes('custom_fields', 'array');
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'task_transition';
    }
}
