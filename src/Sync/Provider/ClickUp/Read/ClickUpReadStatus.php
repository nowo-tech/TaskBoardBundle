<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read;

/**
 * Since 3.31.0 (ClickUp complete import): how one {@see ClickUpReadInterface} call ended.
 */
enum ClickUpReadStatus: string
{
    /** The answer is in {@see ClickUpReadResult::$data}. */
    case Ok = 'ok';
    /** ClickUp API v3 answered 400 (the feature is off for the workspace, Q-CK-10): asked again at most once a day. */
    case Unavailable = 'unavailable';
    /** The token's budget or ClickUp asked to wait: {@see ClickUpReadResult::$retryAfterSeconds}. */
    case RateLimited = 'rate_limited';
    /** Refused before any request: the path or query is not allowed, or the tenant has no such connection. */
    case Refused = 'refused';
    /** ClickUp answered with an error (code in {@see ClickUpReadResult::$errorCode}: `not_found`, `forbidden`…). */
    case Failed = 'failed';
}
