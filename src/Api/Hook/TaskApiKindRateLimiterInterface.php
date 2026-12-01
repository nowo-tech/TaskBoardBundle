<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api\Hook;

use Nowo\TaskBoardBundle\Api\TaskApiPrincipal;
use Nowo\TaskBoardBundle\Api\Value\TaskApiRateLimitState;

/**
 * Since 3.10.0 (Beacon spec 267 FR-007, contract C-7, optional): per-kind budgets on top of
 * {@see TaskApiRateLimiterInterface::consume()}. When the service set as `api.hooks.rate_limiter` also implements this
 * interface, the client API and the Task API spend, besides the person's budget, one request of each budget kind the
 * route lists: every write `write`, a create `create` too, a comment or a question `comment`, a text search `search`, a
 * signed file URL `file`, and the host's own routes under the client API prefix what they list (a notifications preview
 * `preview`, a keep-alive `heartbeat`, which spends only its own budget, never the person's).
 *
 * Over budget the client API answers `429 {ok: false, error: "rate_limited", request_id}` with `Retry-After` and the
 * refusing budget's `X-RateLimit-*`; the Task API `429 RATE_001`. Key the budgets by the person (`$principal->user`)
 * and the kind, so the person's Desktop token and personal API tokens share them. Without this interface the kinds are
 * not spent (3.9 behaviour). Worker mode: keep the counters in the host's limiter storage, never on the service.
 */
interface TaskApiKindRateLimiterInterface
{
    public const KIND_WRITE = 'write';

    public const KIND_CREATE = 'create';

    public const KIND_COMMENT = 'comment';

    public const KIND_SEARCH = 'search';

    public const KIND_PREVIEW = 'preview';

    public const KIND_FILE = 'file';

    public const KIND_HEARTBEAT = 'heartbeat';

    /** Every kind; a route listing another one spends nothing for it. */
    public const KINDS = [self::KIND_WRITE, self::KIND_CREATE, self::KIND_COMMENT, self::KIND_SEARCH, self::KIND_PREVIEW, self::KIND_FILE, self::KIND_HEARTBEAT];

    /** Counts one request of the person's `$kind` budget. */
    public function consumeKind(TaskApiPrincipal $principal, string $kind): TaskApiRateLimitState;
}
