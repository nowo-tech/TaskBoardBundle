<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read;

use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Port\Internal\TenantCredentialResolverInterface;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderBadRequestException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Nowo\TaskBoardBundle\Sync\Http\ProviderHttpClient;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\ClickUpAuthorization;
use Nowo\TaskBoardBundle\Sync\Provider\ClickUp\ClickUpTaskProvider;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\ValueObject\TenantRef;
use Psr\Cache\CacheItemPoolInterface;
use Throwable;

use function array_is_list;
use function count;
use function ctype_digit;
use function explode;
use function hash_hmac;
use function implode;
use function is_array;
use function is_bool;
use function is_int;
use function is_scalar;
use function is_string;
use function max;
use function min;
use function preg_match;
use function rawurlencode;
use function str_contains;
use function strlen;

/**
 * Since 3.31.0 (ClickUp complete import): the bundle's {@see ClickUpReadInterface}. Stateless: the only memory is the
 * "feature off" flag of a v3 kind, kept a day in the PSR-6 pool under an HMAC of the connection reference.
 */
final readonly class ClickUpReader implements ClickUpReadInterface
{
    /** A v3 kind that answered "feature off" is not asked again for this long (Q-CK-10). */
    public const UNAVAILABLE_TTL = 86_400;

    /** ClickUp's v2 page size (a shorter list is the last page). */
    private const V2_PAGE_SIZE = 100;

    private const SEGMENT = '/^[A-Za-z0-9_.:-]{1,128}$/D';

    private const QUERY_KEY = '/^[A-Za-z0-9_]{1,64}(\[\])?$/D';

    private const MAX_SEGMENTS = 16;

    private const MAX_PATH = 512;

    private const MAX_QUERY_KEYS = 50;

    private const MAX_QUERY_VALUE = 1024;

    private const MAX_LIST_VALUES = 100;

    public function __construct(
        private ProviderHttpClient $http,
        private ProviderCredentialResolverInterface $credentials,
        private ?CacheItemPoolInterface $cache = null,
        private string $secret = '',
    ) {
    }

    public function get(TenantRef $tenant, string $connectionRef, string $version, string $path, array $query = []): ClickUpReadResult
    {
        $api = ClickUpApiVersion::tryFrom($version);
        if (!$api instanceof ClickUpApiVersion) {
            return new ClickUpReadResult(ClickUpReadStatus::Refused, reason: ClickUpReadResult::REFUSED_VERSION);
        }
        if (!$this->validPath($path)) {
            return new ClickUpReadResult(ClickUpReadStatus::Refused, reason: ClickUpReadResult::REFUSED_PATH);
        }
        $normalized = $this->query($query);
        if ($normalized === null) {
            return new ClickUpReadResult(ClickUpReadStatus::Refused, reason: ClickUpReadResult::REFUSED_QUERY);
        }
        $credential = $this->credentials instanceof TenantCredentialResolverInterface && $this->credentials->supportsTenants()
            ? $this->credentials->tenantCredentialFor($tenant, $connectionRef)
            : null;
        if (!$credential instanceof ProviderCredential || $credential->connectionRef !== $connectionRef) {
            return new ClickUpReadResult(ClickUpReadStatus::Refused, reason: ClickUpReadResult::REFUSED_CONNECTION);
        }
        $kind = $this->kind($path);
        if ($api === ClickUpApiVersion::V3 && $this->isUnavailable($connectionRef, $kind)) {
            return new ClickUpReadResult(ClickUpReadStatus::Unavailable, kind: $kind);
        }
        try {
            // The same budget key as the board syncs of this connection (ClickUpTaskProvider::get()).
            [$url, $scalars] = $this->url($api->baseUri() . $path, $normalized);
            $data            = $this->http->getJson($url, $scalars, ['Authorization' => ClickUpAuthorization::header($credential)], ClickUpTaskProvider::ID . ':' . $connectionRef);
        } catch (RateLimitedException $exception) {
            return new ClickUpReadResult(ClickUpReadStatus::RateLimited, retryAfterSeconds: $exception->retryAfterSeconds);
        } catch (ProviderBadRequestException $exception) {
            if ($api === ClickUpApiVersion::V3) {
                $this->markUnavailable($connectionRef, $kind);

                return new ClickUpReadResult(ClickUpReadStatus::Unavailable, kind: $kind);
            }

            return new ClickUpReadResult(ClickUpReadStatus::Failed, reason: $exception->errorCode->value);
        } catch (ProviderException $exception) {
            return new ClickUpReadResult(ClickUpReadStatus::Failed, reason: $exception->errorCode->value);
        }

        return new ClickUpReadResult(ClickUpReadStatus::Ok, $data);
    }

    public function pages(TenantRef $tenant, string $connectionRef, string $version, string $path, array $query = [], ?string $cursor = null, int $maxPages = 10): iterable
    {
        $v3    = $version === ClickUpApiVersion::V3->value;
        $limit = min(max(1, $maxPages), self::MAX_PAGES);
        for ($page = 0; $page < $limit; ++$page) {
            $ask = $query;
            if ($cursor !== null) {
                $ask[$v3 ? 'cursor' : 'page'] = $cursor;
            }
            $result = $this->get($tenant, $connectionRef, $version, $path, $ask);
            if (!$result->isOk()) {
                yield $result;

                return;
            }
            $next   = $v3 ? $this->v3Cursor($result->data, $cursor) : $this->v2Cursor($result->data, $cursor);
            $result = new ClickUpReadResult(ClickUpReadStatus::Ok, $result->data, $next);

            yield $result;

            if ($next === null) {
                return;
            }
            $cursor = $next;
        }
    }

    /**
     * @param array<mixed> $data
     */
    private function v3Cursor(array $data, ?string $current): ?string
    {
        $next = $data['next_cursor'] ?? $data['cursor'] ?? null;
        $next = is_int($next) ? (string) $next : $next;

        // A cursor that does not move would loop: it ends the listing.
        return is_string($next) && $next !== '' && $next !== $current && strlen($next) <= self::MAX_QUERY_VALUE ? $next : null;
    }

    /**
     * @param array<mixed> $data
     */
    private function v2Cursor(array $data, ?string $current): ?string
    {
        $page = $current !== null && ctype_digit($current) ? (int) $current : 0;
        if (is_bool($data['last_page'] ?? null)) {
            return $data['last_page'] ? null : (string) ($page + 1);
        }
        foreach ($data as $value) {
            if (is_array($value) && array_is_list($value)) {
                return count($value) >= self::V2_PAGE_SIZE ? (string) ($page + 1) : null;
            }
        }

        return null;
    }

    private function validPath(string $path): bool
    {
        if ($path === '' || strlen($path) > self::MAX_PATH || str_contains($path, '//')) {
            return false;
        }
        $segments = explode('/', $path);
        if (count($segments) > self::MAX_SEGMENTS) {
            return false;
        }
        foreach ($segments as $segment) {
            // `.` and `..` match the pattern: refused on their own (no traversal out of the version's base URI).
            if ($segment === '.' || $segment === '..' || preg_match(self::SEGMENT, $segment) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<mixed> $query
     *
     * @return array<string, list<string>|string>|null null when a key or value is not allowed
     */
    private function query(array $query): ?array
    {
        if (count($query) > self::MAX_QUERY_KEYS) {
            return null;
        }
        $normalized = [];
        foreach ($query as $key => $value) {
            if (!is_string($key) || preg_match(self::QUERY_KEY, $key) !== 1) {
                return null;
            }
            if (is_array($value)) {
                if (!array_is_list($value) || count($value) > self::MAX_LIST_VALUES) {
                    return null;
                }
                $list = [];
                foreach ($value as $item) {
                    $item = $this->scalar($item);
                    if ($item === null) {
                        return null;
                    }
                    $list[] = $item;
                }
                $normalized[$key] = $list;
                continue;
            }
            $scalar = $this->scalar($value);
            if ($scalar === null) {
                return null;
            }
            $normalized[$key] = $scalar;
        }

        return $normalized;
    }

    /**
     * List values repeat their key in the URL (`task_ids=1&task_ids=2`, `statuses[]=a&statuses[]=b`, as ClickUp reads
     * them); scalars go as the client's query.
     *
     * @param array<string, list<string>|string> $query
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function url(string $url, array $query): array
    {
        $scalars = [];
        $pairs   = [];
        foreach ($query as $key => $value) {
            if (is_string($value)) {
                $scalars[$key] = $value;
                continue;
            }
            foreach ($value as $item) {
                $pairs[] = rawurlencode($key) . '=' . rawurlencode($item);
            }
        }

        return [$pairs === [] ? $url : $url . '?' . implode('&', $pairs), $scalars];
    }

    private function scalar(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (!is_scalar($value)) {
            return null;
        }
        $value = (string) $value;

        return strlen($value) <= self::MAX_QUERY_VALUE && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1 ? $value : null;
    }

    /** The feature of a path: the segment after `workspaces/{id}/` (v3), else the first segment, lower-cased letters only. */
    private function kind(string $path): string
    {
        $segments = explode('/', $path);
        $kind     = $segments[0] === 'workspaces' && isset($segments[2]) ? $segments[2] : $segments[0];

        return preg_match('/^[a-z_]{1,32}$/D', $kind) === 1 ? $kind : 'other';
    }

    private function isUnavailable(string $connectionRef, string $kind): bool
    {
        try {
            return $this->cache?->getItem($this->cacheKey($connectionRef, $kind))->isHit() === true;
        } catch (Throwable) {
            return false;
        }
    }

    private function markUnavailable(string $connectionRef, string $kind): void
    {
        if (!$this->cache instanceof CacheItemPoolInterface) {
            return;
        }
        try {
            $item = $this->cache->getItem($this->cacheKey($connectionRef, $kind));
            $item->set(true);
            $item->expiresAfter(self::UNAVAILABLE_TTL);
            $this->cache->save($item);
        } catch (Throwable) {
            // Asked again on the next call: ClickUp answers the same.
        }
    }

    private function cacheKey(string $connectionRef, string $kind): string
    {
        return 'nowo_task_board_cu_off_' . hash_hmac('sha256', $connectionRef, $this->secret) . '_' . $kind;
    }
}
