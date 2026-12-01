<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\Contract;

use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientFileUrl;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;

/**
 * Since 3.10.0 (client API v1, Beacon spec 267 FR-013, contract C-5, optional): `GET <prefix>/v1/tasks/{id}/files/{fileId}`.
 * Implement it on the service set as `client_api.file_resolver` (it extends {@see TaskClientFileResolverInterface}).
 *
 * The bundle calls it only after it checked, on this request, that the person may open the task in the request's context.
 * The host then checks, now, that the file belongs to **that** task and that the person may read it, and answers a signed
 * GET URL (`https://`, valid at most 300 seconds, single purpose; never storage credentials) with the file's name, size
 * and media type; null for anything else (unknown, another task's, removed, out of reach: one `404 not_found`). The
 * bundle refuses a URL that is not `https://` or that lives longer than 300 seconds (`500 server_error`, logged).
 * No write here; keep nothing of the call on the service (worker mode).
 */
interface TaskClientFileUrlResolverInterface extends TaskClientFileResolverInterface
{
    public function fileUrl(TaskClientPrincipal $principal, string $taskId, string $fileId): ?TaskClientFileUrl;
}
