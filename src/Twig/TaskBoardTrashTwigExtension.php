<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Twig;

use Nowo\TaskBoardBundle\Controller\TaskBoardSettingsController;
use Nowo\TaskBoardBundle\Form\CsrfActionType;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

use function is_object;
use function is_string;

/**
 * Since 3.15.0 (Beacon spec 274): the trash in the bundle's pages. Every function exists whatever `trash.enabled` says
 * (templates compile the same), and answers nothing without it.
 *
 * - `nowo_task_board_trash_page_url()`: the trash page (route `board_trash`), null without it (`trash.page: false`);
 * - `nowo_task_board_trash_undo()`: once, the batch the person just moved to the trash and its *Undo* form (restore),
 *   null otherwise — the remembered batch id is taken from the session as it is read;
 * - `nowo_task_board_trash_restore_form(entry, target_path)`: the CSRF-only form (REQ-TWIG-005) that restores a batch.
 *
 * Stateless: every value is built per call.
 */
final class TaskBoardTrashTwigExtension extends AbstractExtension
{
    /** The session key of the batch the next page offers to undo. */
    public const UNDO_SESSION_KEY = '_nowo_task_board_trash_undo';

    /**
     * @param array<string, array{path: string, name: string}> $routes
     */
    public function __construct(
        private readonly ?TaskBoardTrash $trash = null,
        private readonly array $routes = [],
        private readonly bool $page = true,
        private readonly ?FormFactoryInterface $formFactory = null,
        private readonly ?UrlGeneratorInterface $urls = null,
        private readonly ?RequestStack $requestStack = null,
        private readonly ?TokenStorageInterface $tokenStorage = null,
        private readonly ?TaskBoardResourceAccessChecker $access = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('nowo_task_board_trash_page_url', $this->pageUrl(...)),
            new TwigFunction('nowo_task_board_trash_undo', $this->undo(...)),
            new TwigFunction('nowo_task_board_trash_restore_form', $this->restoreForm(...)),
        ];
    }

    public function pageUrl(): ?string
    {
        return $this->trash instanceof TaskBoardTrash && $this->page && isset($this->routes['board_trash']) && $this->urls instanceof UrlGeneratorInterface
            ? $this->urls->generate($this->routes['board_trash']['name'])
            : null;
    }

    /**
     * @return array{entry: TaskBoardTrashEntry, form: FormView}|null
     */
    public function undo(?string $targetPath = null): ?array
    {
        $session = $this->requestStack?->getCurrentRequest()?->hasSession() === true ? $this->requestStack->getCurrentRequest()->getSession() : null;
        $batchId = $session?->remove(self::UNDO_SESSION_KEY);
        $user    = $this->tokenStorage?->getToken()?->getUser();
        if (!is_string($batchId) || !$this->trash instanceof TaskBoardTrash || !is_object($user)) {
            return null;
        }
        $entry = $this->trash->find($batchId);
        $form  = $entry instanceof TaskBoardTrashEntry && $this->access?->canManageBoard($user, $entry->getBoard()) === true ? $this->restoreForm($entry, $targetPath) : null;

        return $entry instanceof TaskBoardTrashEntry && $form instanceof FormView ? ['entry' => $entry, 'form' => $form] : null;
    }

    public function restoreForm(TaskBoardTrashEntry $entry, ?string $targetPath = null): ?FormView
    {
        if (!$this->formFactory instanceof FormFactoryInterface || !$this->urls instanceof UrlGeneratorInterface || !isset($this->routes['board_trash_restore'])) {
            return null;
        }
        $query = ['batchId' => $entry->getId()] + ($targetPath !== null && $targetPath !== '' ? ['_target_path' => $targetPath] : []);

        return $this->formFactory->createNamed('', CsrfActionType::class, null, [
            'csrf_token_id' => TaskBoardSettingsController::TRASH_TOKEN,
            'action'        => $this->urls->generate($this->routes['board_trash_restore']['name'], $query),
        ])->createView();
    }
}
