<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read;

use Nowo\TaskBoardBundle\Sync\Hook\TenantCredentialSourceInterface;
use Nowo\TaskBoardBundle\ValueObject\TenantRef;

/**
 * Since 3.31.0 (ClickUp complete import, "hooks beyond tasks"): read-only access to the ClickUp API for the host's own
 * import jobs (Docs, Chat, Goals…), on the connection the host already stores, through the bundle's HTTP client and the
 * token's shared rate budget (`sync.rate_limit`), so a job never competes with the board syncs for the token's limit.
 *
 * - **GET only.** There is no other method; nothing writes to ClickUp.
 * - **The tenant's connection.** The credential is asked from the host's {@see TenantCredentialSourceInterface} for
 *   `$tenant` and `$connectionRef`: a connection the host does not give for that tenant is refused before any request.
 * - **Never the token.** The token goes only to `https://api.clickup.com/api/<version>/` in the `Authorization` header;
 *   no result, exception or log line carries it, a header or the base URL.
 * - **Paths.** Relative to the version's base URI (`team/123/goal`, `workspaces/123/docs`): no scheme, host, leading
 *   slash, `..`, `%`, backslash, query or fragment; segments of `[A-Za-z0-9_.:-]` (at most 16, 512 characters).
 * - **Queries.** Keys of `[A-Za-z0-9_]` with an optional `[]`, values scalars or lists of scalars (at most 50 keys).
 * - **v3 feature off.** A v3 400 answer is {@see ClickUpReadStatus::Unavailable} with its kind (the path's feature: the
 *   segment after `workspaces/{id}/`, else the first segment); the same connection, kind and version is not asked again
 *   for a day (cached in the rate-limit pool, keyed by an HMAC of the connection reference, never the token).
 * - **429.** Waits `Retry-After`, else `X-RateLimit-Reset`, else 60 s when that is short (`sync.http.max_inline_wait`),
 *   else {@see ClickUpReadStatus::RateLimited} with the seconds to wait.
 *
 * Stateless (worker mode). Registered with `sync.enabled` and `sync.providers.clickup.enabled`; autowire this interface.
 */
interface ClickUpReadInterface
{
    /** The most pages one {@see self::pages()} call reads. */
    public const MAX_PAGES = 100;

    /**
     * One GET.
     *
     * @param string $version `v2` or `v3` ({@see ClickUpApiVersion})
     * @param array<string, list<scalar>|scalar> $query
     */
    public function get(TenantRef $tenant, string $connectionRef, string $version, string $path, array $query = []): ClickUpReadResult;

    /**
     * Pages of a listing, from `$cursor` (null: the first page), one result per page; stops after the last page, the
     * first result that is not {@see ClickUpReadStatus::Ok} (yielded), or `$maxPages` (at most {@see self::MAX_PAGES}).
     * A job that stops keeps the last {@see ClickUpReadResult::$nextCursor} to resume later.
     *
     * - v3: query `cursor`; the next one is the answer's `next_cursor` (or `cursor`), none or empty = last page;
     * - v2: query `page` (the cursor is the page number, from 0); the last page is `last_page: true`, or an answer
     *   without `last_page` whose first list holds fewer than 100 items.
     *
     * @param array<string, list<scalar>|scalar> $query
     *
     * @return iterable<int, ClickUpReadResult>
     */
    public function pages(TenantRef $tenant, string $connectionRef, string $version, string $path, array $query = [], ?string $cursor = null, int $maxPages = 10): iterable;
}
