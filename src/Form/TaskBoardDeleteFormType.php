<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

use function is_string;
use function trim;

/**
 * Since 3.11.0 (Beacon 2026-12-01): the *Delete board* confirmation — the board's name typed again (`confirmName`, compared
 * after trimming, case and accents as written) and the CSRF token `task_board_board_delete`. Since 3.15.0 (spec 274) also
 * *Empty board* and *Delete for good* (their own `csrf_token_id`), and *Move to trash* with `confirm_name: false`. Option `board_name`: the name
 * to type; `mismatch_message`: the error shown when it differs (translated by the caller).
 *
 * @extends AbstractType<array{confirmName: ?string}>
 */
#[FormKitConfig('task_board')]
final class TaskBoardDeleteFormType extends AbstractType
{
    use FormOptionsTrait;

    public const CSRF_TOKEN_ID = 'task_board_board_delete';

    /**
     * @param FormBuilderInterface<mixed> $builder
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['confirm_name'] === false) {
            // Since 3.15.0 (spec 274): *Move to trash* asks no name (it can be undone); CSRF only.
            return;
        }
        $expected = (string) $options['board_name'];
        $message  = (string) $options['mismatch_message'];
        $builder->add('confirmName', TextType::class, [
            'label'                       => 'task_board.board_delete.confirm_label',
            'help'                        => 'task_board.board_delete.confirm_help',
            'help_translation_parameters' => ['%name%' => $expected],
            'required'                    => true,
            'constraints'                 => [new Callback(static function (mixed $value, ExecutionContextInterface $context) use ($expected, $message): void {
                if (!is_string($value) || trim($value) !== trim($expected)) {
                    $context->buildViolation($message)->addViolation();
                }
            })],
            'attr' => [
                'autocomplete'                               => 'off',
                'spellcheck'                                 => 'false',
                'autocapitalize'                             => 'off',
                'maxlength'                                  => 255,
                'data-nowo-task-board-delete-confirm-target' => 'input',
                'data-action'                                => 'input->nowo-task-board-delete-confirm#check',
            ],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => TaskBoardBundle::TRANSLATION_DOMAIN,
            'csrf_protection'    => true,
            'csrf_token_id'      => self::CSRF_TOKEN_ID,
            'mismatch_message'   => 'Type the board name exactly as it is shown to delete it.',
            // Since 3.15.0 (spec 274): false = no name to type (Move to trash).
            'confirm_name' => true,
        ]);
        $resolver->setAllowedTypes('confirm_name', 'bool');
        $resolver->setRequired('board_name');
        $resolver->setAllowedTypes('board_name', 'string');
        $resolver->setAllowedTypes('mismatch_message', 'string');
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'task_board_delete';
    }
}
