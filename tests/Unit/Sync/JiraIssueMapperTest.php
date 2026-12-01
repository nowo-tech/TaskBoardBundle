<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraIssueMapper;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusType;
use PHPUnit\Framework\TestCase;

use function str_repeat;
use function strlen;

use const DATE_ATOM;

/**
 * Since 3.12.0: the edges of the Jira issue, comment, worklog and person mapping — every remote value is validated.
 */
final class JiraIssueMapperTest extends TestCase
{
    private const SITE = 'https://example.atlassian.net';

    public function testIssueEdges(): void
    {
        $mapper = new JiraIssueMapper(maxDescriptionLength: 20);
        self::assertNull($mapper->task(['id' => 'DEV-1', 'fields' => ['summary' => 'x']], self::SITE, 'example'), 'the id is numeric');
        self::assertNull($mapper->task(['id' => '1', 'fields' => ['summary' => " \u{202E} "]], self::SITE, 'example'), 'a blank summary');

        $task = $mapper->task(['id' => '1', 'key' => 'not a key', 'fields' => [
            'summary'              => "Title\u{202E}\nnext",
            'description'          => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => str_repeat('long ', 20)]]]]],
            'issuetype'            => ['id' => '7', 'subtask' => false, 'hierarchyLevel' => 0],
            'parent'               => ['id' => '9'],
            'priority'             => ['name' => 'Something else'],
            'assignee'             => ['accountId' => 'bad id!'],
            'creator'              => 'nobody',
            'reporter'             => ['accountId' => 'acc-1', 'displayName' => '', 'emailAddress' => 'not an e-mail'],
            'duedate'              => '2026-02-31',
            'timeoriginalestimate' => -5,
            'timespent'            => '60',
            'created'              => '1999-12-31T23:59:59.000+0000',
            'updated'              => 'yesterday',
            'resolutiondate'       => '2026-13-45T25:61:61.000+0000',
            'labels'               => ['', ' a ', ['x'], 'a'],
            'issuelinks'           => [
                'junk',
                ['type' => ['name' => 'Blocks'], 'outwardIssue' => ['id' => '1']],
                ['type' => ['name' => 'Duplicate'], 'outwardIssue' => ['id' => '2']],
                ['type' => ['name' => 'Duplicate'], 'inwardIssue' => ['id' => '3']],
                ['type' => ['name' => 'Duplicate'], 'inwardIssue' => ['id' => '3']],
                ['type' => 'x', 'inwardIssue' => ['id' => 'x']],
                ['outwardIssue' => ['id' => '4']],
            ],
            'attachment'           => [['id' => '5', 'content' => self::SITE . '/a', 'size' => -1, 'filename' => '', 'mimeType' => ''], 'junk', ['id' => '6']],
            'project'              => 'junk',
            'custom:field'         => 'ignored key',
            'empty'                => [],
        ]], self::SITE, 'example');
        self::assertNotNull($task);
        self::assertSame('Title next', $task->task->title);
        self::assertSame(20, strlen((string) $task->task->description), 'cut to the byte budget');
        self::assertStringEndsWith('…', (string) $task->task->description);
        self::assertSame([null, TaskPriority::Normal, true, null, null, null], [$task->task->parentExternalId, $task->task->priority, $task->task->hasPriority, $task->task->dueAt, $task->task->estimatedMinutes, $task->timeSpentSeconds]);
        self::assertSame([[], [], null, 'acc-1', 'acc-1', null], [$task->task->assigneeRefs, $task->task->assigneeNames, $task->task->sourceUrl, $task->task->creator?->providerUserId, $task->task->creator?->name, $task->task->creator?->email]);
        self::assertNull($task->task->createdAt, 'before 2000');
        self::assertSame(0, $task->remoteUpdatedAt->getTimestamp());
        self::assertNull($task->details?->doneAt);
        self::assertSame(['a'], $task->task->tags);
        self::assertSame([['2', TaskDependencyType::Duplicates], ['3', TaskDependencyType::Related], ['4', TaskDependencyType::Related]], $task->task->dependsOn);
        self::assertSame([['5', 'file', null, null]], [[$task->attachments[0]->id, $task->attachments[0]->name, $task->attachments[0]->size, $task->attachments[0]->mime]]);
        self::assertSame([null, null, [], null], [$task->listId, $task->listName, $task->details?->path, $task->details?->customId]);
        self::assertNotContains('custom:field', $task->presentKeys);
        self::assertNotContains('empty', $task->presentKeys);

        $minimal = $mapper->task(['id' => '2', 'fields' => ['summary' => 'Bare', 'created' => '2026-11-01T09:00:00Z']], self::SITE, 'example');
        self::assertSame([[], [], false, null, '2026-11-01T09:00:00+00:00'], [$minimal?->attachments, $minimal?->task->dependsOn, $minimal?->attachmentsKnown, $minimal?->status, $minimal?->remoteUpdatedAt->format(DATE_ATOM)]);
        self::assertNull($mapper->task(['id' => '3', 'fields' => ['summary' => 'Due', 'duedate' => '2101-01-01']], self::SITE, 'example')?->task->dueAt, 'after 2100');
        self::assertNull($mapper->task(['id' => '3', 'fields' => ['summary' => 'Due', 'duedate' => 'soon']], self::SITE, 'example')?->task->dueAt);
    }

    public function testStatusesPeopleCommentsAndWorklogs(): void
    {
        $mapper = new JiraIssueMapper();
        self::assertNull($mapper->status(['name' => ''], 0));
        self::assertNull($mapper->status(['name' => 'Odd', 'statusCategory' => ['key' => 'undefined']], 2)?->type);
        self::assertSame(RemoteStatusType::Done, $mapper->status(['name' => 'Closed', 'statusCategory' => ['key' => 'done']], 0)?->type);
        self::assertNull($mapper->person('x'));
        self::assertNull($mapper->person(['accountId' => str_repeat('a', 65)]));
        self::assertNull($mapper->person(['accountId' => 'a', 'emailAddress' => str_repeat('a', 250) . '@example.test'])?->email);

        self::assertNull($mapper->comment(['id' => 'x']));
        $comment = $mapper->comment(['id' => '1', 'body' => ['type' => 'doc', 'content' => [['type' => 'mediaSingle', 'content' => [['type' => 'media', 'attrs' => ['type' => 'external', 'url' => 'https://example.test/i.png', 'alt' => 'i']]]]]]]);
        self::assertSame(['https://example.test/i.png'], $comment?->inlineImageUrls, 'an external image is an inline image');
        self::assertSame([null, null, null], [$comment?->author, $comment?->authorName, $comment?->updatedAt]);

        self::assertNull($mapper->worklog(['id' => 'x'], '1'));
        self::assertNull($mapper->worklog(['id' => '1', 'author' => ['accountId' => 'a'], 'started' => '2026-11-01T09:00:00.000+0000', 'timeSpentSeconds' => -1], '1'));
        self::assertNull($mapper->worklog(['id' => '1', 'author' => ['accountId' => 'a'], 'started' => 'never', 'timeSpentSeconds' => 1], '1'));
        $entry = $mapper->worklog(['id' => '1', 'author' => ['accountId' => 'a'], 'started' => '2026-11-01T09:00:00.000+0000', 'timeSpentSeconds' => 0, 'comment' => "  \t "], '9');
        self::assertSame(['9', 0, null, null], [$entry?->taskId, $entry?->durationSeconds, $entry?->description, $entry?->remoteUpdatedAt]);
        self::assertSame("a\nb", $mapper->worklog(['id' => '1', 'author' => ['accountId' => 'a'], 'started' => '2026-11-01T09:00:00.000+0000', 'timeSpentSeconds' => 1, 'comment' => "a\r\nb\x07"], null)?->description);
        self::assertNull($mapper->date('2026-11-01T09:00:00.000+9999'), 'an offset PHP cannot read');
    }
}
