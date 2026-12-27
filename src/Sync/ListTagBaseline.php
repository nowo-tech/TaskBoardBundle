<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync;

use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function hash;
use function in_array;
use function json_encode;
use function sort;
use function trim;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Since 3.26.0 (F4 upgrade), on its own since 3.28.0 (audit ZQA nit): whether a task's tags baseline was stored before
 * the list tag took part in updates. Stateless.
 *
 * @internal
 */
final class ListTagBaseline
{
    /**
     * A row that carries the list tag, and a baseline that is missing or equals the provider's own tags (without it).
     * Audit ZPY-v N1 / ZPY-v2 N1: a provider tag equal to the list tag is never legacy (it would look old on every run);
     * the list tag is compared by value, wherever it sits among the row's tags.
     *
     * @param array{0: string, 1: string}|null $baseline the stored `[hash, origin]` of the tags
     * @param list<string> $rowTags the tags the run writes (the list tag among them)
     * @param list<string> $providerTags the provider's own tags of the task
     * @param string|null $listTag the run's list tag for this task, null when none
     */
    public static function predates(?array $baseline, array $rowTags, array $providerTags, ?string $listTag): bool
    {
        if ($listTag === null || !in_array($listTag, $rowTags, true)) {
            return false;
        }
        $own = self::normalized($providerTags);
        if (in_array(trim($listTag), $own, true)) {
            return false;
        }

        return $baseline === null || ($own !== [] && $baseline[0] === self::hash($own));
    }

    /**
     * The tags as the baseline hashes them: trimmed, without empty ones or duplicates, sorted.
     *
     * @param list<string> $tags
     *
     * @return list<string>
     */
    public static function normalized(array $tags): array
    {
        $normalized = array_values(array_unique(array_filter(array_map(trim(...), $tags), static fn (string $tag): bool => $tag !== '')));
        sort($normalized);

        return $normalized;
    }

    /**
     * The baseline hash of normalised tags (as {@see SyncTaskWriter} stores it).
     *
     * @param list<string> $tags
     */
    public static function hash(array $tags): string
    {
        return hash('sha256', (string) json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }
}
