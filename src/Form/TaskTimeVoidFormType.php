<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Nowo\TaskBoardBundle\Dto\TaskTimeVoidFormData;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Nowo\TaskBoardBundle\Validation\TaskConstraints;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Since 3.9.0 (owner D-20261129-21): the "Void time entry" and "Restore time entry" dialogs of a manual time entry — the
 * required reason (1–500 characters), recorded in the task's history and carried by the post-commit event.
 *
 * @extends AbstractType<TaskTimeVoidFormData>
 */
#[FormKitConfig('task_board')]
final class TaskTimeVoidFormType extends AbstractType
{
    use FormOptionsTrait;

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reason', TextareaType::class, [
            'label'       => 'task_board.time.void_form.reason',
            'help'        => 'task_board.time.void_form.reason_help',
            'constraints' => TaskConstraints::timeVoidReason(),
            'attr'        => ['class' => 'form-control', 'rows' => 3, 'maxlength' => TaskTimeEntry::VOID_REASON_MAX, 'required' => 'required'],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => TaskTimeVoidFormData::class,
            'translation_domain' => TaskBoardBundle::TRANSLATION_DOMAIN,
        ]);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'task_time_void';
    }
}
