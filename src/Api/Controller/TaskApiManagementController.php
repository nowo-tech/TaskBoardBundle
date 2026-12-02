<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Controller;

use LogicException;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiBoardOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiFolderOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiReadOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTrashOperations;
use Nowo\TaskBoardBundle\Api\Security\TaskApiActors;
use Nowo\TaskBoardBundle\Api\Security\TaskApiIdempotencyListener;
use Nowo\TaskBoardBundle\Api\Security\TaskApiRequestListener;
use Nowo\TaskBoardBundle\Api\Serializer\TaskApiReadSerializer;
use Nowo\TaskBoardBundle\Api\TaskApiInput;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Nowo\TaskBoardBundle\Provenance\WriteChannel;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Since 2.2.0 (spec 213): boards and columns (Full management). Each answers the board as `GET /v2/list/{id}` does, with
 * `warnings` for the fields nothing read.
 */
#[AsWriteChannel(WriteChannel::Api)]
#[Route(requirements: TaskBoardRouteLoader::API_REQUIREMENTS, defaults: TaskBoardRouteLoader::API_DEFAULTS)]
final readonly class TaskApiManagementController
{
    public function __construct(
        private TaskApiBoardOperations $boards,
        private TaskApiReadOperations $reads,
        private TaskApiReadSerializer $serializer,
        private int $maxBodyBytes,
        // Since 2.19.0 (Beacon spec 234): folders.
        private ?TaskApiFolderOperations $folders = null,
        // Since 2.22.0 (Beacon spec 241 T020): write-unit replay safety; null in a hand-built controller.
        private ?TaskApiActors $actors = null,
        // Since 3.15.0 (Beacon spec 274): with `trash.enabled`, DELETE answers the trash batch.
        private ?TaskApiTrashOperations $trash = null,
    ) {
    }

    /** Since 2.19.0: `POST /v2/space/{id}/folder`. */
    #[Route('/v2/space/{spaceId}/folder', name: 'nowo_task_board_api_folder_create', methods: ['POST'])]
    public function createFolder(Request $request, string $spaceId): JsonResponse
    {
        $input  = $this->input($request);
        $folder = $this->folderOperations()->createFolder($this->principal($request), $spaceId, $input);

        return $this->folder($request, $folder->getId(), $folder->getTenantKey(), $input);
    }

    /** Since 2.19.0: `PUT /v2/folder/{id}`. */
    #[Route('/v2/folder/{folderId}', name: 'nowo_task_board_api_folder_update', methods: ['PUT'])]
    public function updateFolder(Request $request, string $folderId): JsonResponse
    {
        $input  = $this->input($request);
        $folder = $this->folderOperations()->updateFolder($this->principal($request), $folderId, $input);

        return $this->folder($request, $folder->getId(), $folder->getTenantKey(), $input);
    }

    /** Since 2.19.0: `DELETE /v2/folder/{id}`: 200 `{}`; 409 `FOLDER_001` while lists are in it. */
    #[Route('/v2/folder/{folderId}', name: 'nowo_task_board_api_folder_delete', methods: ['DELETE'])]
    public function deleteFolder(Request $request, string $folderId): JsonResponse
    {
        $input = $this->input($request);
        TaskApiIdempotencyListener::targetTenant($request, $this->folderOperations()->deleteFolder($this->principal($request), $folderId));

        return $this->answer([], $input);
    }

    /** Since 2.19.0: `POST /v2/folder/{id}/list`: a board created in the folder. */
    #[Route('/v2/folder/{folderId}/list', name: 'nowo_task_board_api_folder_list_create', methods: ['POST'])]
    public function createFolderList(Request $request, string $folderId): JsonResponse
    {
        $input = $this->input($request, TaskApiBoardOperations::NOT_SUPPORTED);

        return $this->board($request, $this->folderOperations()->createList($this->principal($request), $folderId, $input), $input);
    }

    private function folder(Request $request, string $folderId, ?string $tenantKey, TaskApiInput $input): JsonResponse
    {
        TaskApiIdempotencyListener::targetTenant($request, $tenantKey);
        $list   = $this->folderOperations()->folder($this->principal($request), $folderId);
        $folder = $list->folders[0];

        return $this->answer($this->serializer->folder($folder, $list->space, $list->boards[$folder->getId()] ?? [], $list->taskCounts), $input);
    }

    private function folderOperations(): TaskApiFolderOperations
    {
        return $this->folders ?? throw new LogicException('TaskApiFolderOperations is not wired.');
    }

    #[Route('/v2/space/{spaceId}/list', name: 'nowo_task_board_api_board_create', methods: ['POST'])]
    public function createBoard(Request $request, string $spaceId): JsonResponse
    {
        $input = $this->input($request, TaskApiBoardOperations::NOT_SUPPORTED);

        return $this->board($request, $this->boards->createBoard($this->principal($request), $spaceId, $input), $input);
    }

    #[Route('/v2/list/{listId}', name: 'nowo_task_board_api_board_update', methods: ['PUT'])]
    public function updateBoard(Request $request, string $listId): JsonResponse
    {
        $input = $this->input($request, TaskApiBoardOperations::NOT_SUPPORTED);

        return $this->board($request, $this->boards->updateBoard($this->principal($request), $listId, $input), $input);
    }

    /**
     * 200 `{}` when the board is gone; 202 while tasks remain, with `Retry-After`: call `DELETE` again.
     */
    #[Route('/v2/list/{listId}', name: 'nowo_task_board_api_board_delete', methods: ['DELETE'])]
    public function deleteBoard(Request $request, string $listId): JsonResponse
    {
        $input = $this->input($request);
        if ($this->trash instanceof TaskApiTrashOperations) {
            // Since 3.15.0: moved to the trash at once (200); the answer names the batch to restore.
            $entry = $this->boards->trashBoard($this->principal($request), $listId);

            return $this->answer(['trashed' => true, 'batch_id' => $entry->getId(), 'purge_on' => $this->trash->purgeOn($entry)], $input);
        }
        if ($this->boards->deleteBoard($this->principal($request), $listId)) {
            return $this->answer([], $input);
        }
        $response = $this->answer(['status' => 'in_progress'], $input);
        // @igor-ignore - Response built per call by answer(); not a shared service.
        $response->setStatusCode(Response::HTTP_ACCEPTED);
        // @igor-ignore - Response built per call by answer(); not a shared service.
        $response->headers->set('Retry-After', '1');

        return $response;
    }

    #[Route('/v2/list/{listId}/status', name: 'nowo_task_board_api_status_create', methods: ['POST'])]
    public function createColumn(Request $request, string $listId): JsonResponse
    {
        // Since 2.19.0 (FR-033): `type` is read.
        $input = $this->input($request, ['orderindex']);

        return $this->board($request, $this->boards->createColumn($this->principal($request), $listId, $input), $input);
    }

    #[Route('/v2/list/{listId}/status/{statusId}', name: 'nowo_task_board_api_status_update', methods: ['PUT'])]
    public function updateColumn(Request $request, string $listId, string $statusId): JsonResponse
    {
        $input = $this->input($request, ['orderindex']);

        return $this->board($request, $this->boards->updateColumn($this->principal($request), $listId, $statusId, $input), $input);
    }

    #[Route('/v2/list/{listId}/status/{statusId}', name: 'nowo_task_board_api_status_delete', methods: ['DELETE'])]
    public function deleteColumn(Request $request, string $listId, string $statusId): JsonResponse
    {
        $input = $this->input($request);

        return $this->board($request, $this->boards->deleteColumn($this->principal($request), $listId, $statusId), $input);
    }

    #[Route('/v2/list/{listId}/status/order', name: 'nowo_task_board_api_status_order', methods: ['PUT'])]
    public function reorderColumns(Request $request, string $listId): JsonResponse
    {
        $input = $this->input($request);

        return $this->board($request, $this->boards->reorderColumns($this->principal($request), $listId, $input), $input);
    }

    private function board(Request $request, TaskBoard $board, TaskApiInput $input): JsonResponse
    {
        TaskApiIdempotencyListener::target($request, $board);
        $list = $this->reads->board($this->principal($request), $board->getId());

        return $this->answer($this->serializer->board($list->boards[0], $list->space, $list->taskCounts[$board->getId()] ?? 0), $input);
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

        return new JsonResponse($data === [] ? (object) [] : $data);
    }

    /**
     * @param list<string> $notSupported
     */
    private function input(Request $request, array $notSupported = []): TaskApiInput
    {
        return TaskApiInput::fromRequest($request, $this->maxBodyBytes, $notSupported);
    }

    private function principal(Request $request): TaskApiPrincipal
    {
        // Since 2.22.0 (Beacon spec 241 T020): the user as the entity manager manages it in this attempt of a write unit.
        return $this->actors?->principal($request) ?? TaskApiRequestListener::principalOf($request);
    }
}
