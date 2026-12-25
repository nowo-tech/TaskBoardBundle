<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Closure;
use Nowo\TaskBoardBundle\Transition\ColumnTransitionRequirementsInterface;
use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\ValueObject\ColumnTransition;

use function array_map;
use function file_get_contents;
use function is_file;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.26.0 (Beacon minor B): the host's required fields for the tests: by the entered column's name, the fields in
 * `$fields` (none by default); every transition asked is kept. `$meanwhile` runs when asked under the locks (a field
 * that becomes required between the pre-check and the lock).
 */
final class ScriptedTransitionRequirements implements ColumnTransitionRequirementsInterface
{
    /** @var array<string, list<TransitionField>> column name => fields */
    public static array $fields = [];

    /** @var list<ColumnTransition> */
    public static array $asked = [];

    /** Runs when asked under the locks (`$transition->locked`), before the answer; null: none. */
    public static ?Closure $meanwhile = null;

    /**
     * A file another process writes (`{"<column name>": [{"kind": "reason"|"custom_field", "id": "…"}]}`): when set and
     * present, read at every call instead of `$fields` (the host's configuration changing under a running write).
     */
    public static ?string $file = null;

    public static function reset(): void
    {
        self::$fields    = [];
        self::$asked     = [];
        self::$meanwhile = null;
        self::$file      = null;
    }

    public function requiredFieldsFor(ColumnTransition $transition): array
    {
        self::$asked[] = $transition;
        if ($transition->locked && self::$meanwhile instanceof Closure) {
            (self::$meanwhile)($transition);
        }

        if (self::$file !== null && is_file(self::$file)) {
            /** @var array<string, list<array{kind: string, id: string}>> $json */
            $json = json_decode((string) file_get_contents(self::$file), true, 512, JSON_THROW_ON_ERROR);

            return array_map(static fn (array $field): TransitionField => $field['kind'] === 'reason' ? TransitionField::reason() : TransitionField::customField($field['id']), $json[$transition->to->name] ?? []);
        }

        return self::$fields[$transition->to->name] ?? [];
    }
}
