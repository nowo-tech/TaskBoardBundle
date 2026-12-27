<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync\Diagnostics;

use Nowo\TaskBoardBundle\Sync\Diagnostics\CaptureShape;
use Nowo\TaskBoardBundle\Sync\Diagnostics\DiagnosticChecks;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncCapture;
use PHPUnit\Framework\TestCase;

use function array_column;
use function array_fill;
use function array_keys;
use function implode;
use function json_encode;
use function str_repeat;

/**
 * Since 3.28.0 (ClickUp P0): what a diagnostic sample keeps — the shape of an answer (key paths and types, no value but
 * short enum codes and hosts), the redacted copy (cut text, no id, no secret), the size cap and the checks V1–V13.
 */
final class CaptureShapeTest extends TestCase
{
    private const ANSWER = [
        'tasks' => [[
            'id'          => '86a1x2',
            'name'        => 'Ada Lovelace private note that is quite long indeed',
            'parent'      => '86a1x1',
            'sharing'     => ['public' => true, 'token' => 'share-token-1234', 'public_share_expires_on' => null],
            'reply_count' => '2',
            'points'      => 3.5,
            'status'      => ['type' => 'custom', 'status' => 'in review'],
            'attachments' => [['url' => 'https://t000.p.clickup-attachments.com/a/b.png?sig=xyz']],
            'tags'        => [],
        ]],
        'last_page' => true,
    ];

    public function testTheShapeKeepsPathsAndTypesOnly(): void
    {
        $paths = CaptureShape::shape(self::ANSWER);
        self::assertSame(['object'], $paths['$']);
        self::assertSame(['array'], $paths['tasks']);
        self::assertSame(['string(numeric)'], $paths['tasks[].reply_count']);
        self::assertSame(['float'], $paths['tasks[].points']);
        self::assertSame(['string=custom'], $paths['tasks[].status.type']);
        self::assertSame(['url@t000.p.clickup-attachments.com'], $paths['tasks[].attachments[].url']);
        self::assertSame(['redacted'], $paths['tasks[].sharing']);
        self::assertSame(['bool'], $paths['last_page']);
        self::assertSame(['array'], $paths['tasks[].tags']);
        $json = (string) json_encode($paths);
        foreach (['Ada', 'share-token', 'sig=', '86a1x', 'in review'] as $leak) {
            self::assertStringNotContainsString($leak, $json, $leak);
        }
    }

    public function testTheRedactedCopyCutsTextAndDropsIdsAndSecrets(): void
    {
        $copy = CaptureShape::redact(self::ANSWER);
        $task = $copy['tasks'][0];
        self::assertIsArray($task);
        self::assertSame('<id>', $task['id']);
        self::assertSame('<id>', $task['parent']);
        self::assertSame('<redacted>', $task['sharing']);
        self::assertIsArray($task['attachments']);
        self::assertSame(['url' => '<url@t000.p.clickup-attachments.com>'], $task['attachments'][0]);
        self::assertSame(3.5, $task['points']);
        self::assertIsString($task['name']);
        self::assertLessThanOrEqual(CaptureShape::TEXT_CUT + 1, mb_strlen($task['name']));
        $json = (string) json_encode($copy);
        foreach (['share-token', 'sig=', '86a1x'] as $leak) {
            self::assertStringNotContainsString($leak, $json, $leak);
        }
    }

    public function testTheRedactedCopyKeepsNoPersonAndNoIdAsAKey(): void
    {
        // Since 3.28.0: what describes a person is <person> in the copy; an id used as a key is {key} in both modes.
        $answer = [
            'creator'   => ['id' => 7, 'username' => 'Ada Lovelace', 'color' => '#7b68ee', 'initials' => 'AL', 'profilePicture' => 'https://attachments.clickup.com/profilePictures/7.jpg'],
            'assignees' => [['id' => 8, 'username' => 'Grace Hopper', 'email' => 'grace@example.com']],
            'members'   => [['user' => ['id' => 9, 'username' => 'Linus', 'role_key' => 'member'], 'role' => 3]],
            'author'    => ['display_name' => 'Barbara Liskov'],
            'by_user'   => ['123456' => ['time' => 60], 'type' => 'drop_down'],
            'name'      => 'Task name',
        ];
        $copy = CaptureShape::redact($answer);
        $json = (string) json_encode($copy);
        foreach (['Ada', 'Lovelace', 'AL"', 'Grace', 'grace@', 'Linus', 'Barbara', '123456', 'profilePictures', '"7"', ':7,', ':8,', ':9,'] as $leak) {
            self::assertStringNotContainsString($leak, $json, $leak);
        }
        self::assertIsArray($copy['creator']);
        self::assertSame('<person>', $copy['creator']['username']);
        self::assertSame('<person>', $copy['creator']['id'], 'a person\'s id is the person');
        self::assertSame('#7b68ee', $copy['creator']['color'], 'a colour says how the API answers');
        self::assertSame('<person>', $copy['creator']['{key}'], 'profilePicture: not a lower snake case key');
        self::assertIsArray($copy['members']);
        self::assertSame(3, $copy['members'][0]['role']);
        self::assertSame('member', $copy['members'][0]['user']['role_key']);
        self::assertSame('<person>', $copy['author']['display_name']);
        self::assertSame('Task name', $copy['name'], 'text outside a person is cut, not removed');
        self::assertIsArray($copy['by_user']);
        self::assertSame(['{key}', 'type'], array_keys($copy['by_user']));

        $paths = CaptureShape::shape($answer);
        self::assertArrayHasKey('by_user.{key}.time', $paths);
        self::assertStringNotContainsString('123456', (string) json_encode($paths));
    }

    public function testTheRedactedCopyKeepsNoPersonListItemNorUserid(): void
    {
        // Audit ZQD L1 (PoC): `assignees: [81234567]` and `reactions[].userid` were kept.
        $copy = CaptureShape::redact([
            'assignees' => [81234567, '81234568'],
            'watchers'  => [81234569],
            'reactions' => [['reaction' => 'thumbsup', 'userid' => 81234570, 'date' => '1700000000000']],
            'comment'   => [['assignee' => 81234571, 'assigned_by' => ['id' => 81234572]]],
        ]);
        $json = (string) json_encode($copy);
        foreach (['8123456', '8123457'] as $leak) {
            self::assertStringNotContainsString($leak, $json, $leak);
        }
        self::assertSame(['<person>', '<person>'], $copy['assignees']);
        self::assertSame(['<person>'], $copy['watchers']);
        self::assertIsArray($copy['reactions']);
        self::assertSame('<person>', $copy['reactions'][0]['userid']);
        self::assertSame('thumbsup', $copy['reactions'][0]['reaction']);
        self::assertIsArray($copy['comment']);
        self::assertSame('<person>', $copy['comment'][0]['assignee']);
    }

    public function testTheRedactedCopyKeepsACustomFieldValueOnlyFromTheAllowList(): void
    {
        // Audit ZQD L1 (PoC): a phone and a location's formatted_address were kept. One field per answer: a redacted
        // list keeps its first MAX_REDACTED_ITEMS items only.
        // Since 3.28.1 (audit ZQD-v NL2) a value is kept by what its field's type allows: `case => [type, value, expected]`.
        $fields = [
            'phone'     => ['phone', '+34 600 123 456', '<value>'],
            'location'  => ['location', ['formatted_address' => 'Calle Mayor 1, Madrid', 'location' => ['lat' => 40.4, 'lng' => -3.7]], '<value>'],
            'number'    => ['number', 12.5, 12.5],
            'date'      => ['date', '1767225600000', '1767225600000'],
            'iso_date'  => ['date', '2026-12-26T10:00:00Z', '2026-12-26T10:00:00Z'],
            'drop_down' => ['drop_down', 2, 2],
            'labels'    => ['labels', ['0f1e2d3c-4b5a-6978-8a9b-0c1d2e3f4a5b', '1f1e2d3c-4b5a-6978-8a9b-0c1d2e3f4a5b'], ['<id>', '<id>']],
            'option'    => ['drop_down', '0f1e2d3c-4b5a-6978-8a9b-0c1d2e3f4a5b', '<id>'],
            'text'      => ['text', 'Customer said call me', '<value>'],
            'checkbox'  => ['checkbox', true, true],
            'free_list' => ['labels', ['not an option'], '<value>'],
        ];
        foreach ($fields as $case => [$type, $value, $expected]) {
            $copy = CaptureShape::redact(['custom_fields' => [['id' => 'f1', 'type' => $type, 'value' => $value]]]);
            self::assertIsArray($copy['custom_fields']);
            self::assertIsArray($copy['custom_fields'][0]);
            self::assertSame($expected, $copy['custom_fields'][0]['value'], $case);
            self::assertSame($type, $copy['custom_fields'][0]['type']);
            $json = (string) json_encode($copy);
            foreach (['123 456', 'Calle', 'Madrid', '40.4', 'Customer', '0f1e2d3c'] as $leak) {
                self::assertStringNotContainsString($leak, $json, $case . ': ' . $leak);
            }
        }
    }

    public function testEveryValueKeyOfACustomFieldGoesThroughTheAllowList(): void
    {
        // Audit ZQD-v NL1: a text area also answers `value_richtext`, which kept its first 40 characters.
        $copy = CaptureShape::redact(['custom_fields' => [[
            'id'               => 'f1',
            'name'             => 'Notes',
            'type'             => 'text',
            'type_config'      => [],
            'date_created'     => '1767225600000',
            'hide_from_guests' => false,
            'required'         => false,
            'value'            => 'Call Ana on her mobile',
            'value_richtext'   => '{"ops":[{"insert":"Call Ana on her mobile"}]}',
            'value_extra'      => 'Ana',
        ]]]);
        self::assertIsArray($copy['custom_fields']);
        $field = $copy['custom_fields'][0];
        self::assertIsArray($field);
        self::assertSame('<value>', $field['value']);
        self::assertSame('<value>', $field['value_richtext']);
        self::assertSame('<value>', $field['value_extra']);
        self::assertSame('<id>', $field['id']);
        self::assertSame('Notes', $field['name']);
        self::assertSame('text', $field['type']);
        self::assertSame([], $field['type_config']);
        self::assertSame('1767225600000', $field['date_created']);
        self::assertFalse($field['hide_from_guests']);
        self::assertStringNotContainsString('Ana', (string) json_encode($copy));
    }

    public function testACustomFieldValueIsKeptOnlyAsItsTypeAllows(): void
    {
        // Audit ZQD-v NL2: a phone of 13 digits matched the epoch-milliseconds date rule and was kept as it is.
        $cases = [
            'phone 13 digits'       => ['phone', '3460012345678', '<value>'],
            'phone as int'          => ['phone', 3460012345678, '<value>'],
            'email'                 => ['email', 'ana@example.com', '<value>'],
            'url'                   => ['url', 'https://example.com/ana', '<value>'],
            'short_text'            => ['short_text', '12', '<value>'],
            'users'                 => [' Users ', [123], '<value>'],
            'date as int'           => ['date', 1767225600000, 1767225600000],
            'date with text'        => ['date', 'tomorrow', '<value>'],
            'date as list'          => ['date', ['1767225600000'], '<value>'],
            'currency string'       => ['currency', '12.50', '12.50'],
            'emoji rating'          => ['emoji', 4, 4],
            'number with text'      => ['number', 'twelve', '<value>'],
            'number as list'        => ['number', [1, 2], '<value>'],
            'progress'              => ['manual_progress', ['current' => '5', 'percent_completed' => 0.5, 'label' => 'Ana'], ['current' => '5', 'percent_completed' => 0.5, 'label' => '<value>']],
            'progress empty object' => ['automatic_progress', [], '<value>'],
            'drop_down text'        => ['drop_down', 'Ana', '<value>'],
            'drop_down float'       => ['drop_down', 1.5, '<value>'],
            'checkbox string'       => ['checkbox', 'true', 'true'],
            'checkbox text'         => ['checkbox', 'yes Ana', '<value>'],
            'null stays'            => ['phone', null, null],
            'empty stays'           => ['phone', '', ''],
            'no type string'        => [null, '3460012345678', '<value>'],
            'no type int'           => [null, 7, 7],
            'no type float'         => [null, 7.5, 7.5],
            'no type bool'          => [null, false, false],
            'no type list'          => [null, ['Ana'], '<value>'],
            'type not a string'     => [3, '3460012345678', '<value>'],
        ];
        foreach ($cases as $case => [$type, $value, $expected]) {
            $item = ['id' => 'f1', 'value' => $value];
            if ($type !== null) {
                $item['type'] = $type;
            }
            $copy = CaptureShape::redact(['custom_fields' => [$item]]);
            self::assertIsArray($copy['custom_fields']);
            self::assertIsArray($copy['custom_fields'][0]);
            self::assertSame($expected, $copy['custom_fields'][0]['value'], $case);
            self::assertStringNotContainsString('3460012345678', (string) json_encode($copy), $case);
        }
    }

    public function testAPersonKeepsARoleOrTypeOnlyInLowerCase(): void
    {
        $copy = CaptureShape::redact(['user' => ['role_key' => 'AnaGarcia', 'type' => 'member', 'role' => 2, 'color' => '#ff0000']]);
        self::assertIsArray($copy['user']);
        self::assertSame('<person>', $copy['user']['role_key']);
        self::assertSame('member', $copy['user']['type']);
        self::assertSame(2, $copy['user']['role']);
        self::assertSame('#ff0000', $copy['user']['color']);
    }

    public function testATokenPastedIntoATextIsRedacted(): void
    {
        $copy = CaptureShape::redact(['comment_text' => 'pk_12345678_ABCDEFGHIJKLMNOPQRSTUVWX here', 'description' => 'curl -H "Authorisation: Bearer abc.def.ghi" x', 'other' => 'no token']);
        $json = (string) json_encode($copy);
        foreach (['pk_12345678', 'ABCDEFGHIJ', 'abc.def'] as $leak) {
            self::assertStringNotContainsString($leak, $json, $leak);
        }
        self::assertSame('<redacted> here', $copy['comment_text']);
        self::assertSame('no token', $copy['other']);
    }

    public function testTheShapeKeepsOnlyLowerSnakeCaseKeys(): void
    {
        // Audit ZQD N1: any other key (camel case, a name, an e-mail, an id) is {key}.
        $paths = CaptureShape::shape(['date_closed' => 1, 'dateClosed' => 2, 'Ada Lovelace' => 3, 'ada@example.com' => 4, '_private' => 5, 'a.b' => 6, 'x1' => 7]);
        self::assertSame(['$', 'date_closed', 'x1', '{key}'], array_keys($paths));
        self::assertSame(['int'], $paths['{key}']);
    }

    public function testKindsAndEndpointTemplates(): void
    {
        self::assertSame('teams', CaptureShape::kindOf('team'));
        self::assertSame('tasks', CaptureShape::kindOf('list/900200/task'));
        self::assertSame('task_detail', CaptureShape::kindOf('task/86a1x2'));
        self::assertSame('replies', CaptureShape::kindOf('comment/90/reply'));
        self::assertSame('time_entries', CaptureShape::kindOf('team/9/time_entries'));
        self::assertSame(CaptureShape::KIND_OTHER, CaptureShape::kindOf('webhook/1'));
        self::assertSame('list/{id}/task?page&subtasks', CaptureShape::endpoint('list/900200/task', ['page' => 3, 'subtasks' => 'true']));
        self::assertStringNotContainsString('900200', CaptureShape::endpoint('list/900200/task', ['custom_task_ids' => '900200']));
    }

    public function testTheCaptureKeepsAFewPerKindAndFitsTheCap(): void
    {
        $capture = new SyncCapture(CaptureShape::MODE_REDACTED, 2);
        for ($i = 0; $i < 4; ++$i) {
            $capture->observe('list/1/task', [], self::ANSWER);
        }
        self::assertCount(2, $capture->samples()['tasks']);
        self::assertArrayHasKey('sample', $capture->samples()['tasks'][0]['payload']);

        // A huge answer: no copy, then the first key paths only; always within MAX_BYTES.
        $row = [];
        for ($i = 0; $i < 150; ++$i) {
            $row['key_' . $i . '_' . str_repeat('x', 40)] = 'v';
        }
        $wide = [];
        for ($i = 0; $i < 60; ++$i) {
            $wide['group_' . $i . '_' . str_repeat('y', 40)] = $row;
        }
        $capture->observe('task/1', [], $wide);
        $sample = $capture->samples()['task_detail'][0];
        self::assertTrue($sample['truncated']);
        self::assertArrayNotHasKey('sample', $sample['payload']);
        self::assertLessThanOrEqual(SyncCapture::MAX_BYTES, SyncCapture::size($sample['payload']));
        self::assertNotSame([], $sample['payload']['paths']);
    }

    public function testDeepAnswersLongListsNullsAndTextEmailsAreBounded(): void
    {
        // 14 levels of nesting: the shape and the copy stop at MAX_DEPTH (12).
        $deep = ['leaf' => 'x'];
        for ($i = 0; $i < 13; ++$i) {
            $deep = ['level' => $deep];
        }
        $paths = CaptureShape::shape($deep);
        self::assertArrayNotHasKey(str_repeat('level.', 13) . 'leaf', $paths);
        self::assertSame(['object'], $paths[implode('.', array_fill(0, 12, 'level'))]);
        $copy = CaptureShape::redact($deep);
        $at   = $copy;
        for ($i = 0; $i < 12; ++$i) {
            self::assertIsArray($at);
            $at = $at['level'];
        }
        self::assertSame('<deeper>', $at);

        self::assertSame(['null'], CaptureShape::shape(['due_date' => null])['due_date']);

        // A list longer than MAX_REDACTED_ITEMS (3) says how many it left out; an e-mail inside a text is <email>.
        $copy = CaptureShape::redact(['tags' => ['a', 'b', 'c', 'd', 'e'], 'note' => 'write to ada@example.com today']);
        self::assertSame(['a', 'b', 'c', '<2 more>'], $copy['tags']);
        self::assertSame('<email>', $copy['note']);
    }

    public function testTheChecksSaySeenAbsentOrNotSampled(): void
    {
        $capture = new SyncCapture();
        $capture->observe('task/1/comment', [], ['comments' => [['id' => 'c', 'reply_count' => 2, 'date' => '1']]]);
        $checks = [];
        foreach (DiagnosticChecks::evaluate($capture->samples()) as $check) {
            $checks[$check['id']] = $check;
        }
        self::assertCount(13, $checks);
        self::assertSame(DiagnosticChecks::SEEN, $checks['V2']['status']);
        self::assertSame(['int'], $checks['V2']['paths']['comments[].reply_count']);
        self::assertSame(DiagnosticChecks::ABSENT, $checks['V6']['status']);
        self::assertSame(DiagnosticChecks::NOT_SAMPLED, $checks['V12']['status']);
        self::assertSame(['task/{id}/comment'], $checks['V2']['endpoints']);
        self::assertSame([], DiagnosticChecks::evaluate([])[0]['paths']);
        self::assertSame(array_fill(0, 13, DiagnosticChecks::NOT_SAMPLED), array_column(DiagnosticChecks::evaluate([]), 'status'));
    }
}
