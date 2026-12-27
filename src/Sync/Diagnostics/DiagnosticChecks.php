<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics;

use function array_filter;
use function array_keys;
use function array_merge;
use function array_unique;
use function array_values;
use function is_array;
use function is_string;
use function sort;

/**
 * Since 3.28.0 (ClickUp P0): the checks V1–V13 of the ClickUp import contract — what the published reference leaves
 * unconfirmed — read from a diagnostic run's samples. Each check names the kinds of answer it needs and the key paths
 * it looks for (a path ending in `*` covers every path under it). A check is `not_sampled` when no answer of its kinds
 * was read, `seen` when at least one of its paths was in them and `absent` otherwise. Stateless.
 */
final class DiagnosticChecks
{
    public const SEEN = 'seen';

    public const ABSENT = 'absent';

    public const NOT_SAMPLED = 'not_sampled';

    /** @var array<string, array{kinds: list<string>, paths: list<string>}> */
    public const CHECKS = [
        'V1'  => ['kinds' => ['replies', 'comments'], 'paths' => ['comments', 'comments[].reply_count']],
        'V2'  => ['kinds' => ['comments'], 'paths' => ['comments[].reply_count']],
        'V3'  => ['kinds' => ['comments', 'replies'], 'paths' => ['comments[].assignee*', 'comments[].resolved', 'comments[].assigned_by*']],
        'V4'  => ['kinds' => ['comments', 'replies'], 'paths' => ['comments[].date_updated', 'comments[].date']],
        'V5'  => ['kinds' => ['comments', 'replies'], 'paths' => ['comments[].comment[].type', 'comments[].comment[].attachment*']],
        'V6'  => ['kinds' => ['comments', 'replies'], 'paths' => ['comments[].reactions*']],
        'V7'  => ['kinds' => ['tasks', 'task_detail'], 'paths' => ['tasks[].time_estimates_by_user*', 'time_estimates_by_user*']],
        'V8'  => ['kinds' => ['teams', 'members'], 'paths' => ['teams[].members[].role*', 'teams[].members[].user.role*', 'members[].role*']],
        'V9'  => ['kinds' => ['task_detail'], 'paths' => ['attachments[].date', 'attachments[].date_updated', 'attachments[].orderindex', 'date_updated']],
        'V10' => ['kinds' => ['task_detail', 'tasks'], 'paths' => ['attachments[].url', 'attachments[].thumbnail_small', 'tasks[].attachments[].url']],
        'V11' => ['kinds' => ['tasks', 'task_detail', 'fields'], 'paths' => ['tasks[].custom_fields[].type', 'custom_fields[].type', 'fields[].type', 'tasks[].custom_fields[].value*']],
        'V12' => ['kinds' => ['time_entries'], 'paths' => ['data[].source', 'data[].approval*', 'data[].at']],
        'V13' => ['kinds' => ['folders'], 'paths' => ['folders[].parent_folder*', 'folders[].subfolders*', 'folders[].include_subfolders']],
    ];

    /**
     * @param array<string, list<array{endpoint?: mixed, payload?: mixed}>> $samples kind => samples (as stored)
     *
     * @return list<array{id: string, status: string, kinds: list<string>, endpoints: list<string>, paths: array<string, list<string>>}>
     */
    public static function evaluate(array $samples): array
    {
        $results = [];
        foreach (self::CHECKS as $id => $check) {
            $sampled   = false;
            $endpoints = [];
            $merged    = [];
            foreach ($check['kinds'] as $kind) {
                foreach ($samples[$kind] ?? [] as $sample) {
                    $sampled = true;
                    if (is_string($sample['endpoint'] ?? null)) {
                        $endpoints[] = $sample['endpoint'];
                    }
                    $paths = is_array($sample['payload'] ?? null) && is_array($sample['payload']['paths'] ?? null) ? $sample['payload']['paths'] : [];
                    foreach ($check['paths'] as $pattern) {
                        foreach (CaptureShape::matching(self::typed($paths), $pattern) as $path => $types) {
                            $merged[$path] = array_values(array_unique(array_merge($merged[$path] ?? [], $types)));
                            sort($merged[$path]);
                        }
                    }
                }
            }
            $endpoints = array_values(array_unique($endpoints));
            sort($endpoints);
            $results[] = [
                'id'        => $id,
                'status'    => !$sampled ? self::NOT_SAMPLED : ($merged === [] ? self::ABSENT : self::SEEN),
                'kinds'     => $check['kinds'],
                'endpoints' => $endpoints,
                'paths'     => $merged,
            ];
        }

        return $results;
    }

    /**
     * @param array<mixed> $paths
     *
     * @return array<string, list<string>>
     */
    private static function typed(array $paths): array
    {
        $typed = [];
        foreach (array_keys($paths) as $path) {
            $types = $paths[$path];
            if (is_string($path) && is_array($types)) {
                $typed[$path] = array_values(array_filter($types, is_string(...)));
            }
        }

        return $typed;
    }
}
