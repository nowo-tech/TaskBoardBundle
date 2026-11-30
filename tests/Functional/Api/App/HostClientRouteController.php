<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api\App;

use Nowo\TaskBoardBundle\ClientApi\TaskClientCall;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Since 3.9.0: a host's own route under the client API's prefix (ClientApiHostRoutesTest): it answers which route ran
 * and whether the client API's listener checked the call (the {@see TaskClientCall} it leaves on the request).
 */
final class HostClientRouteController
{
    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse(['ok' => true, 'route' => $request->attributes->get('_route'), 'checked' => $request->attributes->get(TaskClientCall::ATTRIBUTE) instanceof TaskClientCall]);
    }
}
