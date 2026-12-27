<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics;

use function array_slice;
use function count;
use function intdiv;
use function json_encode;
use function strlen;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Since 3.28.0 (ClickUp P0): the samples of one diagnostic run, built for that run and dropped after it (never a shared
 * service: worker mode). At most `samplesPerKind` answers of each kind are kept, each at most {@see self::MAX_BYTES}
 * as JSON; a larger one keeps the first key paths that fit and is marked truncated (a `redacted` copy that does not
 * fit is dropped first). It also records how each step of the run ended.
 */
final class SyncCapture implements ResponseCaptureInterface
{
    /** The most bytes one sample's payload takes (as JSON). */
    public const MAX_BYTES = 65_536;

    /** @var array<string, list<array{endpoint: string, payload: array<string, mixed>, truncated: bool}>> */
    private array $samples = [];

    /** @var array<string, string> step => `ok`, `none` or an error code */
    private array $steps = [];

    public function __construct(
        public readonly string $mode = CaptureShape::MODE_SHAPE,
        public readonly int $samplesPerKind = 5,
    ) {
    }

    public function observe(string $path, array $query, array $data): void
    {
        $kind = CaptureShape::kindOf($path);
        if (count($this->samples[$kind] ?? []) >= $this->samplesPerKind) {
            return;
        }
        $payload   = ['paths' => CaptureShape::shape($data)];
        $truncated = false;
        if ($this->mode === CaptureShape::MODE_REDACTED) {
            $payload['sample'] = CaptureShape::redact($data);
            if (self::size($payload) > self::MAX_BYTES) {
                unset($payload['sample']);
                $truncated = true;
            }
        }
        if (self::size($payload) > self::MAX_BYTES) {
            $payload   = ['paths' => self::fit($payload['paths'])];
            $truncated = true;
        }
        // @igor-ignore - Built per diagnostic run, not a shared service.
        $this->samples[$kind][] = ['endpoint' => CaptureShape::endpoint($path, $query), 'payload' => $payload, 'truncated' => $truncated];
    }

    /** How a step of the run ended (`ok`, `none` when the provider has nothing to read for it, or an error code). */
    public function step(string $step, string $outcome): void
    {
        // @igor-ignore - Built per diagnostic run, not a shared service.
        $this->steps[$step] = $outcome;
    }

    /**
     * @return array<string, list<array{endpoint: string, payload: array<string, mixed>, truncated: bool}>>
     */
    public function samples(): array
    {
        return $this->samples;
    }

    /**
     * @return array<string, string>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function size(array $payload): int
    {
        return strlen((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * The first key paths (sorted) that fit in MAX_BYTES with room for the envelope.
     *
     * @param array<string, list<string>> $paths
     *
     * @return array<string, list<string>>
     */
    private static function fit(array $paths): array
    {
        $low  = 0;
        $high = count($paths);
        while ($low < $high) {
            $mid = intdiv($low + $high + 1, 2);
            if (self::size(['paths' => array_slice($paths, 0, $mid, true)]) <= self::MAX_BYTES - 64) {
                $low = $mid;
            } else {
                $high = $mid - 1;
            }
        }

        return array_slice($paths, 0, $low, true);
    }
}
