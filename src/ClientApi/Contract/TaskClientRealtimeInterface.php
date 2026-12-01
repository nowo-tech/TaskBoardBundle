<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\Contract;

use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientRealtimeSubscription;

/**
 * Since 3.10.0 (client API v1, Beacon spec 267 FR-009, contract C-3, optional: `client_api.realtime`): the realtime
 * subscription of `GET <prefix>/v1/realtime`. The host issues a **subscribe-only** Mercure JWT for exactly `$topic`
 * (`/nowo-task-board/users/<the person's public id>`, built by the bundle from `TaskApiUsersInterface::apiId()`): its
 * `mercure.subscribe` claim is `[$topic]`, it has no `mercure.publish` claim (or an empty one), and it expires within
 * 900 seconds. The bundle reads the token's claims before answering and refuses anything wider (`500 server_error`,
 * logged): never a wildcard, another topic or a publish right. Null: no realtime for this person (`404 not_found`).
 *
 * Called on every request of the route (renewal = calling again); keep nothing of it on the service (worker mode).
 */
interface TaskClientRealtimeInterface
{
    public function subscription(TaskClientPrincipal $principal, string $topic): ?TaskClientRealtimeSubscription;
}
