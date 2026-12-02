<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use function ctype_digit;
use function preg_match;
use function strtolower;
use function trim;

/**
 * Since 3.14.0 (Beacon 2026-12-01, TB-WIDTH): the width of the columns of a board. A preset (`narrow` 14rem, `normal` 19rem,
 * `wide` 24rem) or a pixel value from {@see self::MIN_PX} to {@see self::MAX_PX}; null is the stylesheet's
 * `--nowo-task-column-width` default. Stateless.
 */
final class BoardColumnWidth
{
    public const NARROW = 'narrow';
    public const NORMAL = 'normal';
    public const WIDE   = 'wide';

    /** Preset => the CSS length printed as `--nowo-task-column-width`. */
    public const PRESETS = [
        self::NARROW => '14rem',
        self::NORMAL => '19rem',
        self::WIDE   => '24rem',
    ];

    public const MIN_PX = 224;
    public const MAX_PX = 480;

    /**
     * The canonical stored value: a preset name, or the pixels as digits (`"300"`; `"300px"` is accepted); null for an empty
     * value. Anything else is invalid and answers false from {@see self::isValid()}.
     */
    public static function normalize(?string $value): ?string
    {
        $value = $value === null ? '' : strtolower(trim($value));
        if ($value === '') {
            return null;
        }
        if (isset(self::PRESETS[$value])) {
            return $value;
        }
        if (preg_match('/^(\d{3})(?:px)?$/D', $value, $match) === 1 && self::inRange((int) $match[1])) {
            return $match[1];
        }

        return '';
    }

    /** Whether the value is empty (null), a preset or a pixel width in range. */
    public static function isValid(?string $value): bool
    {
        return self::normalize($value) !== '';
    }

    /** The CSS length of a stored value (`19rem`, `300px`), or null for the default (or an invalid value). */
    public static function css(?string $value): ?string
    {
        $normal = self::normalize($value);
        if ($normal === null || $normal === '') {
            return null;
        }

        return self::PRESETS[$normal] ?? $normal . 'px';
    }

    /** The pixels of a stored pixel value, or null for a preset, the default or an invalid value. */
    public static function pixels(?string $value): ?int
    {
        $normal = self::normalize($value);

        return $normal !== null && $normal !== '' && ctype_digit($normal) ? (int) $normal : null;
    }

    /** Whether a number of pixels is in the allowed range. */
    public static function inRange(int $pixels): bool
    {
        return $pixels >= self::MIN_PX && $pixels <= self::MAX_PX;
    }
}
