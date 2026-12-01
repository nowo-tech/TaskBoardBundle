<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\Model;

use SensitiveParameter;

/**
 * Since 3.10.0 (client API v1, contract C-3): the hub URL (`https://…/.well-known/mercure`), the subscribe-only JWT and
 * its lifetime in seconds (1 to 900) the host issued for one person's topic.
 */
final readonly class TaskClientRealtimeSubscription
{
    public function __construct(
        public string $hubUrl,
        #[SensitiveParameter]
        public string $token,
        public int $expiresIn,
    ) {
    }
}
