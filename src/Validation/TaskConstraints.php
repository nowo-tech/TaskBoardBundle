<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Validation;

use DateTimeInterface;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Support\BoardIcon;
use Nowo\TaskBoardBundle\Support\ColumnIcon;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function is_string;
use function mb_strlen;
use function preg_replace;
use function preg_split;

/**
 * Since 2.2.0 (spec 213): the rules of the fields a write takes, in one place, so that a write that does not go through
 * a form cannot store what the form refuses (a title over the column's size, a `javascript:` link, a colour that breaks
 * out of `style="…"`). The form types use these and only add their labels and widgets.
 */
final class TaskConstraints
{
    /** The `task_board_tasks.title` column. */
    public const TITLE_MAX = 255;

    /** Rendered inside style="…": hex colours only (#rgb, #rgba, #rrggbb, #rrggbbaa). */
    public const COLOR_PATTERN = '/^#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/D';

    /** A task colour is #rrggbb (the column holds 7 characters). */
    public const TASK_COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/D';

    /** At most a week of work in one time entry. */
    public const MAX_MINUTES = 10080;

    public const COLUMN_NAME_MAX = 128;

    public const NOTE_MAX = 512;

    public const URL_MAX = 2048;

    public const LABEL_MAX = 255;

    public const EXTERNAL_ID_MAX = 128;

    public const BOARD_TEXT_MAX = 255;

    public const TAG_MAX = 64;

    /** Since 2.3.0 (audit IC-L3): the most tags a task has, as the task form's tag field and the API allow. */
    public const TAGS_MAX = 20;

    /** Since 3.11.0: the most tasks one quick add creates (one per line). */
    public const QUICK_ADD_MAX_LINES = 50;

    /**
     * Since 3.11.1 (audit ZGN-I5): the most characters a quick add posts, blank lines included — 50 lines of a 255-character
     * title and its line break. Checked before the text is split, and the textarea's `maxlength`.
     */
    public const QUICK_ADD_MAX_LENGTH = self::QUICK_ADD_MAX_LINES * 256;

    /** @return list<Constraint> */
    public static function taskTitle(): array
    {
        // Since 1.15: the column is VARCHAR(255) — a longer title is an error, not a database error.
        return [new NotBlank(), new Length(max: self::TITLE_MAX)];
    }

    /**
     * Since 3.11.0 (Beacon 2026-12-01): the quick add of a column takes one task per line — at least one title, at most
     * {@see self::QUICK_ADD_MAX_LINES} lines, each at most {@see self::TITLE_MAX} characters. Blank lines are skipped.
     * Since 3.11.1 (audit ZGN-I5): at most {@see self::QUICK_ADD_MAX_LENGTH} characters in all, checked first.
     *
     * @return list<Constraint>
     */
    public static function quickAddTitles(): array
    {
        return [new NotBlank(), new Callback(static function (mixed $value, ExecutionContextInterface $context): void {
            $text = is_string($value) ? $value : '';
            // Since 3.11.1 (audit ZGS-I3): a line break counts once, as the textarea's `maxlength` counts it (a browser
            // submits CRLF).
            if (mb_strlen(preg_replace('/\R/u', "\n", $text) ?? $text) > self::QUICK_ADD_MAX_LENGTH) {
                self::violation($context, message: 'task_board.quick_add.too_large', max: self::QUICK_ADD_MAX_LENGTH);

                return;
            }
            $titles = self::quickAddLines($text);
            if (count($titles) > self::QUICK_ADD_MAX_LINES) {
                self::violation($context, message: 'task_board.quick_add.too_many', max: self::QUICK_ADD_MAX_LINES);

                return;
            }
            foreach ($titles as $title) {
                if (mb_strlen($title) > self::TITLE_MAX) {
                    self::violation($context, message: 'task_board.quick_add.too_long', max: self::TITLE_MAX);

                    return;
                }
            }
        })];
    }

    /** A violation whose message is a key of the `validators` domain, with `%max%`. */
    private static function violation(ExecutionContextInterface $context, string $message, int $max): void
    {
        $context->buildViolation($message)->setParameter('%max%', (string) $max)->setTranslationDomain('validators')->addViolation();
    }

    /**
     * Since 3.11.0: the titles of a quick add, one per line, trimmed, blank lines skipped.
     *
     * @return list<string>
     */
    public static function quickAddLines(string $text): array
    {
        $lines = preg_split('/\R/u', $text);

        return array_values(array_filter(array_map(trim(...), $lines === false ? [$text] : $lines), static fn (string $line): bool => $line !== ''));
    }

    /** @return list<Constraint> */
    public static function taskColor(): array
    {
        return [new Regex(pattern: self::TASK_COLOR_PATTERN)];
    }

    /** @return list<Constraint> */
    public static function tagName(): array
    {
        return [new NotBlank(), new Length(max: self::TAG_MAX)];
    }

    /** @return list<Constraint> */
    public static function boardName(): array
    {
        return [new NotBlank(), new Length(max: self::BOARD_TEXT_MAX)];
    }

    /** @return list<Constraint> */
    public static function boardSlug(): array
    {
        return [new Length(max: self::BOARD_TEXT_MAX)];
    }

    /** @return list<Constraint> */
    public static function boardIcon(string $tooLongMessage, string $invalidMessage): array
    {
        return [
            new Length(max: BoardIcon::MAX_BYTES, countUnit: Length::COUNT_BYTES, maxMessage: $tooLongMessage),
            new Regex(pattern: BoardIcon::PATTERN, message: $invalidMessage),
        ];
    }

    /** @return list<Constraint> */
    public static function columnName(): array
    {
        return [new NotBlank(), new Length(max: self::COLUMN_NAME_MAX)];
    }

    /** @return list<Constraint> */
    public static function columnColor(): array
    {
        return [new Regex(pattern: self::COLOR_PATTERN)];
    }

    /**
     * Since 2.9.0: a column icon is empty, one emoji ({@see BoardIcon}) or one of `$knownIds` (`<set>:<name>`), whatever widget
     * the host gives the field: no free text or markup is stored.
     *
     * @param list<string> $knownIds
     *
     * @return list<Constraint>
     */
    public static function columnIcon(array $knownIds, string $message = 'A column icon is one emoji or one of the offered icons.'): array
    {
        return [new Callback(static function (mixed $value, ExecutionContextInterface $context) use ($knownIds, $message): void {
            if ($value === null || $value === '') {
                return;
            }
            if (!is_string($value) || !ColumnIcon::isValid($value, $knownIds)) {
                $context->buildViolation($message)->addViolation();
            }
        })];
    }

    /** @return list<Constraint> */
    public static function commentBody(): array
    {
        return [new NotBlank(), new Length(max: TaskComment::MAX_LENGTH)];
    }

    /** @return list<Constraint> */
    public static function timeMinutes(): array
    {
        return [new NotNull(), new Range(min: 1, max: self::MAX_MINUTES)];
    }

    /** @return list<Constraint> */
    public static function timeLoggedAt(): array
    {
        return [new NotNull()];
    }

    /** @return list<Constraint> */
    public static function timeNote(): array
    {
        return [new Length(max: self::NOTE_MAX)];
    }

    /**
     * Since 3.9.0 (owner D-20261129-21): the required reason of a void or unvoid of a manual time entry.
     *
     * @return list<Constraint>
     */
    public static function timeVoidReason(): array
    {
        return [new NotBlank(normalizer: 'trim'), new Length(max: TaskTimeEntry::VOID_REASON_MAX)];
    }

    /** @return list<Constraint> */
    public static function linkUrl(): array
    {
        return [
            new NotBlank(),
            // Rendered as href: only http(s) — rejects javascript:, data:, vbscript:…
            new Url(protocols: ['http', 'https'], requireTld: false),
            new Length(max: self::URL_MAX),
        ];
    }

    /** @return list<Constraint> */
    public static function linkLabel(): array
    {
        return [new Length(max: self::LABEL_MAX)];
    }

    /** @return list<Constraint> */
    public static function linkExternalId(): array
    {
        return [new Length(max: self::EXTERNAL_ID_MAX)];
    }

    /** The rule of a task's dates: a start after the due date is an error. Either may be absent. */
    public static function startsAfterDue(mixed $startAt, mixed $dueAt): bool
    {
        return $startAt instanceof DateTimeInterface && $dueAt instanceof DateTimeInterface && $startAt > $dueAt;
    }
}
