<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Controller;

use LogicException;
use Nowo\TaskBoardBundle\Dto\EraseCursor;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\BoardDeleteCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Exception\TaskBoardSettingsRefusedException;
use Nowo\TaskBoardBundle\Exception\TaskBoardTrashException;
use Nowo\TaskBoardBundle\Form\TaskBoardDeleteFormType;
use Nowo\TaskBoardBundle\Form\TaskBoardFormType;
use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Repository\TaskBoardRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Service\TaskBoardDeleteContinuationInterface;
use Nowo\TaskBoardBundle\Service\TaskBoardEraser;
use Nowo\TaskBoardBundle\Service\TaskBoardSettingsEditor;
use Nowo\TaskBoardBundle\Support\BoardSettingsDigest;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Trash\TaskBoardTrash;
use Nowo\TaskBoardBundle\Twig\TaskBoardTrashTwigExtension;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\TransactionContract\TransientStorageFailure;
use Nowo\UiKitBundle\Dialog\RemoteDialogResponder;
use Nowo\UiKitBundle\Dialog\RemoteDialogTarget;
use Nowo\UiKitBundle\View\Column;
use Nowo\UiKitBundle\View\Crumb;
use Nowo\UiKitBundle\View\EmptyState;
use Nowo\UiKitBundle\View\FormPage;
use Nowo\UiKitBundle\View\ListPage;
use Nowo\UiKitBundle\View\PageHeader;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

use function array_filter;
use function array_key_exists;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function is_object;
use function is_string;
use function max;
use function preg_match;
use function str_contains;
use function str_starts_with;

/**
 * Since 3.11.0 (Beacon 2026-12-01): the *Board settings* and *Delete board* dialogs, opened from the board's header and
 * from each row of a board list. Each is the GET of its route — a fragment for UiKit's remote dialog
 * (`X-Nowo-Dialog: 1`), a full page otherwise (no JavaScript, or a host link) — and its POST is the write.
 *
 * Who may: the board's manage decision ({@see TaskBoardResourceAccessChecker::canManageBoard()}, the
 * `BoardAccessCheckEvent::ACTION_MANAGE` a host such as Beacon decides with its project roles), after the board-list
 * check of the access checker. A board the person cannot see, or of another tenant, is a 404; one they see but may not
 * manage, a 403 (GET and POST alike).
 *
 * - Settings: name, icon (`board.icon`), description and the slug under *Advanced*, the fields of the New board form.
 *   The dialog posts the digest of the settings it showed: a board saved meanwhile is refused, nothing written
 *   ({@see TaskBoardSettingsEditor}). CSRF: the form's token.
 * - Delete: the board's name typed again and the CSRF token `task_board_board_delete`. A board that follows a provider is
 *   refused (unlink it first), as the Task API's `LIST_002`; a host refuses or adds warnings through
 *   {@see TaskBoardEvents::BOARD_DELETE_CHECK}. The tasks are erased and their tracked time is kept, detached
 *   ({@see TaskBoardEraser}); a board the request cannot finish is finished by `board.delete_continuation`.
 *
 * The answers of the writes: 204 + `X-Nowo-Redirect` from the dialog, a redirect otherwise; 422 with the form for an
 * invalid submission, 409 for a refusal.
 */
#[AsWriteChannel(WriteChannel::Web)]
final class TaskBoardSettingsController extends AbstractController
{
    /** The dialog shells' ids (manage/_board_manage_dialogs.html.twig). */
    public const SETTINGS_DIALOG = 'nowo-task-board-settings-modal';

    public const DELETE_DIALOG = 'nowo-task-board-delete-modal';

    /** Since 3.15.0 (spec 274): what the confirmation dialog confirms. */
    public const MODE_DELETE = 'delete';

    public const MODE_TRASH = 'trash';

    public const MODE_EMPTY = 'empty';

    public const MODE_PURGE = 'purge';

    /** Since 3.15.0: the CSRF token ids of Empty board, Restore and Delete for good. */
    public const EMPTY_TOKEN = 'task_board_board_empty';

    public const TRASH_TOKEN = 'task_board_trash';

    public const PURGE_TOKEN = 'task_board_trash_purge';

    /** Since 3.15.0: batches per page of the trash page. */
    public const TRASH_PAGE_SIZE = 50;

    /**
     * @param array<string, array{path: string, name: string}> $routes
     * @param array<string, string> $templates
     * @param array<string, mixed> $boardFormOptions `board.icon`, `board.icon_form_type`, `board.description_form_type`… as the New board form
     */
    public function __construct(
        private readonly TaskBoardAccessCheckerInterface $accessChecker,
        private readonly TaskBoardResourceAccessChecker $resourceAccessChecker,
        private readonly TaskBoardRepositoryInterface $boardRepository,
        private readonly TaskBoardSettingsEditor $settingsEditor,
        private readonly TaskBoardEraser $eraser,
        private readonly TaskBoardDeleteContinuationInterface $continuation,
        private readonly TranslatorInterface $translator,
        private readonly array $routes,
        private readonly array $templates,
        private readonly array $boardFormOptions = [],
        private readonly ?TaskBoardTenantContext $tenantContext = null,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        private readonly ?RemoteDialogResponder $remoteDialog = null,
        private readonly ?SyncStore $syncStore = null,
        private readonly TaskBoardPages $pages = new TaskBoardPages(),
        private readonly LoggerInterface $logger = new NullLogger(),
        /** The tasks the first slice of a deletion erases per batch (the eraser stops at its time budget either way). */
        private readonly int $eraseBatchSize = 200,
        // Since 3.15.0 (Beacon spec 274): with `trash.enabled`, Delete board moves the board to the trash, and the Empty
        // board, trash page, restore and delete-for-good actions answer.
        private readonly ?TaskBoardTrash $trash = null,
        // Since 3.15.0: `trash.page` (false: the host shows its own trash page).
        private readonly bool $trashPage = true,
    ) {
    }

    #[Route('/tools/task-board/board/{boardId}/settings', name: 'nowo_task_board_board_settings', methods: ['GET', 'POST'])]
    public function settings(string $boardId, Request $request): Response
    {
        $user  = $this->user();
        $board = $this->managedBoard($boardId, $user);
        $data  = new TaskBoardFormData(name: $board->getName(), slug: $board->getSlug(), description: $board->getDescription(), icon: $board->getIcon());
        // The digest of the settings this form shows (REQ-RUNTIME-003 rule 4).
        $data->baseDigest = BoardSettingsDigest::of($board);
        // Since 3.14.0 (TB-WIDTH): the columns' width is one of the settings.
        $data->showColumnWidth($board->getColumnWidth());
        // Since 3.21.0: votes on the board's cards.
        $data->votesEnabled = $board->isVotesEnabled();
        $form               = $this->settingsForm($board, $data, $request);
        $form->handleRequest($request);
        // Audit ZHE-I1: the width is written only when the request carries it (a host settings template without the width
        // fields, with clearMissing, would otherwise reset it on every save).
        if ($form->isSubmitted()) {
            $posted = $request->request->all($form->getName());
            if (!array_key_exists('columnWidth', $posted) && !array_key_exists('columnWidthPx', $posted)) {
                $data->withColumnWidth = false;
            }
            // Since 3.21.0: a settings template without the votes field leaves the setting as it is.
            if (!array_key_exists('votesEnabled', $posted)) {
                $data->votesEnabled = null;
            }
        }

        $status = Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $changed = $this->settingsEditor->update($board, $data, $user);
                $this->log('board_update', $board, ['changed' => implode(',', $changed)]);
                $this->addFlash('success', $this->translator->trans('task_board.flash.board_saved', [], TaskBoardPages::DOMAIN));

                return $this->answerWrite($request, $this->safeTarget($request) ?? $this->boardUrl($board));
            } catch (TaskBoardSettingsRefusedException $refused) {
                $this->log('board_update_refused', $board, ['reason' => $refused->reason]);
                $form->addError(new FormError($this->translator->trans('task_board.board_settings.refused.' . $refused->reason, [], TaskBoardPages::DOMAIN)));
                $status = $refused->reason === TaskBoardSettingsRefusedException::CHANGED ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY;
            }
        } elseif ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
        }

        $view = $form->createView();
        $vars = ['board' => $board, 'settingsForm' => $view];
        if ($this->remoteDialog()->isDialog($request)) {
            return $this->unstorable($this->remoteDialog()->fragment($this->render('@NowoTaskBoardBundle/manage/dialog/fragment.html.twig', [
                'dialog_template' => '@NowoTaskBoardBundle/manage/_board_settings_dialog.html.twig',
                'dialog_vars'     => $vars,
            ], new Response(status: $status))));
        }

        return $this->unstorable($this->render($this->templates['board_settings'], $vars + [
            'page' => $this->formPage($board, 'task_board.board_settings.title', $view, 'task_board.action.save'),
        ], new Response(status: $status)));
    }

    #[Route('/tools/task-board/board/{boardId}/delete', name: 'nowo_task_board_board_delete', methods: ['GET', 'POST'])]
    public function delete(string $boardId, Request $request): Response
    {
        $user  = $this->user();
        $board = $this->managedBoard($boardId, $user);
        // Since 3.11.1 (audit ZGN-L3): every task the eraser erases, archived ones included.
        $tasks = $this->eraser->taskCount($board);
        $check = new BoardDeleteCheckEvent($board->getId(), $board->getTenantKey(), $tasks, $user);
        $this->eventDispatcher?->dispatch($check, TaskBoardEvents::BOARD_DELETE_CHECK);
        $refusal = $this->deleteRefusal($board, $check);
        $form    = $this->createForm(TaskBoardDeleteFormType::class, null, [
            'board_name' => $board->getName(),
            // Since 3.15.0: Move to trash asks no name (it can be undone).
            'confirm_name' => !$this->trash instanceof TaskBoardTrash,
            // Since 3.11.1 (audit ZGN-I4): forced by the caller (the CSRF extension's default wins over the type's).
            'csrf_protection'  => true,
            'mismatch_message' => $this->translator->trans('task_board.board_delete.mismatch', [], TaskBoardPages::DOMAIN),
            'action'           => $this->generateUrl($this->routes['board_delete']['name'], ['boardId' => $board->getId()] + $this->targetQuery($request)),
        ]);

        $status = Response::HTTP_OK;
        if ($request->isMethod(Request::METHOD_POST)) {
            $form->handleRequest($request);
            if ($refusal !== null) {
                // Nothing is erased: the dialog shows why.
                $this->log('board_delete_refused', $board, []);
                $status = Response::HTTP_CONFLICT;
            } elseif ($form->isSubmitted() && $form->isValid()) {
                return $this->trash instanceof TaskBoardTrash ? $this->moveToTrash($request, $board, $user, $this->trash) : $this->erase($request, $board, $user);
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            }
        }

        $view = $form->createView();
        $vars = [
            'board'      => $board,
            'deleteForm' => $view,
            'taskCount'  => $tasks,
            'warnings'   => $check->getWarnings(),
            'refusal'    => $refusal,
            // Since 3.15.0 (spec 274): `trash` with trash.enabled (Move to trash), else `delete`.
            'mode'          => $this->trash instanceof TaskBoardTrash ? self::MODE_TRASH : self::MODE_DELETE,
            'retentionDays' => $this->trash?->retentionDays($board->getTenantKey()),
        ];

        return $this->dialogOrPage($request, $board, $vars, $refusal === null ? $view : null, 'board_delete', $vars['mode'] === self::MODE_TRASH ? 'task_board.board_trash_move.title' : 'task_board.board_delete.title', $vars['mode'] === self::MODE_TRASH ? 'task_board.board_trash_move.submit' : 'task_board.board_delete.submit', $status);
    }

    /**
     * Since 3.15.0 (Beacon spec 274, `trash.enabled`): *Empty board* — every live task to the trash, the board and its
     * columns stay. The board's name typed again and the CSRF token `task_board_board_empty`; a board that follows a
     * provider is refused.
     */
    #[Route('/tools/task-board/board/{boardId}/empty', name: 'nowo_task_board_board_empty', methods: ['GET', 'POST'])]
    public function emptyBoard(string $boardId, Request $request): Response
    {
        $trash   = $this->trashOrNotFound();
        $user    = $this->user();
        $board   = $this->managedBoard($boardId, $user);
        $refusal = $this->syncStore?->findConnection($board) instanceof TaskBoardConnection ? $this->translator->trans('task_board.board_empty.refused_provider', [], TaskBoardPages::DOMAIN) : null;
        $form    = $this->createForm(TaskBoardDeleteFormType::class, null, [
            'board_name'       => $board->getName(),
            'csrf_protection'  => true,
            'csrf_token_id'    => self::EMPTY_TOKEN,
            'mismatch_message' => $this->translator->trans('task_board.board_delete.mismatch', [], TaskBoardPages::DOMAIN),
            'action'           => $this->generateUrl($this->routes['board_empty']['name'], ['boardId' => $board->getId()] + $this->targetQuery($request)),
        ]);
        $status = Response::HTTP_OK;
        if ($request->isMethod(Request::METHOD_POST)) {
            $form->handleRequest($request);
            if ($refusal !== null) {
                $status = Response::HTTP_CONFLICT;
            } elseif ($form->isSubmitted() && $form->isValid()) {
                try {
                    $entry = $trash->trashBoardTasks($board, $user);
                    $this->log('board_empty', $board, ['batch_id' => $entry->getId(), 'tasks' => (string) $entry->getTaskCount()]);
                    $this->addFlash('success', $this->translator->trans('task_board.flash.board_emptied', ['%name%' => $board->getName(), '%count%' => $entry->getTaskCount()], TaskBoardPages::DOMAIN));
                    $this->rememberUndo($request, $entry);

                    return $this->answerWrite($request, $this->safeTarget($request) ?? $this->boardUrl($board));
                } catch (TaskBoardTrashException $refused) {
                    $form->addError(new FormError($this->translator->trans('task_board.trash.refused.' . $refused->reason, [], TaskBoardPages::DOMAIN)));
                    $status = Response::HTTP_CONFLICT;
                }
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            }
        }
        $view = $form->createView();
        $vars = [
            'board'         => $board,
            'deleteForm'    => $view,
            'taskCount'     => $trash->liveTaskCount($board),
            'warnings'      => [],
            'refusal'       => $refusal,
            'mode'          => self::MODE_EMPTY,
            'retentionDays' => $trash->retentionDays($board->getTenantKey()),
        ];

        return $this->dialogOrPage($request, $board, $vars, $refusal === null ? $view : null, 'board_empty', 'task_board.board_empty.title', 'task_board.board_empty.submit', $status);
    }

    /**
     * Since 3.15.0 (Beacon spec 274, `trash.enabled` and `trash.page`): the trash of the current tenant (the boards outside
     * any tenant without tenancy) — the batches the person may manage, newest first, 50 a page — with *Restore* and *Delete
     * for good*.
     */
    #[Route('/tools/task-board/trash', name: 'nowo_task_board_board_trash', methods: ['GET'])]
    public function trash(Request $request): Response
    {
        $trash   = $this->trashOrNotFound();
        $user    = $this->user();
        $page    = max(0, $request->query->getInt('page'));
        $entries = array_values(array_filter(
            $trash->entries([$this->tenantKeyOf($user)], $page * self::TRASH_PAGE_SIZE, self::TRASH_PAGE_SIZE + 1),
            fn (TaskBoardTrashEntry $entry): bool => $this->resourceAccessChecker->canManageBoard($user, $entry->getBoard()),
        ));
        $rows = [];
        foreach (array_slice($entries, 0, self::TRASH_PAGE_SIZE) as $entry) {
            $rows[] = [
                'entry'    => $entry,
                'purgeOn'  => $entry->purgeOn($trash->retentionDays($entry->getTenantKey())),
                'canPurge' => $trash->canPurge($user, $entry),
            ];
        }

        $twig    = $this->container->get('twig');
        $iconSet = $twig instanceof Environment ? ($twig->getGlobals()['nowo_ui_kit_icon_set'] ?? null) : null;
        $list    = new ListPage(
            TaskBoardPages::header([
                'title' => TaskBoardPages::label('task_board.trash.title'),
                'intro' => TaskBoardPages::label('task_board.trash.intro'),
                'crumb' => ['label' => TaskBoardPages::label('task_board.index.title'), 'href' => $this->generateUrl($this->routes['index']['name'], ['boards' => 1])],
            ], is_string($iconSet) ? $iconSet : 'tabler-icons'),
            [
                new Column('name', TaskBoardPages::label('task_board.trash.column.name'), required: true),
                new Column('kind', TaskBoardPages::label('task_board.trash.column.kind')),
                new Column('tasks', TaskBoardPages::label('task_board.trash.column.tasks'), priority: 2),
                new Column('trashed', TaskBoardPages::label('task_board.trash.column.trashed'), priority: 2),
                new Column('purge_on', TaskBoardPages::label('task_board.trash.column.purge_on'), priority: 3),
                new Column('actions', TaskBoardPages::label('task_board.trash.column.actions'), required: true),
            ],
            $rows,
            empty: new EmptyState(message: TaskBoardPages::label('task_board.trash.empty')),
            caption: TaskBoardPages::label('task_board.trash.title'),
            bundle: TaskBoardPages::BUNDLE,
            layout: $twig instanceof Environment ? $this->pages->layout($twig) : null,
            attributes: ['data-testid' => 'nowo-task-board-trash'],
            captionVisible: false,
            rowAttributes: static fn (): array => ['data-testid' => 'nowo-task-board-trash-row'],
        );

        return $this->unstorable($this->render($this->templates['board_trash'], [
            'page'       => $list,
            'pageNumber' => $page,
            'olderUrl'   => count($entries) > self::TRASH_PAGE_SIZE ? $this->generateUrl($this->routes['board_trash']['name'], ['page' => $page + 1]) : null,
            'newerUrl'   => $page > 0 ? $this->generateUrl($this->routes['board_trash']['name'], $page > 1 ? ['page' => $page - 1] : []) : null,
            'trashPath'  => $this->generateUrl($this->routes['board_trash']['name'], $page > 0 ? ['page' => $page] : []),
        ]));
    }

    /**
     * Since 3.15.0 (Beacon spec 274): restores a batch (POST, CSRF token `task_board_trash`), for whoever may manage its
     * board; a host may refuse it (RESTORE_CHECK). Back to the local `_target_path`, else the board.
     */
    #[Route('/tools/task-board/trash/{batchId}/restore', name: 'nowo_task_board_board_trash_restore', methods: ['POST'])]
    public function restore(string $batchId, Request $request): Response
    {
        $trash = $this->trashOrNotFound();
        $user  = $this->user();
        $entry = $this->ownedEntry($trash, $batchId, $user);
        if (!$this->isCsrfTokenValid(self::TRASH_TOKEN, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $board = $entry->getBoard();
        try {
            $trash->restore($batchId, $user);
            $this->log('trash_restore', $board, ['batch_id' => $batchId]);
            $this->addFlash('success', $this->translator->trans('task_board.flash.trash_restored', ['%name%' => $entry->getTitle()], TaskBoardPages::DOMAIN));
        } catch (TaskBoardTrashException $refused) {
            $this->log('trash_restore_refused', $board, ['batch_id' => $batchId, 'reason' => $refused->reason]);
            $this->addFlash('error', $refused->refusal !== '' ? $refused->refusal : $this->translator->trans('task_board.trash.refused.' . $refused->reason, [], TaskBoardPages::DOMAIN));

            return $this->answerWrite($request, $this->safeTarget($request) ?? $this->trashUrl($board));
        } catch (TransientStorageFailure) {
            $this->log('trash_restore_busy', $board, ['batch_id' => $batchId]);
            $this->addFlash('error', $this->translator->trans('task_board.trash.busy', [], TaskBoardPages::DOMAIN));

            return $this->answerWrite($request, $this->safeTarget($request) ?? $this->trashUrl($board));
        }

        return $this->answerWrite($request, $this->safeTarget($request) ?? $this->boardUrl($board));
    }

    /**
     * Since 3.15.0 (Beacon spec 274): *Delete for good* — people only (never the Task API or the host operations), with
     * the purge permission besides the manage decision; the batch's name typed again and the CSRF token
     * `task_board_trash_purge`. Erases one slice through the eraser (tracked time kept, detached); a batch the request
     * cannot finish says how many tasks remain, and the same action goes on with them.
     */
    #[Route('/tools/task-board/trash/{batchId}/purge', name: 'nowo_task_board_board_trash_purge', methods: ['GET', 'POST'])]
    public function purge(string $batchId, Request $request): Response
    {
        $trash = $this->trashOrNotFound();
        $user  = $this->user();
        $entry = $this->ownedEntry($trash, $batchId, $user);
        if (!$trash->canPurge($user, $entry)) {
            throw $this->createAccessDeniedException('Delete for good denied.');
        }
        $board = $entry->getBoard();
        $form  = $this->createForm(TaskBoardDeleteFormType::class, null, [
            'board_name'       => $entry->getTitle(),
            'csrf_protection'  => true,
            'csrf_token_id'    => self::PURGE_TOKEN,
            'mismatch_message' => $this->translator->trans('task_board.trash.purge_mismatch', [], TaskBoardPages::DOMAIN),
            'action'           => $this->generateUrl($this->routes['board_trash_purge']['name'], ['batchId' => $batchId] + $this->targetQuery($request)),
        ]);
        $status = Response::HTTP_OK;
        if ($request->isMethod(Request::METHOD_POST)) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                try {
                    $progress = $trash->purge($batchId, $user, $this->eraseBatchSize);
                } catch (TaskBoardTrashException|TransientStorageFailure $failure) {
                    // Audit ZHF-L-2: restored or purged meanwhile, or a lock conflict: a flash, as for a restore.
                    $this->log('trash_purge_refused', $board, ['batch_id' => $batchId]);
                    $this->addFlash('error', $failure instanceof TaskBoardTrashException ? $this->translator->trans('task_board.trash.refused.' . $failure->reason, [], TaskBoardPages::DOMAIN) : $this->translator->trans('task_board.trash.busy', [], TaskBoardPages::DOMAIN));

                    return $this->answerWrite($request, $this->safeTarget($request) ?? $this->trashUrl($board));
                }
                $this->log('trash_purge', $board, ['batch_id' => $batchId, 'tasks' => (string) $progress->deleted]);
                $this->addFlash($progress->done ? 'success' : 'info', $this->translator->trans($progress->done ? 'task_board.flash.trash_purged' : 'task_board.flash.trash_purge_progress', ['%name%' => $entry->getTitle(), '%count%' => $progress->remaining], TaskBoardPages::DOMAIN));

                return $this->answerWrite($request, $this->safeTarget($request) ?? $this->trashUrl($board));
            }
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
        }
        $view = $form->createView();
        $vars = [
            'board'         => $board,
            'entry'         => $entry,
            'deleteForm'    => $view,
            'taskCount'     => $entry->getTaskCount(),
            'warnings'      => [],
            'refusal'       => null,
            'mode'          => self::MODE_PURGE,
            'retentionDays' => null,
        ];

        return $this->dialogOrPage($request, $board, $vars, $view, 'board_empty', 'task_board.trash.purge_title', 'task_board.trash.purge_submit', $status, $entry->getTitle());
    }

    /**
     * The dialog fragment (UiKit's remote dialog) or the full page of a confirmation.
     *
     * @param array<string, mixed> $vars
     */
    private function dialogOrPage(Request $request, TaskBoard $board, array $vars, ?FormView $form, string $template, string $title, string $submit, int $status, ?string $name = null): Response
    {
        if ($this->remoteDialog()->isDialog($request)) {
            return $this->unstorable($this->remoteDialog()->fragment($this->render('@NowoTaskBoardBundle/manage/dialog/fragment.html.twig', [
                'dialog_template' => '@NowoTaskBoardBundle/manage/_board_delete_dialog.html.twig',
                'dialog_vars'     => $vars,
            ], new Response(status: $status))));
        }

        return $this->unstorable($this->render($this->templates[$template], $vars + [
            'page' => $this->formPage($board, $title, $form, $submit, $name),
        ], new Response(status: $status)));
    }

    /**
     * Since 3.15.0: Delete board with `trash.enabled` — the board to the trash at once (no slices).
     */
    private function moveToTrash(Request $request, TaskBoard $board, UserInterface $user, TaskBoardTrash $trash): Response
    {
        try {
            $entry = $trash->trashBoard($board, $user);
        } catch (TaskBoardTrashException $e) {
            // Another request moved it meanwhile: it is gone from the boards either way.
            throw new NotFoundHttpException('Board not found.', previous: $e);
        }
        $this->log('board_trash', $board, ['batch_id' => $entry->getId(), 'tasks' => (string) $entry->getTaskCount()]);
        $this->addFlash('success', $this->translator->trans('task_board.flash.board_trashed', ['%name%' => $board->getName(), '%days%' => $trash->retentionDays($board->getTenantKey())], TaskBoardPages::DOMAIN));
        $this->rememberUndo($request, $entry);
        $target = $this->safeTarget($request);
        $index  = $this->generateUrl($this->routes['index']['name'], ['boards' => 1]);

        return $this->answerWrite($request, $target !== null && !str_contains($target, $board->getId()) ? $target : $index);
    }

    /** Since 3.15.0: the next page offers *Undo* for this batch (TaskBoardTrashTwigExtension::undo()). */
    private function rememberUndo(Request $request, TaskBoardTrashEntry $entry): void
    {
        if ($request->hasSession()) {
            $request->getSession()->set(TaskBoardTrashTwigExtension::UNDO_SESSION_KEY, $entry->getId());
        }
    }

    private function trashOrNotFound(): TaskBoardTrash
    {
        return $this->trash ?? throw new NotFoundHttpException('No trash.');
    }

    /**
     * The batch of the person's tenant whose board they may manage: 404 for an unknown batch or another tenant's, 403
     * without the right.
     */
    private function ownedEntry(TaskBoardTrash $trash, string $batchId, UserInterface $user): TaskBoardTrashEntry
    {
        $entry = $trash->find($batchId);
        if (!$entry instanceof TaskBoardTrashEntry || $this->tenantContext?->owns($entry->getBoard(), $user) === false || !$this->resourceAccessChecker->canViewBoard($user, $entry->getBoard())) {
            throw new NotFoundHttpException('Trash batch not found.');
        }
        if (!$this->resourceAccessChecker->canManageBoard($user, $entry->getBoard())) {
            throw $this->createAccessDeniedException('Board management denied (' . BoardAccessCheckEvent::ACTION_MANAGE . ').');
        }

        return $entry;
    }

    /** The current tenant's key ('' = the boards outside any tenant, without tenancy). */
    private function tenantKeyOf(UserInterface $user): string
    {
        if (!$this->tenantContext?->isEnabled()) {
            return '';
        }
        $tenant = $this->tenantContext->current($user) ?? throw new NotFoundHttpException('No tenant.');

        return $tenant->key;
    }

    /** The trash page when the bundle shows one, else the board (a host's own trash page links back itself). */
    private function trashUrl(TaskBoard $board): string
    {
        return isset($this->routes['board_trash']) && $this->trashPage ? $this->generateUrl($this->routes['board_trash']['name']) : ($board->isTrashed() ? $this->generateUrl($this->routes['index']['name'], ['boards' => 1]) : $this->boardUrl($board));
    }

    /**
     * The first slice of the deletion; the rest goes to `board.delete_continuation` (after the response by default).
     */
    private function erase(Request $request, TaskBoard $board, UserInterface $user): Response
    {
        $name    = $board->getName();
        $boardId = $board->getId();
        // The eraser checks the manage decision again; its AccessDeniedException is the firewall's 403.
        $progress = $this->eraser->deleteBoard($board, $user, $this->eraseBatchSize);
        if ($progress->done) {
            $this->logger->info('TaskBoard write: {action}', ['bundle' => 'nowo_task_board', 'action' => 'board_delete', 'board_id' => $boardId, 'tasks' => $progress->deleted]);
            $this->addFlash('success', $this->translator->trans('task_board.flash.board_deleted', ['%name%' => $name], TaskBoardPages::DOMAIN));
        } else {
            $this->logger->info('TaskBoard write: {action}', ['bundle' => 'nowo_task_board', 'action' => 'board_delete_progress', 'board_id' => $boardId, 'tasks' => $progress->deleted, 'remaining' => $progress->remaining]);
            if ($progress->cursor instanceof EraseCursor) {
                $this->continuation->schedule($board, $user, $progress->cursor);
            }
            $this->addFlash('info', $this->translator->trans('task_board.flash.board_delete_background', ['%name%' => $name, '%count%' => $progress->remaining], TaskBoardPages::DOMAIN));
        }

        // The board is gone: back to the boards, never to a target on the board itself.
        $target = $this->safeTarget($request);
        $index  = $this->generateUrl($this->routes['index']['name'], ['boards' => 1]);

        return $this->answerWrite($request, $target !== null && !str_contains($target, $boardId) ? $target : $index);
    }

    /**
     * Why the board may not be deleted (shown instead of the confirmation), null when it may: it follows a provider
     * (unlink it first), or a host listener refused it.
     */
    private function deleteRefusal(TaskBoard $board, BoardDeleteCheckEvent $check): ?string
    {
        if ($this->syncStore?->findConnection($board) instanceof TaskBoardConnection) {
            return $this->translator->trans('task_board.board_delete.refused_provider', [], TaskBoardPages::DOMAIN);
        }
        if ($check->isRefused()) {
            $reason = (string) $check->getRefusal();

            return $reason !== '' ? $reason : $this->translator->trans('task_board.board_delete.refused', [], TaskBoardPages::DOMAIN);
        }

        return null;
    }

    /**
     * @return FormInterface<TaskBoardFormData>
     */
    private function settingsForm(TaskBoard $board, TaskBoardFormData $data, Request $request): FormInterface
    {
        // The New board form's own options (icon, description widget), without the scope step or column sets.
        $options = $this->boardFormOptions;
        unset($options['advanced_slug']);

        $factory = $this->container->get('form.factory');
        if (!$factory instanceof FormFactoryInterface) {
            throw new LogicException('The form factory is missing.'); // @codeCoverageIgnore
        }

        return $factory->createNamed('task_board_settings', TaskBoardFormType::class, $data, [
            'settings' => true,
            // Since 3.11.1 (audit ZGN-I4): CSRF whatever the framework's default (the token id is the form's name); the
            // CSRF extension's default would win over a type default, so the caller sets it.
            'csrf_protection'       => true,
            'action'                => $this->generateUrl($this->routes['board_settings']['name'], ['boardId' => $board->getId()] + $this->targetQuery($request)),
            'icon_too_long_message' => $this->translator->trans('task_board.form.board.icon_too_long', [], TaskBoardPages::DOMAIN),
            'icon_invalid_message'  => $this->translator->trans('task_board.form.board.icon_invalid', [], TaskBoardPages::DOMAIN),
        ] + $options);
    }

    /**
     * The full page of a dialog (no JavaScript, or a host link): the board in the trail; a host's BreadcrumbKit trail
     * wins when it has one (`breadcrumbsMode: auto`).
     *
     * The form's view is the one the template renders too (one view: its fields are rendered once).
     */
    private function formPage(TaskBoard $board, string $title, ?FormView $form, string $submit, ?string $name = null): FormPage
    {
        $twig  = $this->container->get('twig');
        $label = TaskBoardTwigExtension::boardLabel($board);

        return new FormPage(
            new PageHeader(
                TaskBoardPages::label($title, ['%name%' => $name ?? $board->getName()]),
                $label,
                [],
                [
                    new Crumb(TaskBoardPages::label('task_board.index.title'), $this->generateUrl($this->routes['index']['name'], ['boards' => 1])),
                    new Crumb($label, $this->boardUrl($board)),
                ],
            ),
            $form,
            TaskBoardPages::label($submit),
            $this->boardUrl($board),
            bundle: TaskBoardPages::BUNDLE,
            layout: $twig instanceof Environment ? $this->pages->layout($twig) : null,
        );
    }

    /**
     * The board the person may manage: 404 for a board they cannot see (or another tenant's), 403 without the right.
     */
    private function managedBoard(string $boardId, UserInterface $user): TaskBoard
    {
        $board = $this->boardRepository->findById($boardId);
        if (!$board instanceof TaskBoard || $this->tenantContext?->owns($board, $user) === false || !$this->resourceAccessChecker->canViewBoard($user, $board)) {
            throw new NotFoundHttpException('Board not found.');
        }
        if (!$this->resourceAccessChecker->canManageBoard($user, $board)) {
            throw $this->createAccessDeniedException('Board management denied (' . BoardAccessCheckEvent::ACTION_MANAGE . ').');
        }

        return $board;
    }

    private function user(): UserInterface
    {
        $user = $this->getUser();
        if (!is_object($user) || !$this->accessChecker->canAccess($user)) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function answerWrite(Request $request, string $target): Response
    {
        return $this->remoteDialog()->isDialog($request)
            ? $this->remoteDialog()->redirect($target, request: $request)
            : new RedirectResponse($target);
    }

    private function boardUrl(TaskBoard $board): string
    {
        return $this->generateUrl($this->routes['board']['name'], ['boardId' => $board->getId()]);
    }

    /** The local page the dialog was opened from (`_target_path`), null when absent or unsafe. */
    private function safeTarget(Request $request): ?string
    {
        $target = $request->query->get('_target_path');
        if (!is_string($target) || !str_starts_with($target, '/') || preg_match('#^//|\\\\|[\x00-\x1f]#', $target) === 1) {
            return null;
        }

        return RemoteDialogTarget::tryPath($target, null);
    }

    /** @return array<string, string> the `_target_path` the form posts back, when safe */
    private function targetQuery(Request $request): array
    {
        $target = $this->safeTarget($request);

        return $target !== null ? ['_target_path' => $target] : [];
    }

    /** A 422 / 409 holds the person's values: never stored by a cache. */
    private function unstorable(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    private function remoteDialog(): RemoteDialogResponder
    {
        return $this->remoteDialog ?? new RemoteDialogResponder();
    }

    /**
     * REQ-OBS-001: the action and ids, never names or typed text.
     *
     * @param array<string, string> $extra
     */
    private function log(string $action, TaskBoard $board, array $extra): void
    {
        $this->logger->info('TaskBoard write: {action}', ['bundle' => 'nowo_task_board', 'action' => $action, 'board_id' => $board->getId()] + $extra);
    }
}
