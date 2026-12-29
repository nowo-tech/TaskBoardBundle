<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Controller;

use Nowo\TaskBoardBundle\Api\Operation\TaskApiReadOperations;
use Nowo\TaskBoardBundle\Api\Security\TaskApiRequestListener;
use Nowo\TaskBoardBundle\Api\Serializer\TaskApiIdentitySerializer;
use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\Value\TaskApiMember;
use Nowo\TaskBoardBundle\Routing\TaskBoardRouteLoader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

use function array_map;
use function is_string;

/**
 * Since 2.2.0 (spec 213): `GET /v2/user` and `GET /v2/team`. Thin: every check is in the operation.
 */
#[Route(requirements: TaskBoardRouteLoader::API_REQUIREMENTS, defaults: TaskBoardRouteLoader::API_DEFAULTS)]
final readonly class TaskApiIdentityController
{
    public function __construct(
        private TaskApiReadOperations $operations,
        private TaskApiIdentitySerializer $serializer,
    ) {
    }

    #[Route('/v2/user', name: 'nowo_task_board_api_user', methods: ['GET'])]
    public function user(Request $request): JsonResponse
    {
        return new JsonResponse(['user' => $this->serializer->user($this->operations->me($this->principal($request)))]);
    }

    #[Route('/v2/team', name: 'nowo_task_board_api_team', methods: ['GET'])]
    public function teams(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $teams     = $this->operations->teamsWithMembers($principal);
        $viewerId  = $this->operations->viewerId($principal);

        return new JsonResponse(['teams' => array_map(fn (array $team): array => $this->serializer->team($team['team'], $team['members'], $viewerId), $teams)]);
    }

    /**
     * Since 2.16.0 (spec 234, FR-025): `GET /v2/team/{id}/member` (every member) and `?name=` (a prefix of the name or of
     * one of its words, case and accents aside: id, name and service-account flag only).
     */
    #[Route('/v2/team/{teamId}/member', name: 'nowo_task_board_api_team_members', methods: ['GET'])]
    public function members(Request $request, string $teamId): JsonResponse
    {
        $principal = $this->principal($request);
        $name      = $request->query->all()['name'] ?? null;
        if ($name === null) {
            $viewerId = $this->operations->viewerId($principal);

            return new JsonResponse(['members' => array_map(fn (TaskApiMember $member): array => $this->serializer->member($member, $viewerId), $this->operations->teamMembers($principal, $teamId))]);
        }
        if (!is_string($name)) {
            throw new TaskApiRefusal(400, 'INPUT_002', 'Invalid name');
        }

        return new JsonResponse(['members' => array_map($this->serializer->memberMatch(...), $this->operations->findMembers($principal, $teamId, $name))]);
    }

    private function principal(Request $request): TaskApiPrincipal
    {
        return TaskApiRequestListener::principalOf($request);
    }
}
