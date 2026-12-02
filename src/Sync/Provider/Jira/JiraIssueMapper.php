<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Jira;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Nowo\TaskBoardBundle\Enum\TaskDependencyType;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Import\Dto\ImportedTaskDto;
use Nowo\TaskBoardBundle\Sync\Content\RemoteContentSanitizer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteAttachment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteComment;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatusType;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskDetails;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTimeEntry;
use Throwable;

use function array_key_exists;
use function array_keys;
use function array_slice;
use function array_unique;
use function array_values;
use function filter_var;
use function intdiv;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function mb_scrub;
use function mb_strtolower;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function str_replace;
use function strlen;
use function trim;

use const FILTER_VALIDATE_EMAIL;

/**
 * Since 3.12.0: one Jira Cloud issue, comment or worklog (REST API v3 shapes) as the bundle's provider values. Every
 * value is validated; what does not fit is left out. Texts are sanitized: titles and names are one clean line, rich text
 * goes through {@see JiraAdfRenderer} and then {@see RemoteContentSanitizer::markdown()}. Stateless.
 *
 * Ids: an issue is its numeric id (stable when the issue moves or its project key changes); its key (`DEV-123`) is the
 * custom id shown on the task. A person is the Atlassian `accountId`.
 */
final readonly class JiraIssueMapper
{
    /** A numeric Jira id (issue, comment, worklog, attachment, project, board). */
    public const ID_PATTERN = '/^\d{1,20}$/D';

    /** An Atlassian account id (`5b10a2844c20165700ede21g`, `557058:f58131cb-…`). */
    public const ACCOUNT_PATTERN = '/^[A-Za-z0-9:_-]{1,64}$/D';

    /** An issue key. */
    public const KEY_PATTERN = '/^[A-Z][A-Z0-9_]{0,63}-\d{1,15}$/D';

    /** The issue fields the adapter asks for (the completeness report lists what they give). */
    public const FIELDS = ['summary', 'status', 'priority', 'duedate', 'labels', 'description', 'issuelinks', 'timeoriginalestimate', 'timespent', 'assignee', 'reporter', 'creator', 'created', 'updated', 'parent', 'issuetype', 'attachment', 'resolutiondate', 'project'];

    /** Jira's priority names (default scheme and the older one) => the bundle's levels; any other name is Normal. */
    private const PRIORITIES = [
        'highest' => TaskPriority::Urgent, 'blocker' => TaskPriority::Urgent, 'critical' => TaskPriority::Urgent,
        'high'    => TaskPriority::High, 'major' => TaskPriority::High,
        'low'     => TaskPriority::Low, 'lowest' => TaskPriority::Low, 'minor' => TaskPriority::Low, 'trivial' => TaskPriority::Low,
    ];

    /** `statusCategory.key` => the status type (`done` completes the task). */
    private const CATEGORIES = ['new' => RemoteStatusType::Open, 'indeterminate' => RemoteStatusType::Custom, 'done' => RemoteStatusType::Done];

    /** 2000-01-01 and 2100-01-01 UTC (audit GW-L7: a date outside is not one). */
    private const MIN_DATE = 946_684_800;

    private const MAX_DATE = 4_102_444_800;

    /** Controls and bidi overrides removed from a worklog comment (line feeds are kept). */
    private const DESCRIPTION_STRIP = '/[\x00-\x08\x0B-\x1F\x7F\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    public function __construct(
        private RemoteContentSanitizer $sanitizer = new RemoteContentSanitizer(),
        private JiraAdfRenderer $renderer = new JiraAdfRenderer(),
        private int $maxDescriptionLength = 100_000,
    ) {
    }

    /**
     * An issue of `GET search/jql` or `GET issue/{id}`; null without a valid id or a summary.
     *
     * @param array<mixed> $issue
     * @param string $site the credential's site origin (the issue's address is built on it, never read from the answer)
     */
    public function task(array $issue, string $site, string $siteName): ?RemoteTask
    {
        $id     = $this->id($issue['id'] ?? null);
        $fields = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $title  = $this->line($fields['summary'] ?? null, 255);
        if ($id === null || $title === '') {
            return null;
        }
        $key         = $this->string($issue['key'] ?? null);
        $key         = preg_match(self::KEY_PATTERN, $key) === 1 ? $key : null;
        $description = $this->sanitizer->markdown($this->renderer->markdown($fields['description'] ?? null), $this->maxDescriptionLength);
        $type        = is_array($fields['issuetype'] ?? null) ? $fields['issuetype'] : [];
        $parent      = is_array($fields['parent'] ?? null) && (($type['subtask'] ?? false) === true || ($type['hierarchyLevel'] ?? null) === -1) ? $this->id($fields['parent']['id'] ?? null) : null;
        $priority    = $this->line(is_array($fields['priority'] ?? null) ? ($fields['priority']['name'] ?? null) : null, 64);
        $assignee    = $this->person($fields['assignee'] ?? null);
        $status      = is_array($fields['status'] ?? null) ? $this->status($fields['status'], 0) : null;
        $project     = is_array($fields['project'] ?? null) ? $fields['project'] : [];
        $projectName = $this->line($project['name'] ?? null, 255);
        $estimate    = $fields['timeoriginalestimate'] ?? null;
        $spent       = $fields['timespent'] ?? null;

        return new RemoteTask(
            task: new ImportedTaskDto(
                title: $title,
                externalId: $id,
                parentExternalId: $parent,
                status: $status?->name,
                priority: self::PRIORITIES[mb_strtolower($priority)] ?? TaskPriority::Normal,
                description: $description === '' ? null : $description,
                assigneeEmail: $assignee?->email,
                dueAt: $this->day($fields['duedate'] ?? null),
                estimatedMinutes: is_int($estimate) && $estimate >= 0 ? intdiv($estimate, 60) : null,
                tags: $this->labels($fields['labels'] ?? null),
                sourceUrl: $key !== null ? $site . '/browse/' . $key : null,
                dependsOn: $this->links($fields['issuelinks'] ?? null, $id),
                createdAt: $this->date($fields['created'] ?? null),
                assigneeNames: $assignee instanceof RemotePersonRef && $assignee->email === null ? [$assignee->name] : [],
                hasPriority: $priority !== '',
                assigneeEmails: $assignee instanceof RemotePersonRef && $assignee->email !== null ? [$assignee->email] : [],
                creator: $this->person($fields['creator'] ?? null) ?? $this->person($fields['reporter'] ?? null),
                assigneeRefs: $assignee instanceof RemotePersonRef ? [$assignee] : [],
            ),
            remoteUpdatedAt: $this->date($fields['updated'] ?? null) ?? $this->date($fields['created'] ?? null) ?? new DateTimeImmutable('@0'),
            attachments: $this->attachments($fields['attachment'] ?? null),
            inlineImageUrls: $this->imageUrls($description),
            // Jira lists watchers on their own endpoint: the detail call reads them (TaskDetailProviderInterface).
            watchersKnown: false,
            // Jira has no checklists: known to be none.
            checklistsKnown: true,
            timeSpentSeconds: is_int($spent) && $spent >= 0 ? $spent : null,
            status: $status,
            listId: $this->id($project['id'] ?? null),
            listName: $projectName !== '' ? $projectName : null,
            details: new RemoteTaskDetails(
                customId: $key,
                doneAt: $this->date($fields['resolutiondate'] ?? null),
                path: $projectName !== '' ? [$projectName] : [],
                taskTypeId: $this->id($type['id'] ?? null),
                workspaceId: $siteName,
            ),
            presentKeys: $this->presentKeys($fields),
            attachmentsKnown: array_key_exists('attachment', $fields),
        );
    }

    /**
     * A comment of `GET issue/{id}/comment`; null without a valid id.
     *
     * @param array<mixed> $row
     */
    public function comment(array $row): ?RemoteComment
    {
        $id = $this->id($row['id'] ?? null);
        if ($id === null) {
            return null;
        }
        $body   = $this->sanitizer->markdown($this->renderer->markdown($row['body'] ?? null), 5000);
        $author = $this->person($row['author'] ?? null);

        return new RemoteComment(
            id: $id,
            body: $body,
            authorEmail: $author?->email,
            authorName: $author?->name,
            createdAt: $this->date($row['created'] ?? null) ?? new DateTimeImmutable('@0'),
            inlineImageUrls: $this->imageUrls($body),
            author: $author,
            updatedAt: $this->date($row['updated'] ?? null),
        );
    }

    /**
     * A worklog (`issue/{id}/worklog`, or embedded in an issue's `worklog` field); null without an id, an author or a
     * start. Jira has no timers: every worklog is a finished entry of `timeSpentSeconds`.
     *
     * @param array<mixed> $row
     */
    public function worklog(array $row, ?string $issueId): ?RemoteTimeEntry
    {
        $id     = $this->id($row['id'] ?? null);
        $person = $this->person($row['author'] ?? null);
        $start  = $this->date($row['started'] ?? null);
        $spent  = $row['timeSpentSeconds'] ?? null;
        if ($id === null || !$person instanceof RemotePersonRef || !$start instanceof DateTimeImmutable || !is_int($spent) || $spent < 0) {
            return null;
        }

        return new RemoteTimeEntry(
            id: $id,
            taskId: $this->id($row['issueId'] ?? null) ?? $issueId,
            person: $person,
            start: $start,
            end: $start->add(new DateInterval('PT' . $spent . 'S')), // @igor-ignore - DateTimeImmutable
            durationSeconds: $spent,
            description: $this->description($this->renderer->plainText($row['comment'] ?? null)),
            remoteUpdatedAt: $this->date($row['updated'] ?? null),
        );
    }

    /**
     * An Atlassian user (`{accountId, displayName, emailAddress}`); null without a valid account id. The e-mail is kept
     * only when the site shows it and it is valid.
     */
    public function person(mixed $user): ?RemotePersonRef
    {
        if (!is_array($user)) {
            return null;
        }
        $id = $this->string($user['accountId'] ?? null);
        if (preg_match(self::ACCOUNT_PATTERN, $id) !== 1) {
            return null;
        }
        $name  = $this->line($user['displayName'] ?? null, 120);
        $email = $this->string($user['emailAddress'] ?? null);

        return new RemotePersonRef($id, $name !== '' ? $name : $id, $email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null);
    }

    /**
     * A status (`{name, statusCategory: {key}}`): `new` is open, `indeterminate` in progress, `done` completes the task.
     *
     * @param array<mixed> $row
     */
    public function status(array $row, int $position): ?RemoteStatus
    {
        $name = $this->line($row['name'] ?? null, 255);
        if ($name === '') {
            return null;
        }
        $category = is_array($row['statusCategory'] ?? null) ? $this->string($row['statusCategory']['key'] ?? null) : '';

        return new RemoteStatus($name, self::CATEGORIES[$category] ?? null, null, $position);
    }

    /**
     * A Jira date-time (`2026-11-02T09:15:00.000+0000`) in UTC; null for anything else or outside 2000–2100.
     */
    public function date(mixed $value): ?DateTimeImmutable
    {
        $value = $this->string($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:[+-]\d{2}:?\d{2}|Z)$/D', $value) !== 1) {
            return null;
        }
        try {
            $date = (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }

        return $date->getTimestamp() >= self::MIN_DATE && $date->getTimestamp() < self::MAX_DATE ? $date : null;
    }

    /** A Jira date (`2026-11-20`, the due date) at midnight UTC. */
    private function day(mixed $value): ?DateTimeImmutable
    {
        $value = $this->string($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value && $date->getTimestamp() >= self::MIN_DATE && $date->getTimestamp() < self::MAX_DATE ? $date : null;
    }

    /**
     * The issue's files (`fields.attachment[]`: id, filename, size, mimeType, content, created). The `content` address
     * needs the credential: the adapter resolves it just before the download.
     *
     * @return list<RemoteAttachment>
     */
    private function attachments(mixed $files): array
    {
        $out = [];
        foreach (is_array($files) ? array_slice($files, 0, 200) : [] as $file) {
            $id  = is_array($file) ? $this->id($file['id'] ?? null) : null;
            $url = is_array($file) ? $this->string($file['content'] ?? null) : '';
            if ($id === null || $url === '' || !is_array($file)) {
                continue;
            }
            $out[] = new RemoteAttachment(
                id: $id,
                name: $this->line($file['filename'] ?? null, 255) ?: 'file',
                size: is_int($file['size'] ?? null) && $file['size'] >= 0 ? $file['size'] : null,
                mime: ($mime = $this->line($file['mimeType'] ?? null, 127)) !== '' ? $mime : null,
                url: $url,
                updatedAt: $this->date($file['created'] ?? null),
            );
        }

        return $out;
    }

    /**
     * Issue links: a "Blocks" link reads from this issue (`outwardIssue` = this one blocks it, `inwardIssue` = it blocks
     * this one), a "Duplicate" outward link duplicates; any other link type is related.
     *
     * @return list<array{0: string, 1: TaskDependencyType}>
     */
    private function links(mixed $links, string $selfId): array
    {
        $out = [];
        foreach (is_array($links) ? array_slice($links, 0, 200) : [] as $link) {
            if (!is_array($link)) {
                continue;
            }
            $type    = is_array($link['type'] ?? null) ? mb_strtolower($this->string($link['type']['name'] ?? null)) : '';
            $outward = is_array($link['outwardIssue'] ?? null) ? $this->id($link['outwardIssue']['id'] ?? null) : null;
            $inward  = is_array($link['inwardIssue'] ?? null) ? $this->id($link['inwardIssue']['id'] ?? null) : null;
            $other   = $outward ?? $inward;
            if ($other === null || $other === $selfId) {
                continue;
            }
            $relation = match (true) {
                $type === 'blocks'                         => $outward !== null ? TaskDependencyType::Blocks : TaskDependencyType::BlockedBy,
                $type === 'duplicate' && $outward !== null => TaskDependencyType::Duplicates,
                default                                    => TaskDependencyType::Related,
            };
            $out[$other . '|' . $relation->value] = [$other, $relation];
        }

        return array_values($out);
    }

    /**
     * Labels as tags: one clean line each, at most 64 bytes and 100 labels, each once.
     *
     * @return list<string>
     */
    private function labels(mixed $labels): array
    {
        $tags = [];
        foreach (is_array($labels) ? array_slice($labels, 0, 100) : [] as $label) {
            $tag = $this->line($label, 64);
            if ($tag !== '') {
                $tags[$tag] = true;
            }
        }

        return array_keys($tags);
    }

    /**
     * The keys of the answer's fields that carry a value (`[a-z0-9_]{1,40}` only: remote keys are untrusted).
     *
     * @param array<mixed> $fields
     *
     * @return list<string>
     */
    private function presentKeys(array $fields): array
    {
        $keys = [];
        foreach ($fields as $key => $value) {
            if (is_string($key) && preg_match('/^[a-z0-9_]{1,40}$/D', $key) === 1 && $value !== null && $value !== '' && $value !== [] && $value !== false) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * External images of the Markdown (Jira's own files are attachments, not addresses).
     *
     * @return list<string>
     */
    private function imageUrls(string $markdown): array
    {
        preg_match_all('/!\[[^\]\n]*\]\(\s*<?([^)\s>]+)/', $markdown, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** A worklog comment as plain text, kept whole: line breaks normalised to LF, controls removed; empty → null. */
    private function description(string $text): ?string
    {
        $text = trim((string) preg_replace(self::DESCRIPTION_STRIP, '', str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], mb_scrub($text, 'UTF-8'))));

        return $text === '' ? null : $text;
    }

    private function id(mixed $value): ?string
    {
        $value = $this->string($value);

        return preg_match(self::ID_PATTERN, $value) === 1 ? $value : null;
    }

    private function line(mixed $value, int $maxBytes): string
    {
        return $this->sanitizer->line($this->string($value), $maxBytes);
    }

    private function string(mixed $value): string
    {
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }
}
