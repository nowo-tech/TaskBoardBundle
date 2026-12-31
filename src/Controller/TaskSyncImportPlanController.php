<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Controller;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Form\CsrfActionType;
use Nowo\TaskBoardBundle\Form\ImportPlanStepFormType;
use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Security\TaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TenantAwareTaskBoardAccessCheckerInterface;
use Nowo\TaskBoardBundle\Sync\Dto\SyncProgress;
use Nowo\TaskBoardBundle\Sync\Dto\SyncReport;
use Nowo\TaskBoardBundle\Sync\Dto\SyncStatus;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncDirectory;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlan;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlanItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPersonMapping;
use Nowo\TaskBoardBundle\Sync\Hook\ConnectionChoice;
use Nowo\TaskBoardBundle\Sync\People\TaskSyncPersonRepository;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanException;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanItemStatus;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanLayout;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanPreviewer;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanRunnerInterface;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanService;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanStatus;
use Nowo\TaskBoardBundle\Sync\Plan\ImportPlanStep;
use Nowo\TaskBoardBundle\Sync\Plan\PlanRunRequest;
use Nowo\TaskBoardBundle\Sync\Plan\ReimportMode;
use Nowo\TaskBoardBundle\Sync\Provider\ContainerType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteContainer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Repository\ImportPlanStore;
use Nowo\TaskBoardBundle\Sync\Repository\SyncStore;
use Nowo\TaskBoardBundle\Sync\Status\StatusColumns;
use Nowo\TaskBoardBundle\Sync\View\SyncProgressPresenter;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenant;
use Nowo\TaskBoardBundle\Tenancy\TaskBoardTenantContext;
use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\UiKitBundle\View\Action;
use Nowo\UiKitBundle\View\Crumb;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\PageHeader;
use Nowo\UiKitBundle\View\ShowPage;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

use function array_column;
use function array_diff;
use function array_filter;
use function array_flip;
use function array_key_exists;
use function array_key_first;
use function array_map;
use function array_search;
use function array_slice;
use function array_sum;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_object;
use function is_string;
use function json_encode;
use function preg_match;

use const DATE_ATOM;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * Since 3.2.0 (CU-2, design §8): the guided import from ClickUp — connect → workspace → tree → boards → statuses →
 * fields → people → preview → run → summary. Every step is a full page without JavaScript (POST + redirect), with its
 * own CSRF token and the plan's version; the plan row holds the wizard's state. Only users who may import plans in the
 * tenant (`import_plan`, deny by default) reach these pages; everyone else gets 404, as for a plan of another tenant.
 * The progress endpoint is a read-only GET (counters only, `no-store`); with the inline runner it advances the plan.
 */
#[AsWriteChannel(WriteChannel::Web)]
final class TaskSyncImportPlanController extends AbstractController
{
    public const PROVIDER = 'clickup';

    /** Since 3.3.0 (CU-3): a provider field kept as a synced, read-only field (the default). */
    private const FIELD_SYNCED = 'synced';

    /** Since 3.3.0 (CU-3): a provider field not imported. */
    private const FIELD_EXCLUDED = 'excluded';

    private const PLAN_ID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    /** How many plans the list page shows. */
    private const LISTED = 50;

    /** How many levels a page keeps open in the tree (`MAX_OPEN` in plan-tree.ts is the same). */
    private const MAX_OPEN = 20;

    /** Since 3.26.1 (audit ZPY-v L1): the ids of a posted `opened` list looked at (the levels read stay within MAX_OPEN). */
    private const MAX_POSTED_OPEN = 100;

    /**
     * Since 3.26.0: the body field that asks a Tree disclosure POST for that one level (an HTML fragment) instead of the
     * page; the request is otherwise the same and passes the same checks.
     */
    public const FRAGMENT_FIELD = 'fragment';

    public const FRAGMENT_LEVEL = 'level';

    /**
     * Since 3.26.1 (audit ZPY-v2 L1): the body field of a fragment request with the level's ancestors, top first (comma
     * list). Those of them in `opened` are read first, so the read budget is never spent on other opened levels.
     */
    public const FRAGMENT_PATH_FIELD = 'path';

    /** Since 3.26.0: the response header that marks a tree level fragment (value {@see self::FRAGMENT_LEVEL}). */
    public const FRAGMENT_HEADER = 'X-Nowo-Task-Plan-Fragment';

    /** Since 3.35.1: a plan due for longer than this (seconds) has no worker taking it. */
    private const LATE_AFTER = 120;

    /** Since 3.35.1: the Tree step's refusals that load the plan again; any other is shown next to the tree, with the ticks. */
    private const TREE_RELOADS = [ImportPlanException::STALE, ImportPlanException::NOT_EDITABLE];

    /**
     * @param array<string, array{path: string, name: string}> $routes
     * @param array<string, string> $templates
     */
    public function __construct(
        private readonly TaskBoardAccessCheckerInterface $accessChecker,
        private readonly TaskBoardResourceAccessChecker $resourceAccessChecker,
        private readonly ImportPlanService $plans,
        private readonly ImportPlanPreviewer $previewer,
        private readonly ImportPlanStore $store,
        private readonly ImportPlanRunnerInterface $runner,
        private readonly TranslatorInterface $translator,
        private readonly array $routes,
        private readonly array $templates,
        private readonly ?string $dashboardRoute = null,
        private readonly ?TaskBoardTenantContext $tenantContext = null,
        private readonly ?TaskSyncPersonRepository $peopleRepository = null,
        private readonly bool $timeSink = false,
        private readonly int $pollInterval = 2000,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly TaskBoardPages $pages = new TaskBoardPages(),
        // Since 3.35.1: the running boards' own progress, and how it is shown.
        private readonly ?SyncStore $syncStore = null,
        private readonly ?SyncProgressPresenter $presenter = null,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[Route('/tools/task-board/import-plans', name: 'nowo_task_board_import_plans', methods: ['GET'])]
    public function plans(): Response
    {
        [$user, $tenant] = $this->requireImporter();

        return $this->render($this->templates['import_plans'], [
            'page'      => $this->page('task_board.import_plan.list.title', null),
            'plans'     => $this->store->forTenant($tenant?->key, self::LISTED),
            'newForm'   => $this->csrfForm('task_board_import_plan_new')->createView(),
            'templates' => $this->templates,
            'user'      => $user,
        ]);
    }

    #[Route('/tools/task-board/import-plans/new', name: 'nowo_task_board_import_plan_new', methods: ['POST'])]
    public function create(Request $request): RedirectResponse
    {
        [$user, $tenant] = $this->requireImporter();
        $this->denyUnlessValidCsrf($request, 'task_board_import_plan_new');
        $plan = $this->plans->draft($tenant?->key, $user, self::PROVIDER);
        $this->logWrite('import_plan_new', ['plan_id' => $plan->getId()]);

        return $this->toStep($plan, ImportPlanStep::Connect);
    }

    #[Route('/tools/task-board/import-plans/{planId}', name: 'nowo_task_board_import_plan', requirements: ['planId' => self::PLAN_ID], methods: ['GET'])]
    public function show(string $planId, Request $request): Response
    {
        [$user, $tenant] = $this->requireImporter();
        $plan            = $this->findPlan($planId, $tenant);
        $step            = $this->viewStep($plan, (string) $request->query->get('step', ''));

        // Since 3.35.1: the Lists step comes back as it was left, with the levels that hold its ticks.
        return $this->renderStep($plan, $step, $user, null, $step === ImportPlanStep::Tree ? $this->chosen($plan, ImportPlanService::REPORT_OPENED) ?? [] : []);
    }

    #[Route('/tools/task-board/import-plans/{planId}/step/{step}', name: 'nowo_task_board_import_plan_step', requirements: ['planId' => self::PLAN_ID, 'step' => ImportPlanStep::REQUIREMENT], methods: ['POST'])]
    public function save(string $planId, string $step, Request $request): Response
    {
        [$user, $tenant] = $this->requireImporter();
        $plan            = $this->findPlan($planId, $tenant);
        $current         = ImportPlanStep::from($step);
        if ($plan->getStatus() !== ImportPlanStatus::Draft || $current->position() > $plan->getStep()->position()) {
            throw new NotFoundHttpException('Step not found.');
        }
        $posted   = $request->request->all(ImportPlanStepFormType::NAME);
        $opened   = $this->opened($posted);
        $open     = $request->request->get('open');
        $fragment = $current === ImportPlanStep::Tree && $request->request->get(self::FRAGMENT_FIELD) === self::FRAGMENT_LEVEL;
        if ($current === ImportPlanStep::Tree && is_string($open) && preg_match(ImportPlanService::CONTAINER_ID, $open) === 1) {
            // Without script, a folder or space opens by a POST answered with the page (no provider call on a GET).
            $this->denyUnlessValidCsrf($request, 'task_board_import_plan_tree', $posted);
            // The boxes ticked so far stay ticked on the page with the new level.
            $ticked = array_values(array_filter((array) ($posted['containers'] ?? []), static fn (mixed $id): bool => is_string($id) && preg_match(ImportPlanService::CONTAINER_ID, $id) === 1));
            if ($fragment) {
                // Since 3.26.0: the same request with the marker answers only that level (the script swaps it in and
                // keeps its own list of opened levels within MAX_OPEN).
                return $this->treeLevel($plan, $user, $open, in_array($open, $opened, true) ? $opened : [...$opened, $open], $ticked, $this->path($request, $opened));
            }
            // Audit ZPY N1 / ZPY-v L1: the level asked for is kept; past MAX_OPEN a level no other one needs goes.
            [$opened, $tree, $refused] = $this->openLevel($plan, $opened, $open, $ticked);
            if ($refused) {
                // Audit ZPY-v2 L2: no level can go without losing a tick: the level is not opened and the page says so.
                $this->logRefused('import_plan_too_many_open');
                $form = $this->stepForm($plan, $current, $user, $opened, $ticked, $tree);
                $form->get('containers')->addError(new FormError($this->translator->trans('task_board.import_plan.tree.too_many_open', ['%max%' => self::MAX_OPEN], 'NowoTaskBoardBundle')));

                return $this->renderStep($plan, $current, $user, $form, $opened, Response::HTTP_UNPROCESSABLE_ENTITY, $ticked, $tree);
            }

            return $this->renderStep($plan, $current, $user, null, $opened, Response::HTTP_OK, $ticked, $tree);
        }
        if ($fragment) {
            // A fragment asks for a level: never a save.
            $this->denyUnlessValidCsrf($request, 'task_board_import_plan_tree', $posted);

            throw new NotFoundHttpException('Level not found.');
        }
        $tree = null;
        try {
            // Since 3.35.1: read once — an error page shows these levels, with the ticks as posted.
            $tree = $current === ImportPlanStep::Tree ? $this->tree($plan, $opened) : null;
            $form = $this->stepForm($plan, $current, $user, $opened, null, $tree);
        } catch (ImportPlanException $exception) {
            return $this->refused($plan, $current, $exception);
        }
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            if (!$form->isSubmitted() || $form->getErrors()->count() > 0) {
                $this->logRefused('csrf_invalid');

                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            return $this->renderStep($plan, $current, $user, $form, $opened, Response::HTTP_UNPROCESSABLE_ENTITY, null, $tree);
        }
        /** @var array<string, mixed> $data */
        $data    = $form->getData();
        $version = (int) $data['version'];
        try {
            $this->apply($plan, $current, $version, $data, $user, $tree ?? []);
        } catch (ImportPlanException $exception) {
            if ($current === ImportPlanStep::Tree && !in_array($exception->reason, self::TREE_RELOADS, true)) {
                // Since 3.26.0 (C9): shown next to the tree, the ticks kept (since 3.35.1 whatever the refusal).
                $this->logRefused('import_plan_' . $exception->reason);
                $form->get('containers')->addError(new FormError($this->translator->trans('task_board.import_plan.error.' . $exception->reason, ['%detail%' => (string) $exception->detail], 'NowoTaskBoardBundle')));

                return $this->renderStep($plan, $current, $user, $form, $opened, Response::HTTP_UNPROCESSABLE_ENTITY, null, $tree);
            }

            return $this->refused($plan, $current, $exception);
        }
        $this->logWrite('import_plan_' . $current->value, ['plan_id' => $planId]);

        return $this->toStep($plan, $current === ImportPlanStep::Preview ? ImportPlanStep::Run : $current->next());
    }

    /** *Re-import now* (every item, idempotent) or *Retry failed lists* of a finished plan. */
    #[Route('/tools/task-board/import-plans/{planId}/start', name: 'nowo_task_board_import_plan_start', requirements: ['planId' => self::PLAN_ID], methods: ['POST'])]
    public function start(string $planId, Request $request): RedirectResponse
    {
        [$user, $tenant] = $this->requireImporter();
        $plan            = $this->findPlan($planId, $tenant);
        $form            = $this->container->get('form.factory')->createNamed(ImportPlanStepFormType::NAME, ImportPlanStepFormType::class, null, ['step' => 'preview', 'version' => $plan->getVersion(), 'csrf_token_id' => 'task_board_import_plan_start']);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->logRefused('csrf_invalid');

            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        /** @var array{version: string, mode: string} $data */
        $data = $form->getData();
        try {
            $this->plans->start($plan, (int) $data['version'], $user, ReimportMode::from($data['mode']), $request->request->get('retry') === '1');
        } catch (ImportPlanException $exception) {
            $this->flashRefusal($exception);
        }
        $this->logWrite('import_plan_start', ['plan_id' => $planId]);

        return $this->toStep($plan, ImportPlanStep::Run);
    }

    /**
     * Progress of a plan as JSON (counters only). With the inline runner a due plan advances by one slice per poll.
     */
    #[Route('/tools/task-board/import-plans/{planId}/progress', name: 'nowo_task_board_import_plan_progress', requirements: ['planId' => self::PLAN_ID], methods: ['GET'])]
    public function progress(string $planId): JsonResponse
    {
        [$user, $tenant] = $this->requireImporter();
        $plan            = $this->findPlan($planId, $tenant);
        if ($this->runner->advancesOnPoll() && $plan->getStatus()->isActive()) {
            // The slice runs as the plan's starter, never as the one polling (audit ZBY-M1).
            $this->runner->dispatch(new PlanRunRequest($planId));
            $plan = $this->findPlan($planId, $tenant);
        }
        $view     = $this->progressView($plan);
        $response = new JsonResponse([
            'planId'    => $planId,
            'status'    => $plan->getStatus()->value,
            'terminal'  => !$plan->getStatus()->isActive(),
            'processed' => $view['processed'],
            'total'     => $view['total'],
            'summary'   => $view['summary'],
            'items'     => $view['items'],
            // Since 3.35.1: a change of `state` means that the page's notices, buttons and rows are others.
            'state' => $view['state'],
        ] + ($this->presenter?->json($view['view'], $this->twig()) ?? []));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/tools/task-board/import-plans/{planId}/cancel', name: 'nowo_task_board_import_plan_cancel', requirements: ['planId' => self::PLAN_ID], methods: ['POST'])]
    public function cancel(string $planId, Request $request): RedirectResponse
    {
        [, $tenant] = $this->requireImporter();
        $plan       = $this->findPlan($planId, $tenant);
        $this->denyUnlessValidCsrf($request, 'task_board_import_plan_cancel');
        $this->plans->cancel($plan);
        $this->logWrite('import_plan_cancel', ['plan_id' => $planId]);
        $this->addFlash('success', $this->translator->trans('task_board.import_plan.flash.cancelled', [], 'NowoTaskBoardBundle'));

        return $this->toStep($plan, ImportPlanStep::Run);
    }

    #[Route('/tools/task-board/import-plans/{planId}/resume', name: 'nowo_task_board_import_plan_resume', requirements: ['planId' => self::PLAN_ID], methods: ['POST'])]
    public function resume(string $planId, Request $request): RedirectResponse
    {
        [, $tenant] = $this->requireImporter();
        $plan       = $this->findPlan($planId, $tenant);
        $this->denyUnlessValidCsrf($request, 'task_board_import_plan_resume');
        $this->plans->resume($plan);
        $this->logWrite('import_plan_resume', ['plan_id' => $planId]);

        return $this->toStep($plan, ImportPlanStep::Run);
    }

    #[Route('/tools/task-board/import-plans/{planId}/delete', name: 'nowo_task_board_import_plan_delete', requirements: ['planId' => self::PLAN_ID], methods: ['POST'])]
    public function delete(string $planId, Request $request): RedirectResponse
    {
        [, $tenant] = $this->requireImporter();
        $plan       = $this->findPlan($planId, $tenant);
        $this->denyUnlessValidCsrf($request, 'task_board_import_plan_delete');
        try {
            $this->plans->delete($plan);
        } catch (ImportPlanException $exception) {
            $this->flashRefusal($exception);

            return $this->toStep($plan, ImportPlanStep::Run);
        }
        $this->logWrite('import_plan_delete', ['plan_id' => $planId]);
        $this->addFlash('success', $this->translator->trans('task_board.import_plan.flash.deleted', [], 'NowoTaskBoardBundle'));

        return $this->redirectToRoute($this->routes['import_plans']['name']);
    }

    /** *Download report (JSON)*: counts and ids only (design §8.9). */
    #[Route('/tools/task-board/import-plans/{planId}/report', name: 'nowo_task_board_import_plan_report', requirements: ['planId' => self::PLAN_ID], methods: ['GET'])]
    public function report(string $planId): Response
    {
        [, $tenant] = $this->requireImporter();
        $plan       = $this->findPlan($planId, $tenant);
        $items      = [];
        foreach ($this->store->items($plan) as $item) {
            $items[] = ['itemId' => $item->getId(), 'sourceType' => $item->getSourceType(), 'sourceId' => $item->getSourceId(), 'boardId' => $item->getBoardId(), 'status' => $item->getStatus()->value, 'errorCode' => $item->getErrorCode(), 'counts' => $item->getReport()];
        }
        $body = json_encode([
            'planId'      => $plan->getId(),
            'provider'    => $plan->getProvider(),
            'workspaceId' => $plan->getWorkspaceId(),
            'status'      => $plan->getStatus()->value,
            'errorCode'   => $plan->getErrorCode(),
            'startedAt'   => $plan->getStartedAt()?->format(DATE_ATOM),
            'finishedAt'  => $plan->getFinishedAt()?->format(DATE_ATOM),
            'counts'      => $plan->getReport(),
            'items'       => $items,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $response = new Response($body, Response::HTTP_OK, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store', 'Content-Disposition' => 'attachment; filename="import-plan-' . $plan->getId() . '.json"']);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, list<RemoteContainer>> $tree since 3.35.1: the levels the Tree step's form was made of
     */
    private function apply(TaskSyncImportPlan $plan, ImportPlanStep $step, int $version, array $data, UserInterface $user, array $tree): void
    {
        switch ($step) {
            case ImportPlanStep::Connect:
                $this->plans->chooseConnection($plan, $version, $this->connection($plan, $user, (string) $data['connection']));
                break;
            case ImportPlanStep::Workspace:
                $this->plans->chooseWorkspace($plan, $version, (string) $data['workspace'], $user);
                break;
            case ImportPlanStep::Tree:
                $options = [];
                foreach ([TaskSyncImportPlan::OPTION_COMMENTS, TaskSyncImportPlan::OPTION_ATTACHMENTS, TaskSyncImportPlan::OPTION_CHECKLISTS, TaskSyncImportPlan::OPTION_TIME, TaskSyncImportPlan::OPTION_UNMATCHED] as $name) {
                    if (array_key_exists($name, $data)) {
                        $options[$name] = $data[$name] === true;
                    }
                }
                /** @var list<string> $containers */
                $containers = $data['containers'];
                // Since 3.35.1: a ticked space or folder covers what is under it (ticked too or not).
                $covered    = self::covered($tree, $containers);
                $containers = array_values(array_filter($containers, static fn (string $id): bool => !isset($covered[$id])));
                $this->plans->chooseSources($plan, $version, $containers, ImportPlanLayout::from((string) $data['layout']), $options + [TaskSyncImportPlan::OPTION_PEOPLE => $plan->option(TaskSyncImportPlan::OPTION_PEOPLE, false)], self::levelsOf($tree, $containers));
                break;
            case ImportPlanStep::Boards:
                $choices = [];
                foreach ($this->store->items($plan) as $item) {
                    $choices[$item->getId()] = ['target' => (string) $data['t_' . $item->getId()], 'name' => (string) $data['n_' . $item->getId()]];
                }
                $this->plans->chooseBoards($plan, $version, $choices, $user, array_key_exists('listsAsTags', $data) ? $data['listsAsTags'] === true : null);
                break;
            case ImportPlanStep::Statuses:
                $choices = [];
                foreach ($this->plans->statusGroups($plan) as $group) {
                    foreach ($group['statuses'] as $index => $status) {
                        $choices[$group['key']][$index] = (string) $data['s_' . $group['key'] . '_' . $index];
                    }
                }
                $this->plans->mapStatuses($plan, $version, $choices);
                break;
            case ImportPlanStep::Fields:
                // Since 3.3.0 (CU-3): one choice per field — synced, excluded, or a native target.
                $fields   = $this->plans->fields($plan);
                $excluded = [];
                $native   = [];
                foreach ($fields as $field) {
                    $choice = (string) ($data[ImportPlanStepFormType::fieldName($field['id'])] ?? self::FIELD_SYNCED);
                    if ($choice === self::FIELD_EXCLUDED) {
                        $excluded[] = $field['id'];
                    } elseif ($choice !== self::FIELD_SYNCED) {
                        $native[$field['id']] = $choice;
                    }
                }
                $this->plans->chooseFields($plan, $version, $excluded, $native, $fields, $user);
                break;
            case ImportPlanStep::People:
                $this->plans->choosePeople($plan, $version, $data['peopleFirst'] === true);
                break;
            default:
                $mode = ReimportMode::from((string) $data['mode']);
                $this->plans->confirmPreview($plan, $version, $mode);
                $this->plans->start($plan, $plan->getVersion(), $user, $mode);
        }
    }

    /**
     * The form of a step, with the plan's current values (and the provider's choices for the step).
     *
     * @param list<string> $opened
     * @param list<string>|null $ticked the tree boxes ticked on the page that opened a level
     * @param array<string, list<RemoteContainer>>|null $tree the opened levels when already read
     *
     * @return FormInterface<mixed>
     */
    private function stepForm(TaskSyncImportPlan $plan, ImportPlanStep $step, UserInterface $user, array $opened, ?array $ticked = null, ?array $tree = null): FormInterface
    {
        $options = ['step' => $step->value, 'version' => $plan->getVersion(), 'action' => $this->generateUrl($this->routes['import_plan_step']['name'], ['planId' => $plan->getId(), 'step' => $step->value])];
        switch ($step) {
            case ImportPlanStep::Connect:
                $options['choices']  = $this->connectionChoices($plan, $user);
                $options['selected'] = $plan->getConnectionRef() !== '' ? $plan->getConnectionRef() : null;
                break;
            case ImportPlanStep::Workspace:
                $options['choices'] = [];
                foreach ($this->plans->workspaces($plan, $user) as $workspace) {
                    $options['choices'][$workspace->id] = $workspace->name;
                }
                $options['selected'] = $plan->getWorkspaceId() !== null ? 'w:' . $plan->getWorkspaceId() : null;
                if (count($options['choices']) === 1) {
                    // Since 3.26.0 (C7): the only workspace is chosen already.
                    $options['selected'] = array_key_first($options['choices']);
                }
                break;
            case ImportPlanStep::Tree:
                $options['choices']      = $this->treeChoices($tree ?? $this->tree($plan, $opened));
                $options['selected']     = array_values(array_filter($ticked ?? $this->chosen($plan, ImportPlanService::REPORT_CHOSEN) ?? array_map(static fn (TaskSyncImportPlanItem $item): string => $item->getSourceId(), $this->store->items($plan)), static fn (string $id): bool => array_key_exists($id, $options['choices'])));
                $options['opened']       = implode(',', $opened);
                $options['layout']       = $plan->getLayout()->value;
                $options['plan_options'] = $plan->getOptions();
                $options['time_option']  = $this->timeSink;
                break;
            case ImportPlanStep::Boards:
                $targets = [];
                foreach ($this->plans->targetBoards($plan, $user) as $board) {
                    $targets[$board->getId()] = $board->getName();
                }
                $options['items'] = [];
                foreach ($this->store->items($plan) as $item) {
                    $choices            = ['new' => $this->translator->trans('task_board.import_plan.boards.new', [], 'NowoTaskBoardBundle')] + $targets;
                    $options['items'][] = ['id' => $item->getId(), 'label' => $item->getSourceLabel(), 'name' => $item->getBoardName(), 'target' => $item->isCreateBoard() ? 'new' : (string) $item->getBoardId(), 'choices' => $choices];
                }
                // Since 3.26.0 (Q-IU-6): "lists become tags", on by default.
                $options['lists_as_tags'] = $this->plans->offersListsAsTags($plan) ? $plan->option(TaskSyncImportPlan::OPTION_LISTS_AS_TAGS, true) : null;
                break;
            case ImportPlanStep::Statuses:
                $options['groups'] = $this->statusTables($plan);
                break;
            case ImportPlanStep::Fields:
                $options['fields'] = $this->fieldRows($plan, $user);
                break;
            case ImportPlanStep::People:
                $options['people_first'] = $plan->option(TaskSyncImportPlan::OPTION_PEOPLE, false);
                break;
            default:
                $options['mode'] = $plan->getReimportMode()->value;
        }

        return $this->container->get('form.factory')->createNamed(ImportPlanStepFormType::NAME, ImportPlanStepFormType::class, null, $options);
    }

    /**
     * @param FormInterface<mixed>|null $form a submitted form with errors, or null (a new one)
     * @param list<string> $opened
     * @param list<string>|null $ticked the tree boxes ticked on the page that opened a level
     * @param array<string, list<RemoteContainer>>|null $tree the opened levels when already read
     */
    private function renderStep(TaskSyncImportPlan $plan, ImportPlanStep $step, UserInterface $user, ?FormInterface $form, array $opened, int $status = Response::HTTP_OK, ?array $ticked = null, ?array $tree = null): Response
    {
        $vars = [
            'page'      => $this->page('task_board.import_plan.title_provider', $plan),
            'plan'      => $plan,
            'step'      => $step,
            'steps'     => ImportPlanStep::cases(),
            'items'     => $this->store->items($plan),
            'templates' => $this->templates,
            'error'     => null,
            // Since 3.26.0: the stepper (the page shown is current) and the host's hint to fold its own chrome.
            'stepItems'      => $this->stepItems($plan, $step),
            'stepCompact'    => $this->stepCompact($plan, $step),
            'nowo_ui_chrome' => 'compact',
        ];
        try {
            $vars += $this->stepView($plan, $step, $user, $form, $opened, $ticked, $tree);
        } catch (ImportPlanException $exception) {
            $vars['error'] = $exception->reason;
            $vars['form']  = null;
        }

        return $this->render($this->templates['import_plan'], $vars, new Response(status: $status));
    }

    /**
     * @param FormInterface<mixed>|null $form
     * @param list<string> $opened
     * @param list<string>|null $ticked the tree boxes ticked on the page that opened a level
     * @param array<string, list<RemoteContainer>>|null $tree the opened levels when already read
     *
     * @return array<string, mixed>
     */
    private function stepView(TaskSyncImportPlan $plan, ImportPlanStep $step, UserInterface $user, ?FormInterface $form, array $opened, ?array $ticked = null, ?array $tree = null): array
    {
        if ($step === ImportPlanStep::Run) {
            return $this->runView($plan);
        }
        $vars = ['form' => ($form ?? $this->stepForm($plan, $step, $user, $opened, $ticked, $tree))->createView()];
        switch ($step) {
            case ImportPlanStep::Connect:
                $returnTo                  = $this->generateUrl($this->routes['import_plan']['name'], ['planId' => $plan->getId(), 'step' => ImportPlanStep::Connect->value]);
                $vars['connectUrl']        = $this->hostUrl($this->plans->connectUrl($plan, $returnTo));
                $vars['credentialFormUrl'] = $this->hostUrl($this->plans->credentialFormUrl($plan, $returnTo));
                $vars['connectionMeta']    = $this->connectionMeta($plan, $user);
                break;
            case ImportPlanStep::Tree:
                $vars['tree']   = $tree ?? $this->tree($plan, $opened);
                $vars['opened'] = $opened;
                // Since 3.35.1: the nodes a ticked ancestor already covers (id => its name), shown as included, not counted.
                $checked = [];
                foreach ($vars['form']['containers'] as $box) {
                    if ($box->vars['checked'] === true) {
                        $checked[] = (string) $box->vars['value'];
                    }
                }
                $vars['covered'] = self::covered($vars['tree'], $checked);
                break;
            case ImportPlanStep::Boards:
                $vars['listsAsTags'] = $this->plans->offersListsAsTags($plan);
                break;
            case ImportPlanStep::Statuses:
                $vars['tables'] = $this->statusTables($plan);
                break;
            case ImportPlanStep::Fields:
                $vars['fields'] = $this->plans->fields($plan);
                break;
            case ImportPlanStep::People:
                $vars['people'] = $this->peopleCounts($plan);
                break;
            case ImportPlanStep::Preview:
                $vars['preview']  = $this->previewer->preview($plan, $user);
                $vars['timeSink'] = $this->timeSink;
                break;
            default:
        }

        return $vars;
    }

    /**
     * Since 3.3.0 (CU-3, design §8.5): the Fields step's rows — per provider field *Synced, read-only*, *Do not import*
     * and, for a type a native field takes, *Create “name”* and the existing native fields of that type
     * ({@see ImportPlanService::nativeTargets()}); with the plan's saved choice.
     *
     * @return list<array{id: string, name: string, choices: array<string, string>, selected: string}>
     */
    private function fieldRows(TaskSyncImportPlan $plan, object $user): array
    {
        $targets  = null;
        $excluded = $plan->getExcludedFields();
        $native   = $plan->getNativeFields();
        $rows     = [];
        foreach ($this->plans->fields($plan) as $field) {
            $choices = [
                self::FIELD_SYNCED   => $this->translator->trans('task_board.import_plan.fields.synced', [], 'NowoTaskBoardBundle'),
                self::FIELD_EXCLUDED => $this->translator->trans('task_board.import_plan.fields.excluded', [], 'NowoTaskBoardBundle'),
            ];
            if ($field['nativeType'] !== null) {
                $targets ??= $this->plans->nativeTargets($plan, $user);
                $choices[TaskBoardConnection::NATIVE_CREATE] = $this->translator->trans('task_board.import_plan.fields.native_create', ['%name%' => $field['name']], 'NowoTaskBoardBundle');
                foreach ($targets as $id => $target) {
                    if ($target->getType()->value === $field['nativeType']) {
                        $choices[$id] = $this->translator->trans('task_board.import_plan.fields.native_existing', ['%name%' => $target->getName()], 'NowoTaskBoardBundle');
                    }
                }
            }
            $selected = $native[$field['id']] ?? (in_array($field['id'], $excluded, true) ? self::FIELD_EXCLUDED : self::FIELD_SYNCED);
            $rows[]   = ['id' => $field['id'], 'name' => $field['name'], 'choices' => $choices, 'selected' => isset($choices[$selected]) ? $selected : self::FIELD_SYNCED];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function runView(TaskSyncImportPlan $plan): array
    {
        $view        = $this->progressView($plan);
        $peopleBoard = $plan->getReport()['people_board'] ?? null;

        return [
            'form'     => null,
            'progress' => $view,
            // Since 3.35.1: the reason the plan waits for or ended with, never one that no longer holds.
            'notice'       => !$plan->getStatus()->isActive() || $this->waits($plan) ? $plan->getErrorCode() : null,
            'progressUrl'  => $plan->getStatus()->isActive() ? $this->generateUrl($this->routes['import_plan_progress']['name'], ['planId' => $plan->getId()]) : null,
            'pollInterval' => $this->pollInterval,
            // Since 3.26.0 (Q-C-4): the inline runner advances only while this page polls, so the page asks to stay open.
            'advancesOnPoll' => $this->runner->advancesOnPoll(),
            'cancelForm'     => $plan->getStatus()->isActive() ? $this->csrfForm('task_board_import_plan_cancel')->createView() : null,
            // Since 3.35.1: not between two slices (nothing to resume there), unless the next one is late.
            'resumeForm'  => $this->waits($plan) ? $this->csrfForm('task_board_import_plan_resume')->createView() : null,
            'deleteForm'  => !$plan->getStatus()->isActive() ? $this->csrfForm('task_board_import_plan_delete')->createView() : null,
            'restartForm' => $plan->getStatus()->isTerminal() ? $this->container->get('form.factory')->createNamed(ImportPlanStepFormType::NAME, ImportPlanStepFormType::class, null, ['step' => 'preview', 'version' => $plan->getVersion(), 'mode' => $plan->getReimportMode()->value, 'csrf_token_id' => 'task_board_import_plan_start'])->createView() : null,
            'peopleUrl'   => is_string($peopleBoard) && $peopleBoard !== '' && isset($this->routes['board_connection_people']) ? $this->generateUrl($this->routes['board_connection_people']['name'], ['boardId' => $peopleBoard]) : null,
            // Since 3.35.1: the boards that are in and still have details to read (item id => what the next runs do).
            'pendingItems' => $this->pendingItems($plan),
            'failedItems'  => count(array_filter($this->store->items($plan), static fn (TaskSyncImportPlanItem $item): bool => $item->getStatus() === ImportPlanItemStatus::Failed)),
        ];
    }

    /**
     * Since 3.35.1: what the runs of an ended plan left to read, from their own reports.
     *
     * @return array<string, string>
     */
    private function pendingItems(TaskSyncImportPlan $plan): array
    {
        if ($plan->getStatus()->isActive()) {
            return [];
        }
        $done    = array_values(array_filter($this->store->items($plan), static fn (TaskSyncImportPlanItem $item): bool => $item->getStatus() === ImportPlanItemStatus::Succeeded));
        $runs    = $this->syncStore?->findRuns(array_values(array_filter(array_map(static fn (TaskSyncImportPlanItem $item): ?string => $item->getRunId(), $done), is_string(...)))) ?? [];
        $pending = [];
        foreach ($done as $item) {
            $run  = $runs[(string) $item->getRunId()] ?? null;
            $text = $run?->getReport() instanceof SyncReport && $run->getStatus() === SyncStatus::Succeeded ? $this->presenter?->outcome($run->getReport(), SyncStatus::Succeeded) : null;
            if ($text !== null) {
                $pending[$item->getId()] = $text;
            }
        }

        return $pending;
    }

    /**
     * Since 3.35.1 the board being imported is read from its own run, which moves inside a page; `view` is what
     * {@see SyncProgressPresenter} shows (of that board, or the boards done), `state` changes with the page's content.
     * The counts of the summary are the sum of the items' own, which the page's table shows, while it runs and at its end.
     *
     * @return array{processed: int, total: int, summary: string, items: list<array{id: string, status: string, processed: int, total: int, errorCode: string|null, created: int, updated: int, skipped: int}>, state: string, view: array{phase: string, phaseLabel: string, totalKind: string, bar: array{value: int, max: int}|null, details: array{pending: int, minutes: int|null}|null, at: DateTimeImmutable|null, line: string}}
     */
    private function progressView(TaskSyncImportPlan $plan): array
    {
        $rows = $this->store->items($plan);
        $live = $plan->getStatus()->isActive() ? $this->syncStore?->runningRuns(array_values(array_filter(array_map(static fn (TaskSyncImportPlanItem $item): ?string => $item->getStatus() === ImportPlanItemStatus::Running ? $item->getConnectionId() : null, $rows), is_string(...)))) ?? [] : [];

        $items = [];
        $shown = null;
        $known = $rows !== [];
        $late  = 0;
        foreach ($rows as $item) {
            $report = $item->getReport();
            $left   = $item->getStatus() === ImportPlanItemStatus::Running ? $report[TaskSyncImportPlanItem::REPORT_DETAILS] ?? 0 : 0;
            $late += $left;
            $run = $live[(string) $item->getConnectionId()] ?? null;
            if ($run?->getReport() instanceof SyncReport) {
                $shown  = ['name' => $item->getBoardName(), 'view' => $this->presenter?->present($run->getReport(), $run->getStatus())];
                $report = ['processed' => $run->getReport()->processed(), 'total' => $run->getReport()->total ?? 0, 'created' => $run->getReport()->created, 'updated' => $run->getReport()->updated, 'skipped' => $run->getReport()->skipped()] + $report;
            }
            // A board this import has not reached keeps the report of the import before: none of it is of this one.
            $reached = $item->getStatus() !== ImportPlanItemStatus::Pending;
            $known   = $known && ($left > 0 || $item->getStatus() === ImportPlanItemStatus::Succeeded || $item->getStatus() === ImportPlanItemStatus::Failed || ($report['total'] ?? 0) > ($report['processed'] ?? 0));
            $done    = $item->getStatus() === ImportPlanItemStatus::Succeeded || $item->getStatus() === ImportPlanItemStatus::Failed;
            $total   = max($report['total'] ?? 0, $report['processed'] ?? 0, 1);
            $items[] = ['id' => $item->getId(), 'status' => $item->getStatus()->value, 'processed' => $done ? $total : min($report['processed'] ?? 0, $total), 'total' => $total, 'errorCode' => $item->getErrorCode(), 'created' => $reached ? $report['created'] ?? 0 : 0, 'updated' => $reached ? $report['updated'] ?? 0 : 0, 'skipped' => $reached ? $report['skipped'] ?? 0 : 0];
        }
        $processed = array_sum(array_map(static fn (array $item): int => $item['processed'], $items));
        $total     = array_sum(array_map(static fn (array $item): int => $item['total'], $items));

        return [
            'processed' => $processed,
            'total'     => $total,
            'items'     => $items,
            'state'     => $this->pageState($plan, $items),
            'view'      => $this->view($items, $shown, $late, $known ? ['value' => $processed, 'max' => $total] : null),
            'summary'   => $this->translator->trans('task_board.import_plan.progress.summary', [
                '%status%'  => $this->translator->trans('task_board.import_plan.status.' . ($plan->getStatus() === ImportPlanStatus::Paused && !$this->waits($plan) ? ImportPlanStatus::Running->value : $plan->getStatus()->value), [], 'NowoTaskBoardBundle'),
                '%done%'    => (string) count(array_filter($items, static fn (array $item): bool => $item['status'] === ImportPlanItemStatus::Succeeded->value)),
                '%count%'   => count($items),
                '%boards%'  => (string) count($items),
                '%created%' => (string) array_sum(array_column($items, 'created')),
                '%updated%' => (string) array_sum(array_column($items, 'updated')),
            ], 'NowoTaskBoardBundle'),
        ];
    }

    /**
     * Since 3.35.1: how the plan is shown while it runs — the board being imported by its own run, else the details left,
     * else the boards done. The bar of several boards is of tasks when every total is known, else of boards.
     *
     * @param list<array{id: string, status: string, processed: int, total: int, errorCode: string|null, created: int, updated: int, skipped: int}> $items
     * @param array{name: string, view: array{phase: string, phaseLabel: string, totalKind: string, bar: array{value: int, max: int}|null, details: array{pending: int, minutes: int|null}|null, at: DateTimeImmutable|null, line: string}|null}|null $shown
     * @param array{value: int, max: int}|null $tasks
     *
     * @return array{phase: string, phaseLabel: string, totalKind: string, bar: array{value: int, max: int}|null, details: array{pending: int, minutes: int|null}|null, at: DateTimeImmutable|null, line: string}
     */
    private function view(array $items, ?array $shown, int $details, ?array $tasks): array
    {
        $done = count(array_filter($items, static fn (array $item): bool => $item['status'] === ImportPlanItemStatus::Succeeded->value || $item['status'] === ImportPlanItemStatus::Failed->value));
        $view = $shown['view'] ?? null;
        if ($view === null) {
            $view = ['phase' => $details > 0 ? SyncProgress::DETAILS : SyncProgress::TASKS, 'phaseLabel' => '', 'totalKind' => 'unknown', 'bar' => null, 'details' => $details > 0 ? ['pending' => $details, 'minutes' => null] : null, 'at' => null, 'line' => $details > 0 ? $this->presenter?->details($details, null) ?? '' : ''];
        } else {
            $view['line'] = ($shown['name'] ?? '') . ' · ' . $view['line'];
        }
        if (count($items) !== 1) {
            $view['totalKind'] = $tasks === null ? 'unknown' : ($done === count($items) ? 'exact' : 'estimated');
            $view['bar']       = $tasks ?? ['value' => $done, 'max' => max(1, count($items))];
        }

        return $view;
    }

    /**
     * Since 3.35.1: whether the plan waits for something said on the page (its code), or its next slice is late (no worker
     * took it): *Resume* then asks for one. Between two slices a plan is paused for a moment and goes on by itself.
     */
    private function waits(TaskSyncImportPlan $plan): bool
    {
        return in_array($plan->getStatus(), [ImportPlanStatus::Paused, ImportPlanStatus::RateLimited], true)
            && ($plan->getErrorCode() !== null || !$plan->getResumeAt() instanceof DateTimeImmutable || $plan->getResumeAt()->getTimestamp() < $this->clock->now()->getTimestamp() - self::LATE_AFTER);
    }

    /**
     * Since 3.35.1: what the page shows depends on it: why the plan waits or how it ended, else the boards done.
     *
     * @param list<array{id: string, status: string, processed: int, total: int, errorCode: string|null, created: int, updated: int, skipped: int}> $items
     */
    private function pageState(TaskSyncImportPlan $plan, array $items): string
    {
        if (!$plan->getStatus()->isActive() || $this->waits($plan)) {
            return $plan->getStatus()->value . ':' . $plan->getErrorCode();
        }

        return 'active:' . count(array_filter($items, static fn (array $item): bool => $item['status'] === ImportPlanItemStatus::Succeeded->value || $item['status'] === ImportPlanItemStatus::Failed->value));
    }

    private function twig(): ?Environment
    {
        $twig = $this->container->get('twig');

        return $twig instanceof Environment ? $twig : null;
    }

    /**
     * The tables of the Statuses step, with the column choices and the current (or default) choice per status.
     *
     * @return list<array{key: string, statuses: list<string>, types: list<string|null>, columns: array<string, string>, selected: list<string>, items: list<string>}>
     */
    private function statusTables(TaskSyncImportPlan $plan): array
    {
        $tables = [];
        foreach ($this->plans->statusGroups($plan) as $group) {
            $columns = [StatusColumns::CREATE => $this->translator->trans('task_board.import_plan.statuses.create', [], 'NowoTaskBoardBundle')];
            $columns += $group['columns'];
            $columns[StatusColumns::SKIP] = $this->translator->trans('task_board.import_plan.statuses.skip', [], 'NowoTaskBoardBundle');
            $current                      = $group['items'][0]->getStatusMap();
            $selected                     = [];
            foreach ($group['statuses'] as $index => $status) {
                $chosen     = $current[$index]['column'] ?? null;
                $selected[] = is_string($chosen) && array_key_exists($chosen, $columns) ? $chosen : ImportPlanService::defaultColumn($status->name, $group['columns']);
            }
            $tables[] = [
                'key'      => $group['key'],
                'statuses' => array_map(static fn (RemoteStatus $status): string => $status->name, $group['statuses']),
                'types'    => array_map(static fn (RemoteStatus $status): ?string => $status->type?->value, $group['statuses']),
                'columns'  => $columns,
                'selected' => $selected,
                'items'    => array_map(static fn (TaskSyncImportPlanItem $item): string => $item->getBoardName(), $group['items']),
            ];
        }

        return $tables;
    }

    /**
     * The opened levels of the Tree step: the workspace's children, then each opened space or folder.
     *
     * @param list<string> $opened
     *
     * @return array<string, list<RemoteContainer>> parent id ('' = top) => children
     */
    private function tree(TaskSyncImportPlan $plan, array $opened): array
    {
        return $this->readLevels($plan, $opened)[0];
    }

    /**
     * Audit ZPY L2: the levels a fragment needs — the workspace's, then only the opened levels read until `$open` is
     * known (its ancestors), then `$open`'s own. The ZBY-L1 rule holds: `$open` must be a space or folder listed by a
     * level read here, else 404.
     *
     * @param list<string> $opened
     * @param list<string> $path the posted ancestors of `$open` that are among `$opened`, top first
     *
     * @return array<string, list<RemoteContainer>>
     */
    private function treeTo(TaskSyncImportPlan $plan, array $opened, string $open, array $path = []): array
    {
        // Audit ZPY-v2 L1: the level's ancestors first (the read budget is not spent on other opened levels).
        [$tree, , $known] = $this->readLevels($plan, array_values(array_unique([...$path, ...$opened])), $open);
        if (!($known[$open] ?? false)) {
            throw new NotFoundHttpException('Level not found.');
        }
        $tree[$open] = $this->plans->level($plan, $open);

        return $tree;
    }

    /**
     * The opened levels, whatever their order (audit ZPY-v M1): passes over `$opened` until no new level becomes
     * known. Audit ZBY-L1: a level is read only once a level read before (the workspace's first) listed it as a space
     * or folder; anything else is ignored. Each level is read once, at most MAX_OPEN of them (MAX_OPEN - 1 plus
     * `$until`'s own for a fragment). With `$until`, reading stops as soon as that level is known (its ancestors only).
     * Returns the levels read, the level that listed each node ('' = top) and whether each listed node may be opened.
     *
     * @param list<string> $opened
     *
     * @return array{0: array<string, list<RemoteContainer>>, 1: array<string, string>, 2: array<string, bool>}
     */
    private function readLevels(TaskSyncImportPlan $plan, array $opened, ?string $until = null): array
    {
        $tree    = ['' => $this->plans->level($plan, null)];
        $parents = [];
        $known   = [];
        foreach ($tree[''] as $node) {
            $known[$node->id]   = $node->type !== ContainerType::List;
            $parents[$node->id] = '';
        }
        $budget = self::MAX_OPEN - ($until === null ? 0 : 1);
        $reads  = 0;
        do {
            $progress = false;
            foreach ($opened as $id) {
                if (($until !== null && isset($known[$until])) || $reads >= $budget) {
                    break 2;
                }
                if ($id === $until || isset($tree[$id]) || !($known[$id] ?? false)) {
                    continue;
                }
                $tree[$id] = $this->plans->level($plan, $id);
                ++$reads;
                $progress = true;
                foreach ($tree[$id] as $node) {
                    $known[$node->id] ??= $node->type !== ContainerType::List;
                    $parents[$node->id] ??= $id;
                }
            }
        } while ($progress);

        return [$tree, $parents, $known];
    }

    /**
     * The page path (no script) of a chevron: `$open` joins the opened levels. Audit ZPY-v L1: past MAX_OPEN a level
     * goes that is no ancestor of a kept level or of `$open`, the oldest with no ticked box. Audit ZPY-v2 L2: a level
     * with a ticked box never goes; when no level can go, `$open` is not opened and the third value is true (the page
     * says why).
     *
     * @param list<string> $opened
     * @param list<string> $ticked
     *
     * @return array{0: list<string>, 1: array<string, list<RemoteContainer>>, 2: bool} the opened levels, their tree and whether `$open` was refused
     */
    private function openLevel(TaskSyncImportPlan $plan, array $opened, string $open, array $ticked): array
    {
        if (in_array($open, $opened, true)) {
            $tree = $this->tree($plan, $opened);

            return [array_values(array_filter($opened, static fn (string $id): bool => isset($tree[$id]))), $tree, false];
        }
        [$tree, $parents, $known] = $this->readLevels($plan, $opened);
        $kept                     = array_values(array_filter($opened, static fn (string $id): bool => isset($tree[$id])));
        while (count($kept) >= self::MAX_OPEN) {
            $evict = $this->evictable($kept, $parents, $tree, $open, $ticked);
            if ($evict === null) {
                break;
            }
            $kept = array_values(array_diff($kept, [$evict]));
            unset($tree[$evict]);
        }
        if (!($known[$open] ?? false)) {
            return [$kept, $tree, false];
        }
        if (count($kept) >= self::MAX_OPEN) {
            return [$kept, $tree, true];
        }
        $tree[$open] = $this->plans->level($plan, $open);
        $kept[]      = $open;

        return [$kept, $tree, false];
    }

    /**
     * @param list<string> $kept
     * @param array<string, string> $parents
     * @param array<string, list<RemoteContainer>> $tree
     * @param list<string> $ticked
     */
    private function evictable(array $kept, array $parents, array $tree, string $open, array $ticked): ?string
    {
        $ancestors = [];
        foreach ([...$kept, $open] as $id) {
            $seen = 0;
            for ($parent = $parents[$id] ?? ''; $parent !== '' && $seen <= count($parents); $parent = $parents[$parent] ?? '') {
                $ancestors[$parent] = true;
                ++$seen;
            }
        }
        $ticks  = array_flip($ticked);
        $leaves = array_values(array_filter($kept, static fn (string $id): bool => !isset($ancestors[$id])));
        foreach ($leaves as $id) {
            $ticksHere = array_filter($tree[$id] ?? [], static fn (RemoteContainer $node): bool => isset($ticks[$node->id]));
            if ($ticksHere === []) {
                return $id;
            }
        }

        // Audit ZPY-v2 L2: a level whose boxes hold ticks never goes (its ticks would be dropped unseen).
        return null;
    }

    /**
     * Since 3.35.1: what the draft keeps of the Tree step ({@see ImportPlanService::chooseSources()}); null for a draft
     * that keeps nothing of it.
     *
     * @return list<string>|null
     */
    private function chosen(TaskSyncImportPlan $plan, string $key): ?array
    {
        $ids = $plan->getReport()[$key] ?? null;

        return is_array($ids) ? $ids : null;
    }

    /**
     * Since 3.35.1: the nodes under a ticked one, with the name of the nearest ticked ancestor.
     *
     * @param array<string, list<RemoteContainer>> $tree
     * @param list<string> $ticked
     *
     * @return array<string, string> node id => the ancestor's name
     */
    private static function covered(array $tree, array $ticked): array
    {
        $covered = [];
        $walk    = static function (string $parent, ?string $by) use (&$walk, &$covered, $tree, $ticked): void {
            foreach ($tree[$parent] ?? [] as $node) {
                if ($by !== null) {
                    $covered[$node->id] = $by;
                }
                if (isset($tree[$node->id])) {
                    $walk($node->id, in_array($node->id, $ticked, true) ? $node->name : $by);
                }
            }
        };
        $walk('', null);

        return $covered;
    }

    /**
     * Since 3.35.1: the opened levels (not the first) on the way to a ticked node, parents first.
     *
     * @param array<string, list<RemoteContainer>> $tree
     * @param list<string> $ticked
     *
     * @return list<string>
     */
    private static function levelsOf(array $tree, array $ticked): array
    {
        $levels = [];
        $walk   = static function (string $parent, array $path) use (&$walk, &$levels, $tree, $ticked): void {
            foreach ($tree[$parent] ?? [] as $node) {
                if (in_array($node->id, $ticked, true)) {
                    $levels = [...$levels, ...$path];
                }
                if (isset($tree[$node->id])) {
                    $walk($node->id, [...$path, $node->id]);
                }
            }
        };
        $walk('', []);

        return array_values(array_unique($levels));
    }

    /**
     * Every node of the opened levels a user may tick: lists, folders and spaces.
     *
     * @param array<string, list<RemoteContainer>> $tree
     *
     * @return array<string, string>
     */
    private function treeChoices(array $tree): array
    {
        $choices = [];
        foreach ($tree as $level) {
            foreach ($level as $node) {
                if ($node->type !== ContainerType::Workspace) {
                    $choices[$node->id] = $node->name;
                }
            }
        }

        return $choices;
    }

    /**
     * @param array<string, mixed> $posted
     *
     * @return list<string>
     */
    private function opened(array $posted): array
    {
        $raw = is_string($posted['opened'] ?? null) ? $posted['opened'] : '';
        // Since 3.28.0 (audit ZQA nit): a posted list is split at most MAX_POSTED_OPEN times (the rest, one piece with its
        // commas, is no id), so a huge body costs no more than the ids looked at.
        $opened = array_values(array_filter(explode(',', $raw, self::MAX_POSTED_OPEN + 1), static fn (string $id): bool => preg_match(ImportPlanService::CONTAINER_ID, $id) === 1));

        // Audit ZPY-v L1: the script keeps the list within MAX_OPEN (ancestors kept). A longer posted list is only cut
        // at MAX_POSTED_OPEN ids: ids no read level lists cost no provider call, and at most MAX_OPEN levels are read.
        return array_slice(array_values(array_unique($opened)), 0, self::MAX_POSTED_OPEN);
    }

    /**
     * Since 3.26.1 (audit ZPY-v2 L1): the posted ancestors of a fragment's level, top first — only ids of `$opened` (the
     * levels the page says were read), so the fragment never reads a level the page did not open.
     *
     * @param list<string> $opened
     *
     * @return list<string>
     */
    private function path(Request $request, array $opened): array
    {
        $raw = $request->request->get(self::FRAGMENT_PATH_FIELD);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        // Since 3.28.0 (audit ZQA nit): split at most MAX_OPEN - 1 times, like `opened`.
        return array_slice(array_values(array_unique(array_filter(explode(',', $raw, self::MAX_OPEN), static fn (string $id): bool => in_array($id, $opened, true)))), 0, self::MAX_OPEN - 1);
    }

    /**
     * The tenant's connections as radio labels ("<label> · …a1b2 · OAuth").
     *
     * @return array<string, string>
     */
    private function connectionChoices(TaskSyncImportPlan $plan, UserInterface $user): array
    {
        $choices = [];
        foreach ($this->plans->connections($plan, $user) as $choice) {
            $choices[$choice->ref] = $this->translator->trans('task_board.import_plan.connect.choice', [
                '%label%' => $choice->label,
                '%last%'  => $choice->lastFour,
                '%kind%'  => $this->translator->trans('task_board.import_plan.connect.kind.' . $choice->kind->value, [], 'NowoTaskBoardBundle'),
            ], 'NowoTaskBoardBundle');
        }

        return $choices;
    }

    private function connection(TaskSyncImportPlan $plan, UserInterface $user, string $ref): ConnectionChoice
    {
        return array_values(array_filter($this->plans->connections($plan, $user), static fn (ConnectionChoice $choice): bool => $choice->ref === $ref))[0] ?? throw new ImportPlanException(ImportPlanException::CREDENTIAL);
    }

    /**
     * @return array{mapped: int, unreviewed: int, total: int, reviewed: bool}
     */
    private function peopleCounts(TaskSyncImportPlan $plan): array
    {
        $directory = $this->peopleRepository instanceof TaskSyncPersonRepository ? $plan->getDirectory() : null;
        $counts    = $directory instanceof TaskSyncDirectory && $this->peopleRepository instanceof TaskSyncPersonRepository ? $this->peopleRepository->mappingCounts($directory) : [];

        return [
            'mapped'     => ($counts[TaskSyncPersonMapping::Auto->value] ?? 0) + ($counts[TaskSyncPersonMapping::Manual->value] ?? 0),
            'unreviewed' => $directory instanceof TaskSyncDirectory && $this->peopleRepository instanceof TaskSyncPersonRepository ? $this->peopleRepository->unreviewedCount($directory) : 0,
            'total'      => array_sum($counts),
            'reviewed'   => $directory?->getReviewedAt() instanceof DateTimeImmutable,
        ];
    }

    /** The step a GET shows: the asked one when it was reached, else the furthest; a started plan shows its run. */
    private function viewStep(TaskSyncImportPlan $plan, string $asked): ImportPlanStep
    {
        if ($plan->getStatus() !== ImportPlanStatus::Draft) {
            return ImportPlanStep::Run;
        }
        // A draft's furthest page is its preview (Run is reached by starting it).
        $furthest = $plan->getStep() === ImportPlanStep::Run ? ImportPlanStep::Preview : $plan->getStep();
        $step     = ImportPlanStep::tryFrom($asked);

        return $step instanceof ImportPlanStep && $step->position() <= $furthest->position() ? $step : $furthest;
    }

    private function refused(TaskSyncImportPlan $plan, ImportPlanStep $step, ImportPlanException $exception): RedirectResponse
    {
        $this->flashRefusal($exception);

        return $this->toStep($plan, $step);
    }

    private function flashRefusal(ImportPlanException $exception): void
    {
        $this->logRefused('import_plan_' . $exception->reason);
        $this->addFlash('error', $this->translator->trans('task_board.import_plan.error.' . $exception->reason, ['%detail%' => (string) $exception->detail], 'NowoTaskBoardBundle'));
    }

    private function toStep(TaskSyncImportPlan $plan, ImportPlanStep $step): RedirectResponse
    {
        return $this->redirectToRoute($this->routes['import_plan']['name'], ['planId' => $plan->getId()] + ($step === ImportPlanStep::Run ? [] : ['step' => $step->value]));
    }

    /** The shared page model: the plan's workspace in the subtitle, back to the plans and to the boards. */
    private function page(string $title, ?TaskSyncImportPlan $plan): ShowPage
    {
        $twig      = $this->container->get('twig');
        $plans     = $this->generateUrl($this->routes['import_plans']['name']);
        $actions   = $plan instanceof TaskSyncImportPlan ? [new Action(label: TaskBoardPages::label('task_board.import_plan.list.back'), href: $plans)] : [];
        $actions[] = Action::route('custom', $this->routes['index']['name'], [], TaskBoardPages::label('task_board.import_plan.back_boards'));
        if ($this->dashboardRoute !== null) {
            $actions[] = Action::route('custom', $this->dashboardRoute, [], TaskBoardPages::label('task_board.action.back'));
        }

        return new ShowPage(
            new PageHeader(
                TaskBoardPages::label($title, $plan instanceof TaskSyncImportPlan ? ['%provider%' => $this->providerName($plan)] : []),
                $this->subtitle($plan),
                $actions,
                $plan instanceof TaskSyncImportPlan ? [new Crumb(TaskBoardPages::label('task_board.import_plan.list.title'), $plans)] : [],
                breadcrumbsMode: 'own',
            ),
            bundle: TaskBoardPages::BUNDLE,
            layout: $twig instanceof Environment ? $this->pages->layout($twig) : null,
        );
    }

    /** Since 3.26.0 (C2): the provider's name ("ClickUp"), else its id. */
    private function providerName(TaskSyncImportPlan $plan): string
    {
        try {
            return $this->translator->trans($this->plans->provider($plan)->labelKey(), [], 'NowoTaskBoardBundle');
        } catch (ImportPlanException) {
            return $plan->getProvider();
        }
    }

    /** Since 3.26.0 (C2): the plan's workspace, and its source once lists were chosen ("Workspace · Space 1"). */
    private function subtitle(?TaskSyncImportPlan $plan): Label
    {
        if ($plan?->getWorkspaceName() === null) {
            return TaskBoardPages::label('task_board.import_plan.subtitle');
        }
        $items = $this->store->items($plan);
        if ($items === []) {
            return TaskBoardPages::label('task_board.import_plan.subtitle_workspace', ['%workspace%' => $plan->getWorkspaceName()]);
        }

        return TaskBoardPages::label('task_board.import_plan.subtitle_source', [
            '%workspace%' => $plan->getWorkspaceName(),
            '%source%'    => count($items) === 1 ? $items[0]->getSourceLabel() : $this->translator->trans('task_board.import_plan.sources', ['%count%' => (string) count($items)], 'NowoTaskBoardBundle'),
        ]);
    }

    /**
     * Since 3.26.0 (C3): the stepper — one marker per step (Run is the page itself). The page shown is the current step,
     * the steps before it are done (links back while the plan is a draft), the ones after it inert; the first step not
     * reached yet says what opens it. A started plan shows every step done, without links.
     *
     * @return list<array{label: string, status: string, href: string|null, hint: string|null}>
     */
    private function stepItems(TaskSyncImportPlan $plan, ImportPlanStep $shown): array
    {
        $draft    = $plan->getStatus() === ImportPlanStatus::Draft;
        $furthest = $plan->getStep() === ImportPlanStep::Run ? ImportPlanStep::Preview : $plan->getStep();
        $items    = [];
        foreach (self::markers() as $marker) {
            $status  = !$draft || $marker->position() < $shown->position() ? 'done' : ($marker === $shown ? 'current' : 'upcoming');
            $items[] = [
                'label'  => $this->stepLabel($marker),
                'status' => $status,
                'href'   => $draft && $status === 'done' ? $this->generateUrl($this->routes['import_plan']['name'], ['planId' => $plan->getId(), 'step' => $marker->value]) : null,
                'hint'   => $draft && $status === 'upcoming' && $marker->position() === $furthest->position() + 1
                    ? $this->translator->trans('task_board.import_plan.steps.available_after', ['%step%' => $this->stepLabel($furthest)], 'NowoTaskBoardBundle')
                    : null,
            ];
        }

        return $items;
    }

    /** Since 3.26.0 (C3): the stepper on a narrow screen — "Step 3 of 8 · Lists" (a started plan: the steps' name). */
    private function stepCompact(TaskSyncImportPlan $plan, ImportPlanStep $shown): string
    {
        $markers = self::markers();
        $index   = array_search($shown, $markers, true);
        if ($plan->getStatus() !== ImportPlanStatus::Draft || $index === false) {
            return $this->translator->trans('task_board.import_plan.steps', [], 'NowoTaskBoardBundle');
        }

        return $this->translator->trans('task_board.import_plan.steps.compact', ['%n%' => (string) ($index + 1), '%total%' => (string) count($markers), '%label%' => $this->stepLabel($shown)], 'NowoTaskBoardBundle');
    }

    /**
     * Since 3.26.0: the steps shown in the stepper (every step but Run).
     *
     * @return list<ImportPlanStep>
     */
    private static function markers(): array
    {
        return array_values(array_filter(ImportPlanStep::cases(), static fn (ImportPlanStep $step): bool => $step !== ImportPlanStep::Run));
    }

    private function stepLabel(ImportPlanStep $step): string
    {
        return $this->translator->trans('task_board.import_plan.step.' . $step->value, [], 'NowoTaskBoardBundle');
    }

    /**
     * Since 3.26.0 (C6): what each connection card says under its name — the provider and, when the host knows it, when
     * it was made.
     *
     * @return array<string, array{description: string}>
     */
    private function connectionMeta(TaskSyncImportPlan $plan, UserInterface $user): array
    {
        $provider = $this->providerName($plan);
        $meta     = [];
        foreach ($this->plans->connections($plan, $user) as $choice) {
            $meta[$choice->ref] = ['description' => $choice->connectedAt instanceof DateTimeImmutable
                ? $this->translator->trans('task_board.import_plan.connect.meta_date', ['%provider%' => $provider, '%date%' => $choice->connectedAt->format('Y-m-d')], 'NowoTaskBoardBundle')
                : $provider];
        }

        return $meta;
    }

    /**
     * Since 3.26.0 (§4): one level of the Tree step as an HTML fragment — the answer to the disclosure POST with the
     * fragment marker, after the same checks as the page. An unknown level is 404; a provider error a 422 message.
     *
     * @param list<string> $opened
     * @param list<string> $ticked
     * @param list<string> $path
     */
    private function treeLevel(TaskSyncImportPlan $plan, UserInterface $user, string $open, array $opened, array $ticked, array $path = []): Response
    {
        try {
            $tree     = $this->treeTo($plan, $opened, $open, $path);
            $form     = $this->stepForm($plan, ImportPlanStep::Tree, $user, $opened, $ticked, $tree);
            $response = new Response($this->renderView('@NowoTaskBoardBundle/manage/_import_plan_tree.html.twig', ['tree' => $tree, 'parent' => $open, 'depth' => $this->depthOf($tree, $open) + 1, 'form' => $form->createView()]));
        } catch (ImportPlanException $exception) {
            $this->logRefused('import_plan_' . $exception->reason);
            $response = new Response($this->renderView('@NowoTaskBoardBundle/manage/_import_plan_tree_error.html.twig', ['error' => $exception->reason]), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        // Audit ZPY L1: the script swaps in only an answer with this marker (a login page after an expired session is
        // not a level).
        $response->headers->set(self::FRAGMENT_HEADER, self::FRAGMENT_LEVEL);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /**
     * Since 3.26.0: the depth of a tree node (1 = a child of the workspace), from the opened levels.
     *
     * @param array<string, list<RemoteContainer>> $tree
     */
    private function depthOf(array $tree, string $id): int
    {
        $depth = ['' => 0];
        foreach ($tree as $parent => $level) {
            foreach ($level as $node) {
                $depth[$node->id] = ($depth[$parent] ?? 0) + 1;
            }
        }

        return $depth[$id] ?? 0;
    }

    /**
     * The user and the tenant, when the user may import plans there; 404 otherwise (and when the host offers no tenant
     * connections).
     *
     * @return array{0: UserInterface, 1: TaskBoardTenant|null}
     */
    private function requireImporter(): array
    {
        $user = $this->getUser();
        if (!is_object($user) || !$this->accessChecker->canAccess($user)) {
            throw $this->createAccessDeniedException();
        }
        $tenant = $this->tenantContext?->require($user);
        if (!$this->plans->isAvailable()
            || ($tenant instanceof TaskBoardTenant && $this->accessChecker instanceof TenantAwareTaskBoardAccessCheckerInterface && !$this->accessChecker->canListBoards($user, $tenant->key))
            || !$this->resourceAccessChecker->canImportPlan($user, $tenant?->key)) {
            throw new NotFoundHttpException('Not found.');
        }

        return [$user, $tenant];
    }

    /** A plan of the request's tenant (the key compared exactly); 404 otherwise. */
    private function findPlan(string $planId, ?TaskBoardTenant $tenant): TaskSyncImportPlan
    {
        // Read again: workers and the store's conditional updates change the row behind the manager's back.
        $plan = $this->store->reload($planId);
        if (!$plan instanceof TaskSyncImportPlan || $plan->getTenantKey() !== $tenant?->key) {
            throw new NotFoundHttpException('Plan not found.');
        }

        return $plan;
    }

    /** A host link the page shows: an `https://` URL or a same-origin path, else none. */
    private function hostUrl(?string $url): ?string
    {
        return $url !== null && preg_match('~^(?:https://[^\s/?#@\\\\]+|/(?![/\\\\]))[^\s\x00-\x1f\x7f\\\\]*$~Di', $url) === 1 ? $url : null;
    }

    /**
     * @return FormInterface<mixed>
     */
    private function csrfForm(string $tokenId): FormInterface
    {
        return $this->container->get('form.factory')->createNamed('', CsrfActionType::class, null, ['csrf_token_id' => $tokenId]);
    }

    /**
     * @param array<string, mixed>|null $values the posted values (default: the request's flat fields)
     */
    private function denyUnlessValidCsrf(Request $request, string $tokenId, ?array $values = null): void
    {
        $form = $this->csrfForm($tokenId);
        $form->submit($values === null ? $request->request->all() : ['_token' => $values['_token'] ?? null]);
        if (!$form->isValid()) {
            $this->logRefused('csrf_invalid');

            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * @param array<string, mixed> $ids
     */
    private function logWrite(string $action, array $ids): void
    {
        $this->logger->info('TaskBoard write: {action}', ['bundle' => 'nowo_task_board', 'action' => $action] + $ids);
    }

    private function logRefused(string $reason): void
    {
        $this->logger->warning('TaskBoard write refused: {reason}', ['bundle' => 'nowo_task_board', 'reason' => $reason]);
    }
}
