<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync\Diagnostics;

use Nowo\TaskBoardBundle\Sync\Diagnostics\CaptureShape;
use Nowo\TaskBoardBundle\Sync\Diagnostics\DiagnosticChecks;
use Nowo\TaskBoardBundle\Sync\Diagnostics\SyncCapture;
use PHPUnit\Framework\TestCase;

use function array_fill;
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
        foreach (['Ada', 'Lovelace', 'AL"', 'Grace', 'grace@', 'Linus', 'Barbara', '123456', 'profilePictures'] as $leak) {
            self::assertStringNotContainsString($leak, $json, $leak);
        }
        self::assertIsArray($copy['creator']);
        self::assertSame('<person>', $copy['creator']['username']);
        self::assertSame('#7b68ee', $copy['creator']['color'], 'a colour says how the API answers');
        self::assertSame('<person>', $copy['creator']['profilePicture']);
        self::assertSame('<id>', $copy['creator']['id']);
        self::assertIsArray($copy['members']);
        self::assertSame(3, $copy['members'][0]['role']);
        self::assertSame('<person>', $copy['members'][0]['user']['role_key']);
        self::assertSame('<person>', $copy['author']['display_name']);
        self::assertSame('Task name', $copy['name'], 'text outside a person is cut, not removed');
        self::assertIsArray($copy['by_user']);
        self::assertSame(['{key}', 'type'], array_keys($copy['by_user']));

        $paths = CaptureShape::shape($answer);
        self::assertArrayHasKey('by_user.{key}.time', $paths);
        self::assertStringNotContainsString('123456', (string) json_encode($paths));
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
