<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics;

/**
 * Since 3.28.0 (ClickUp P0): how a diagnostic run ended — `done` (its steps and checks), `busy` (a sync of the board is
 * running) or `failed` (with a reason: `actor_not_allowed`, `not_linked`, `provider_unavailable`,
 * `credential_unavailable`).
 */
final readonly class DiagnosticResult
{
    /**
     * @param array<string, string> $steps step => `ok`, `none`, `rate_limited` or the provider's error code
     * @param list<array{id: string, status: string, kinds: list<string>, endpoints: list<string>, paths: array<string, list<string>>}> $checks
     */
    public function __construct(
        public string $status,
        public ?string $runId = null,
        public array $steps = [],
        public array $checks = [],
        public ?string $reason = null,
    ) {
    }

    public static function failed(string $reason): self
    {
        return new self(SyncDiagnostics::STATUS_FAILED, reason: $reason);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['status' => $this->status, 'run_id' => $this->runId, 'reason' => $this->reason, 'steps' => $this->steps, 'checks' => $this->checks];
    }
}
