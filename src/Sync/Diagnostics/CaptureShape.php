<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics;

use function array_filter;
use function array_is_list;
use function array_keys;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function filter_var;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function ksort;
use function mb_strlen;
use function mb_substr;
use function parse_url;
use function preg_match;
use function preg_replace;
use function sort;
use function str_ends_with;
use function str_starts_with;
use function strtolower;

use const FILTER_VALIDATE_EMAIL;
use const PHP_URL_HOST;

/**
 * Since 3.28.0 (ClickUp P0): what a diagnostic capture keeps of an answer. `shape` keeps key paths and value types only;
 * a few values that say how the API behaves are kept as part of the type: the value of a short enum-like key
 * (`type`, `source`, `kind`, `mode`), the host of a URL, and whether a string holds a number. `redacted` also keeps a
 * copy of the answer with every identifier, e-mail, URL and secret replaced by a placeholder and any other text cut
 * to 40 characters; what describes a person (a user, creator, assignee, watcher or member object, and keys such as
 * `username`, `email`, `initials` anywhere) is `<person>` there, and a key that holds a number of four or more digits
 * (an id used as a key) is `{key}` in both modes. Stateless (worker mode).
 */
final class CaptureShape
{
    public const MODE_SHAPE = 'shape';

    public const MODE_REDACTED = 'redacted';

    public const MODES = [self::MODE_SHAPE, self::MODE_REDACTED];

    /** The text kept of a string in `redacted` mode. */
    public const TEXT_CUT = 40;

    /** Keys whose short value says how the API behaves (never user text). */
    private const ENUM_KEYS = ['type', 'source', 'kind', 'mode'];

    /** Keys whose value is never kept, in any mode (a public share token, an inbound mail address, secrets). */
    private const SECRET_KEY = '/(token|secret|password|passwd|sharing|inbound|api_?key|authori[sz]ation|cookie|signature|credential)/i';

    /** Keys that hold an identifier. */
    private const ID_KEY = '/(^id$|_id$|^userid$|^uuid$|^custom_id$|^parent$|^top_level_parent$|^chain_id$)/i';

    private const SAFE_KEY = '/^[A-Za-z0-9_.-]{1,64}$/D';

    /** A key that is an id (four digits in a row): never kept as a key path segment. */
    private const ID_LIKE_KEY = '/\d{4}/';

    /** Since 3.28.0 (audit ZQD N1): the only keys kept in a key path (lower snake case); any other is `{key}`. */
    private const PATH_KEY = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** Since 3.28.0: keys whose value describes a person, anywhere in an answer (`redacted` keeps `<person>`). */
    private const PERSON_KEY = '/^(username|user_?name|email|initials|display_?name|full_?name|first_?name|last_?name|phone(_?number)?|profile_?picture|avatar)$/i';

    /** Since 3.28.0: keys whose object (or list of objects) is a person: every text under it is `<person>`. */
    private const PERSON_PARENT = '/^(user|users|userid|user_id|creator|assignee\w*|group_assignees|watchers|followers|members|member|assigned_by|resolved_by|owner|owners|added_by|invited_by)$/i';

    /** Since 3.28.0 (audit ZQD L1): values kept under a person: how the API describes it, never who it is. */
    private const PERSON_SAFE_KEY = '/^(role|role_key|type|kind|mode|source|color|colour)$/i';

    /**
     * Since 3.28.0 (audit ZQD L1): a role or type under a person: one word, never a name with a space; since 3.28.1
     * (audit ZQD-v) lower case only, so a CamelCase name does not survive either.
     */
    private const PERSON_ENUM = '/^[a-z0-9_-]{1,32}$/D';

    /** Since 3.28.0 (audit ZQD L1): a token pasted into a text (a ClickUp personal token, a bearer header). */
    private const TOKEN_TEXT = ['/\bpk_\d+_[A-Z0-9]{16,}/i', '/\bBearer\s+\S+/i'];

    /**
     * Since 3.28.0 (audit ZQD L1): a date custom field's value kept as it is: epoch milliseconds or ISO 8601. Since
     * 3.28.1 (audit ZQD-v NL2) only for a field whose `type` is a date: a phone number of 13 digits is not a date.
     */
    private const FIELD_DATE = '/^(\d{13}|\d{4}-\d{2}-\d{2}([T ][0-9:.]+(Z|[+-]\d{2}:?\d{2})?)?)$/D';

    /**
     * Since 3.28.1 (audit ZQD-v NL1): the keys of a custom field (an item of `custom_fields`) that describe it, redacted
     * like any other key; every other key (`value`, `value_richtext`, …) holds its value and goes through the allow-list.
     */
    private const FIELD_DESCRIPTIVE_KEYS = ['id', 'name', 'type', 'type_config', 'date_created', 'hide_from_guests', 'required', 'orderindex'];

    /** Since 3.28.1 (audit ZQD-v NL2): custom field types whose value is a date (epoch milliseconds or ISO 8601). */
    private const FIELD_TYPES_DATE = ['date'];

    /** Since 3.28.1 (audit ZQD-v NL2): custom field types whose value is a number (or an object of numbers). */
    private const FIELD_TYPES_NUMBER = ['number', 'currency', 'emoji', 'rating', 'automatic_progress', 'manual_progress', 'progress'];

    /** Since 3.28.1 (audit ZQD-v NL2): custom field types whose value is an option (index or id) or a list of option ids. */
    private const FIELD_TYPES_OPTION = ['drop_down', 'labels'];

    /** Since 3.28.1 (audit ZQD-v NL2): custom field types whose value is a boolean. */
    private const FIELD_TYPES_BOOL = ['checkbox'];

    /** Since 3.28.0 (audit ZQD L1): a drop-down or label option id (a UUID). */
    private const OPTION_ID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di';

    /** Since 3.28.0: text kept under a person object (how the API colours it): a hex colour. */
    private const COLOUR = '/^#[0-9A-Fa-f]{3,8}$/D';

    private const ENUM_VALUE = '/^[A-Za-z0-9_ -]{1,32}$/D';

    private const HOST = '/^[a-z0-9.-]{1,253}$/D';

    private const MAX_DEPTH = 12;

    /** Elements of a list looked at (shape), kept (redacted). */
    private const MAX_ITEMS = 50;

    private const MAX_REDACTED_ITEMS = 3;

    private const MAX_KEYS = 200;

    /** The kinds of answer, from the request path (ClickUp API v2 and v3 paths). */
    private const KINDS = [
        '#^team$#'                                  => 'teams',
        '#^team/[^/]+/space$#'                      => 'spaces',
        '#^space/[^/]+/folder$#'                    => 'folders',
        '#^(space|folder)/[^/]+/list$#'             => 'lists',
        '#^(list/[^/]+|team/[^/]+)/task$#'          => 'tasks',
        '#^task/bulk_time_in_status/task_ids$#'     => 'status_history_bulk',
        '#^task/[^/]+$#'                            => 'task_detail',
        '#^task/[^/]+/comment$#'                    => 'comments',
        '#^comment/[^/]+/reply$#'                   => 'replies',
        '#^task/[^/]+/time_in_status$#'             => 'status_history',
        '#^task/[^/]+/time$#'                       => 'task_time',
        '#^team/[^/]+/time_entries$#'               => 'time_entries',
        '#^(list|folder|space)/[^/]+/field$#'       => 'fields',
        '#^team/[^/]+/custom_item$#'                => 'task_types',
        '#^team/[^/]+/member$|^list/[^/]+/member$#' => 'members',
        '#^user$#'                                  => 'user',
        '#^(list|folder|space)/[^/]+$#'             => 'container',
    ];

    public const KIND_OTHER = 'other';

    /** The kind of an answer from its path. */
    public static function kindOf(string $path): string
    {
        foreach (self::KINDS as $pattern => $kind) {
            if (preg_match($pattern, $path) === 1) {
                return $kind;
            }
        }

        return self::KIND_OTHER;
    }

    /**
     * The path with its ids replaced (ClickUp paths alternate a noun and an id: `task/{id}/comment`) and the query's
     * keys, never its values: `task/{id}/comment?start&start_id`.
     *
     * @param array<string, mixed> $query
     */
    public static function endpoint(string $path, array $query): string
    {
        $segments = explode('/', $path);
        foreach ($segments as $index => $segment) {
            // Since 3.35.1: the bulk time in status is the one path whose second segment is a noun.
            $segments[$index] = ($index % 2 === 1 && $segment !== 'bulk_time_in_status') || preg_match(self::SAFE_KEY, $segment) !== 1 ? '{id}' : $segment;
        }
        $keys = array_values(array_filter(array_map(strval(...), array_keys($query)), static fn (string $key): bool => preg_match(self::SAFE_KEY, $key) === 1));
        sort($keys);

        $endpoint = implode('/', $segments);

        return mb_substr($keys === [] ? $endpoint : $endpoint . '?' . implode('&', $keys), 0, 191);
    }

    /**
     * Key paths and the types seen at each (`tasks[].custom_fields[].type` => [`string=drop_down`, …]), sorted.
     *
     * @param array<mixed> $data
     *
     * @return array<string, list<string>>
     */
    public static function shape(array $data): array
    {
        $paths = [];
        self::walk($data, '', $paths, 0, null);
        ksort($paths);
        foreach ($paths as $path => $types) {
            $types = array_values(array_unique($types));
            sort($types);
            $paths[$path] = $types;
        }

        return $paths;
    }

    /**
     * The answer with every value that could identify or authorise replaced (`redacted` mode).
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    public static function redact(array $data): array
    {
        $redacted = self::redactValue($data, null, 0, false);

        return is_array($redacted) ? $redacted : [];
    }

    /**
     * Every path seen in `$paths` that `$pattern` names: the path itself, or (ending in `*`) every path under it.
     *
     * @param array<string, list<string>> $paths
     *
     * @return array<string, list<string>>
     */
    public static function matching(array $paths, string $pattern): array
    {
        $prefix = str_ends_with($pattern, '*') ? mb_substr($pattern, 0, -1) : null;
        $found  = [];
        foreach ($paths as $path => $types) {
            if ($prefix === null ? $path === $pattern : str_starts_with($path, $prefix)) {
                $found[$path] = $types;
            }
        }

        return $found;
    }

    /**
     * @param array<string, list<string>> $paths
     */
    private static function walk(mixed $value, string $path, array &$paths, int $depth, ?string $key): void
    {
        $at = $path === '' ? '$' : $path;
        $paths[$at] ??= [];
        if ($key !== null && preg_match(self::SECRET_KEY, $key) === 1) {
            // A secret's place is said, never what it holds (nor what is under it).
            $paths[$at][] = 'redacted';

            return;
        }
        if (is_array($value)) {
            $list         = array_is_list($value);
            $paths[$at][] = $list ? 'array' : 'object';
            if ($depth >= self::MAX_DEPTH) {
                return;
            }
            if ($list) {
                foreach (array_slice($value, 0, self::MAX_ITEMS) as $item) {
                    self::walk($item, $path . '[]', $paths, $depth + 1, $key);
                }

                return;
            }
            foreach (array_slice($value, 0, self::MAX_KEYS, true) as $name => $item) {
                $name = (string) $name;
                self::walk($item, ($path === '' ? '' : $path . '.') . self::keyName($name), $paths, $depth + 1, $name);
            }

            return;
        }
        $paths[$at][] = self::typeOf($value, $key);
    }

    /** A key as a path segment: itself when it is a plain name, `{key}` when it is not or looks like an id. */
    private static function keyName(string $name): string
    {
        return preg_match(self::PATH_KEY, $name) === 1 && preg_match(self::ID_LIKE_KEY, $name) !== 1 ? $name : '{key}';
    }

    private static function typeOf(mixed $value, ?string $key): string
    {
        return match (true) {
            $value === null   => 'null',
            is_bool($value)   => 'bool',
            is_int($value)    => 'int',
            is_float($value)  => 'float',
            is_string($value) => self::stringType($value, $key),
            default           => 'unknown',
        };
    }

    private static function stringType(string $value, ?string $key): string
    {
        if ($key !== null && in_array(strtolower($key), self::ENUM_KEYS, true) && preg_match(self::ENUM_VALUE, $value) === 1) {
            return 'string=' . $value;
        }
        $host = self::hostOf($value);
        if ($host !== null) {
            return 'url@' . $host;
        }
        if ($value !== '' && is_numeric($value)) {
            return 'string(numeric)';
        }

        return $value === '' ? 'string(empty)' : 'string';
    }

    private static function hostOf(string $value): ?string
    {
        if (preg_match('#^https?://#i', $value) !== 1) {
            return null;
        }
        $host = parse_url($value, PHP_URL_HOST);
        $host = is_string($host) ? strtolower($host) : '';

        return preg_match(self::HOST, $host) === 1 ? $host : 'invalid';
    }

    private static function redactValue(mixed $value, ?string $key, int $depth, bool $person): mixed
    {
        if ($key !== null && preg_match(self::SECRET_KEY, $key) === 1) {
            return '<redacted>';
        }
        $person = $person || ($key !== null && preg_match(self::PERSON_PARENT, $key) === 1);
        if (is_array($value)) {
            if ($depth >= self::MAX_DEPTH) {
                return '<deeper>';
            }
            $out = [];
            if (array_is_list($value)) {
                foreach (array_slice($value, 0, self::MAX_REDACTED_ITEMS) as $item) {
                    $out[] = self::redactValue($item, $key, $depth + 1, $person);
                }
                if (count($value) > self::MAX_REDACTED_ITEMS) {
                    $out[] = '<' . (count($value) - self::MAX_REDACTED_ITEMS) . ' more>';
                }

                return $out;
            }
            // A custom field (an item of `custom_fields`): its value only as the allow-list keeps it (audit ZQD L1).
            // Since 3.28.1 (audit ZQD-v NL1/NL2): every key but the descriptive ones, kept by what the field's type allows.
            $field = $key !== null && strtolower($key) === 'custom_fields';
            $type  = $field && is_string($value['type'] ?? null) ? strtolower($value['type']) : null;
            foreach (array_slice($value, 0, self::MAX_KEYS, true) as $name => $item) {
                $name                      = (string) $name;
                $out[self::keyName($name)] = $field && !in_array(strtolower($name), self::FIELD_DESCRIPTIVE_KEYS, true)
                    ? self::fieldValue($item, $type)
                    : self::redactValue($item, $name, $depth + 1, $person);
            }

            return $out;
        }
        if ($value === null || is_bool($value)) {
            return $value;
        }
        if ($person) {
            // Under a user, creator, assignee, watcher or member (or an item of such a list): who it is never stays, only
            // how the API describes it.
            return $key !== null && preg_match(self::PERSON_SAFE_KEY, $key) === 1 && (!is_string($value) || preg_match(self::PERSON_ENUM, $value) === 1 || preg_match(self::COLOUR, $value) === 1)
                ? $value
                : ($value === '' ? '' : '<person>');
        }
        if ($key !== null && preg_match(self::ID_KEY, $key) === 1) {
            return '<id>';
        }
        if ($key !== null && preg_match(self::PERSON_KEY, $key) === 1) {
            return $value === '' ? '' : '<person>';
        }
        if (!is_string($value)) {
            return $value;
        }
        if ($key !== null && in_array(strtolower($key), self::ENUM_KEYS, true) && preg_match(self::ENUM_VALUE, $value) === 1) {
            return $value;
        }
        $host = self::hostOf($value);
        if ($host !== null) {
            return '<url@' . $host . '>';
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) !== false || preg_match('/[^\s@]+@[^\s@]+\.[^\s@]+/', $value) === 1) {
            return '<email>';
        }
        // A token pasted into any text goes before the text is cut.
        $value = (string) preg_replace(self::TOKEN_TEXT, '<redacted>', $value);

        return mb_strlen($value) > self::TEXT_CUT ? mb_substr($value, 0, self::TEXT_CUT) . '…' : $value;
    }

    /**
     * Since 3.28.0 (audit ZQD L1): a custom field's value in `redacted` mode. Since 3.28.1 (audit ZQD-v NL2) by the
     * field's `type`: a date keeps epoch milliseconds or ISO 8601; a number, currency, rating (emoji) or progress keeps a
     * number; a drop-down keeps its option index and an option id as `<id>`, labels a list of `<id>`; a checkbox keeps a
     * boolean. Any other type (phone, e-mail, URL, text, location, users, attachment, tasks, formula…) is `<value>`.
     * Without a type: a number or a boolean stays, a string is `<value>`. Null and the empty string stay everywhere.
     */
    private static function fieldValue(mixed $value, ?string $type): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if ($type === null) {
            return is_bool($value) || is_int($value) || is_float($value) ? $value : '<value>';
        }
        if (in_array($type, self::FIELD_TYPES_DATE, true)) {
            return is_int($value) || (is_string($value) && preg_match(self::FIELD_DATE, $value) === 1) ? $value : '<value>';
        }
        if (in_array($type, self::FIELD_TYPES_NUMBER, true)) {
            return self::fieldNumber($value);
        }
        if (in_array($type, self::FIELD_TYPES_OPTION, true)) {
            return self::fieldOption($value);
        }
        if (in_array($type, self::FIELD_TYPES_BOOL, true)) {
            return is_bool($value) || $value === 'true' || $value === 'false' ? $value : '<value>';
        }

        return '<value>';
    }

    /** A number, a numeric string, or an object of them one level deep (a progress: `{percent_complete: 50}`). */
    private static function fieldNumber(mixed $value): mixed
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return $value;
        }
        if (is_array($value) && $value !== [] && !array_is_list($value)) {
            $out = [];
            foreach (array_slice($value, 0, self::MAX_KEYS, true) as $name => $item) {
                $out[self::keyName((string) $name)] = is_int($item) || is_float($item) || (is_string($item) && is_numeric($item)) ? $item : '<value>';
            }

            return $out;
        }

        return '<value>';
    }

    /** An option index (a drop-down's `orderindex`), an option id (`<id>`) or a list of option ids (labels). */
    private static function fieldOption(mixed $value): mixed
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value)) {
            return preg_match(self::OPTION_ID, $value) === 1 ? '<id>' : '<value>';
        }
        if (is_array($value) && array_is_list($value) && $value !== [] && count(array_filter($value, static fn (mixed $item): bool => is_string($item) && preg_match(self::OPTION_ID, $item) === 1)) === count($value)) {
            return array_map(static fn (): string => '<id>', array_slice($value, 0, self::MAX_REDACTED_ITEMS));
        }

        return '<value>';
    }
}
