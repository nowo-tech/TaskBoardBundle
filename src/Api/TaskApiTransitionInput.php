<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Api;

use Nowo\TaskBoardBundle\Transition\TransitionField;
use Nowo\TaskBoardBundle\Transition\TransitionInput;

use function array_diff_key;
use function array_is_list;
use function count;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function mb_strlen;
use function trim;

/**
 * Since 3.27.0 (Beacon minor B): the `transition` object of a Task API write that sets a status (`POST /v2/list/{id}/task`,
 * `PUT /v2/task/{id}`, a bulk item): `{"reason": "…", "custom_fields": [{"id": "<field id>", "value": …}]}`, what the
 * status's transition requires. Absent or null: nothing. Any other shape is a 400 `INPUT_002` naming `transition`.
 */
final class TaskApiTransitionInput
{
    private const KEYS = ['reason' => true, 'custom_fields' => true];

    /**
     * @throws TaskApiRefusal
     */
    public static function read(TaskApiInput $input): TransitionInput
    {
        $value = $input->raw('transition');
        if ($value === null) {
            return TransitionInput::none();
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value)) || array_diff_key($value, self::KEYS) !== []) {
            throw self::invalid();
        }
        $reason = $value['reason'] ?? null;
        if ($reason !== null && (!is_string($reason) || mb_strlen(trim($reason)) > TransitionField::REASON_MAX)) {
            throw self::invalid();
        }
        $fields = $value['custom_fields'] ?? [];
        // Since 3.27.0 (audit ZQC): at most TransitionInput::MAX_FIELDS values.
        if (!is_array($fields) || !array_is_list($fields) || count($fields) > TransitionInput::MAX_FIELDS) {
            throw self::invalid();
        }
        $values = [];
        foreach ($fields as $field) {
            $id   = is_array($field) ? ($field['id'] ?? null) : null;
            $item = is_array($field) ? ($field['value'] ?? null) : null;
            if (!is_string($id) || $id === '' || !is_array($field) || array_diff_key($field, ['id' => true, 'value' => true]) !== [] || !($item === null || is_string($item) || is_int($item) || is_float($item))) {
                throw self::invalid();
            }
            $values[$id] = $item;
        }

        return new TransitionInput($reason, $values);
    }

    private static function invalid(): TaskApiRefusal
    {
        return new TaskApiRefusal(400, 'INPUT_002', 'Invalid transition');
    }
}
