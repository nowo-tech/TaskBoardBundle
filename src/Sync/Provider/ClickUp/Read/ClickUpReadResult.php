<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read;

/**
 * Since 3.31.0 (ClickUp complete import): the outcome of one {@see ClickUpReadInterface} GET. Never holds the token, a
 * header or the base URL: only the decoded JSON answer, the next cursor of a paged answer and why it failed.
 */
final readonly class ClickUpReadResult
{
    /** Refused: the tenant has no such connection (or the host offers no tenant connections). */
    public const REFUSED_CONNECTION = 'connection';

    /** Refused: the version is neither `v2` nor `v3`. */
    public const REFUSED_VERSION = 'version';

    /** Refused: the path is not a relative API path (absolute URL, host, traversal, query or fragment in it…). */
    public const REFUSED_PATH = 'path';

    /** Refused: a query key or value is not allowed. */
    public const REFUSED_QUERY = 'query';

    /**
     * @param array<mixed> $data the decoded answer (empty unless {@see ClickUpReadStatus::Ok})
     * @param string|null $nextCursor the cursor of the next page ({@see ClickUpReadInterface::pages()}), null on the last page
     * @param string|null $kind the feature of a {@see ClickUpReadStatus::Unavailable} answer (`docs`, `chat`, `goals`…)
     * @param string|null $reason the refusal (`REFUSED_*`) or the provider error code of a failure
     * @param string|null $providerCode ClickUp's `ECODE` of a 400 answer (`[A-Za-z0-9_]{1,64}`), never the body
     */
    public function __construct(
        public ClickUpReadStatus $status,
        public array $data = [],
        public ?string $nextCursor = null,
        public ?string $kind = null,
        public ?int $retryAfterSeconds = null,
        public ?string $reason = null,
        public ?string $providerCode = null,
    ) {
    }

    public function isOk(): bool
    {
        return $this->status === ClickUpReadStatus::Ok;
    }

    /** `ok`, `unavailable:<kind>`, `rate_limited`, `refused:<reason>` or `failed:<provider error code>`. */
    public function code(): string
    {
        return match ($this->status) {
            ClickUpReadStatus::Ok, ClickUpReadStatus::RateLimited => $this->status->value,
            ClickUpReadStatus::Unavailable                        => 'unavailable:' . $this->kind,
            default                                               => $this->status->value . ':' . $this->reason,
        };
    }
}
