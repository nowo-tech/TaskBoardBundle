<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Controller;

use Nowo\TaskBoardBundle\Api\Operation\TaskApiBoardOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTaskOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTrashOperations;
use Nowo\TaskBoardBundle\Api\Security\TaskApiActors;
use Nowo\TaskBoardBundle\Api\Security\TaskApiIdempotencyListener;
use Nowo\TaskBoardBundle\Api\Security\TaskApiRequestListener;
use Nowo\TaskBoardBundle\Api\TaskApiInput;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

use function array_map;
use function ctype_digit;
use function is_string;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.enabled`): *Empty list*, the space's trash and a restore. A `DELETE` of a list or
 * a task moves it to the trash then ({@see TaskApiManagementController}, {@see TaskApiWriteController}). There is no purge
 * route: deleting for good is for people on the trash page only.
 */
#[AsWriteChannel(WriteChannel::Api)]
#[Route(requirements: TaskBoardRouteLoader::API_REQUIREMENTS, defaults: TaskBoardRouteLoader::API_DEFAULTS)]
final readonly class TaskApiTrashController
{
    public function __construct(
        private TaskApiBoardOperations $boards,
        private TaskApiTrashOperations $trash,
        private int $maxBodyBytes,
        private ?TaskApiActors $actors = null,
        // Since 3.17.0 (TB-TRASH-BATCH): `POST /v2/task/trash`; null in a hand-built controller (the route then answers 404).
        private ?TaskApiTaskOperations $tasks = null,
    ) {
    }

    /** `POST /v2/list/{id}/empty`: every task of the list to the trash; the answer is the batch. */
    #[Route('/v2/list/{listId}/empty', name: 'nowo_task_board_api_board_empty', methods: ['POST'])]
    public function emptyBoard(Request $request, string $listId): JsonResponse
    {
        $input = $this->input($request);
        $entry = $this->boards->emptyBoard($this->principal($request), $listId);
        TaskApiIdempotencyListener::target($request, $entry->getBoard());

        return $this->answer($this->trash->row($entry), $input);
    }

    /**
     * Since 3.17.0 (TB-TRASH-BATCH): `POST /v2/task/trash` with `{"task_ids": [...]}` — up to 50 tasks of one list to the
     * trash in one batch, each with its subtasks, all or nothing ({@see TaskApiTaskOperations::trashMany()}); the answer is
     * the batch.
     */
    #[Route('/v2/task/trash', name: 'nowo_task_board_api_task_trash', methods: ['POST'])]
    public function trashTasks(Request $request): JsonResponse
    {
        $input = $this->input($request);
        $entry = ($this->tasks ?? throw TaskApiRefusal::notFound())->trashMany($this->principal($request), $input->strings('task_ids'));
        TaskApiIdempotencyListener::target($request, $entry->getBoard());

        return $this->answer($this->trash->row($entry), $input);
    }

    /** `GET /v2/trash?space_id=…&page=…`: the space's batches the person may restore, newest first, 50 a page. */
    #[Route('/v2/trash', name: 'nowo_task_board_api_trash', methods: ['GET'])]
    public function trash(Request $request): JsonResponse
    {
        $spaceId = $request->query->get('space_id');
        if (!is_string($spaceId) || $spaceId === '') {
            throw new TaskApiRefusal(400, 'TRASH_000', 'space_id is required');
        }
        $page = $request->query->get('page', '0');
        if (!is_string($page) || !ctype_digit($page)) {
            throw new TaskApiRefusal(400, 'TRASH_000', 'page must be a whole number');
        }

        return new JsonResponse(['trash' => array_map($this->trash->row(...), $this->trash->list($this->principal($request), $spaceId, (int) $page))]);
    }

    /** `POST /v2/trash/{batchId}/restore`: the answer is the restored batch. */
    #[Route('/v2/trash/{batchId}/restore', name: 'nowo_task_board_api_trash_restore', requirements: ['batchId' => '[A-Za-z0-9-]{1,36}'], methods: ['POST'])]
    public function restore(Request $request, string $batchId): JsonResponse
    {
        $input = $this->input($request);
        $entry = $this->trash->restore($this->principal($request), $batchId);
        TaskApiIdempotencyListener::target($request, $entry->getBoard());

        return $this->answer($this->trash->row($entry), $input);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function answer(array $data, TaskApiInput $input): JsonResponse
    {
        $warnings = $input->warnings();
        if ($warnings !== []) {
            $data['warnings'] = $warnings;
        }

        return new JsonResponse($data);
    }

    private function input(Request $request): TaskApiInput
    {
        return TaskApiInput::fromRequest($request, $this->maxBodyBytes);
    }

    private function principal(Request $request): TaskApiPrincipal
    {
        return $this->actors?->principal($request) ?? TaskApiRequestListener::principalOf($request);
    }
}
