<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Trello;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Import\Dto\ImportedTaskDto;
use Nowo\TaskBoardBundle\Sync\Content\RemoteContentSanitizer;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteAttachment;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklist;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklistItem;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteComment;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteStatus;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTask;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteTaskDetails;
use Throwable;

use function array_key_exists;
use function array_keys;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function hexdec;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function preg_match;
use function preg_match_all;
use function substr;
use function trim;
use function usort;

use const INF;

/**
 * Since 3.19.0: one Trello card, action, checklist or member (REST API v1 shapes) as the bundle's provider values. Every
 * value is validated; what does not fit is left out. Titles and names are one clean line, descriptions and comments go
 * through {@see RemoteContentSanitizer::markdown()} (Trello text is Markdown already). Stateless.
 *
 * Ids: a card, list, board, member, checklist, check item, attachment or action is Trello's 24-character hexadecimal
 * object id (a card's first eight hex characters are its creation time in seconds). The card's address is built on the
 * `shortLink` (eight letters or digits), never read from the answer. A card has no priority, no sub-tasks, no
 * dependencies and no estimate: checklist items become the sub-tasks (the sync writes them from the checklists).
 */
final readonly class TrelloCardMapper
{
    /** A Trello object id. */
    public const ID_PATTERN = '/^[a-f0-9]{24}$/D';

    /** A board or card short link (the `/b/<id>` and `/c/<id>` address segment). */
    public const SHORT_LINK_PATTERN = '/^[A-Za-z0-9]{8}$/D';

    /**
     * The card fields and nested resources the adapter asks for (the completeness report lists what they give). Nested
     * resources come with the list rows, so the sync needs no detail call for files, checklists or members.
     */
    public const CARD_QUERY = [
        'fields'            => 'name,desc,due,dueComplete,start,closed,idList,idBoard,idMembers,idShort,shortLink,labels,dateLastActivity',
        'attachments'       => 'true',
        'attachment_fields' => 'name,bytes,mimeType,url,date,isUpload',
        'checklists'        => 'all',
        'checklist_fields'  => 'name,pos',
        'members'           => 'true',
        'member_fields'     => 'fullName,username',
    ];

    /** An uploaded file's address: the card and the attachment ids, then the file name. */
    public const UPLOAD_URL_PATTERN = '#^https://(?:api\.)?trello\.com/1/cards/([a-f0-9]{24})/attachments/([a-f0-9]{24})/download/([^/?\\#\s]{1,255})$#D';

    /** 2000-01-01 and 2100-01-01 UTC (a date outside is not one). */
    private const MIN_DATE = 946_684_800;

    private const MAX_DATE = 4_102_444_800;

    /** Checklists per card, items per checklist, and items in all (the rest is left out). */
    private const MAX_CHECKLISTS = 50;

    private const MAX_ITEMS_PER_CHECKLIST = 200;

    private const MAX_ITEMS = 1000;

    public function __construct(
        private RemoteContentSanitizer $sanitizer = new RemoteContentSanitizer(),
        private int $maxDescriptionLength = 100_000,
    ) {
    }

    /**
     * A card of `GET lists/{id}/cards`, `GET boards/{id}/cards/…` or `GET cards/{id}` with {@see self::CARD_QUERY}; null
     * without a valid id or a name.
     *
     * @param array<mixed> $card
     * @param array<string, array{name: string, position: int}> $lists list id => name and position (the statuses)
     */
    public function task(array $card, array $lists): ?RemoteTask
    {
        $id    = $this->id($card['id'] ?? null);
        $title = $this->line($card['name'] ?? null, 255);
        if ($id === null || $title === '') {
            return null;
        }
        $listId      = $this->id($card['idList'] ?? null);
        $list        = $listId !== null ? ($lists[$listId] ?? null) : null;
        $status      = $list !== null ? new RemoteStatus($list['name'], null, null, $list['position']) : null;
        $description = $this->sanitizer->markdown($this->string($card['desc'] ?? null), $this->maxDescriptionLength);
        $people      = $this->members($card['members'] ?? null);
        $link        = $this->string($card['shortLink'] ?? null);
        $number      = $this->string($card['idShort'] ?? null);
        $due         = $this->date($card['due'] ?? null);
        $created     = $this->createdAt($id);

        return new RemoteTask(
            task: new ImportedTaskDto(
                title: $title,
                externalId: $id,
                status: $status?->name,
                priority: TaskPriority::Normal,
                description: $description === '' ? null : $description,
                dueAt: $due,
                tags: $this->labels($card['labels'] ?? null),
                sourceUrl: preg_match(self::SHORT_LINK_PATTERN, $link) === 1 ? 'https://trello.com/c/' . $link : null,
                startAt: $this->date($card['start'] ?? null),
                createdAt: $created,
                // Trello gives no e-mail address: the people are matched by name and by their Trello id.
                assigneeNames: array_map(static fn (RemotePersonRef $person): string => $person->name, $people),
                hasPriority: false,
                assigneeRefs: $people,
            ),
            remoteUpdatedAt: $this->date($card['dateLastActivity'] ?? null) ?? $created ?? new DateTimeImmutable('@0'),
            archived: ($card['closed'] ?? false) === true,
            attachments: $this->attachments($card['attachments'] ?? null),
            inlineImageUrls: $this->imageUrls($description),
            // Trello does not list who follows a card: known to be none.
            watchersKnown: true,
            checklists: $this->checklists($card['checklists'] ?? null, $people),
            checklistsKnown: array_key_exists('checklists', $card),
            status: $status,
            listId: $listId,
            listName: $list['name'] ?? null,
            details: new RemoteTaskDetails(
                customId: preg_match('/^\d{1,9}$/D', $number) === 1 ? '#' . $number : null,
                dueHasTime: $due instanceof DateTimeImmutable,
                path: $list !== null ? [$list['name']] : [],
                locations: $listId !== null && $list !== null ? [['id' => $listId, 'name' => $list['name']]] : [],
            ),
            presentKeys: $this->presentKeys($card),
            attachmentsKnown: array_key_exists('attachments', $card),
        );
    }

    /**
     * A comment action of `GET cards/{id}/actions?filter=commentCard`; null without a valid id, a text or another type.
     *
     * @param array<mixed> $action
     */
    public function comment(array $action): ?RemoteComment
    {
        $id   = $this->id($action['id'] ?? null);
        $data = is_array($action['data'] ?? null) ? $action['data'] : [];
        if ($id === null || ($action['type'] ?? 'commentCard') !== 'commentCard') {
            return null;
        }
        $body   = $this->sanitizer->markdown($this->string($data['text'] ?? null), 5000);
        $author = $this->person($action['memberCreator'] ?? null);

        return new RemoteComment(
            id: $id,
            body: $body,
            authorEmail: null,
            authorName: $author?->name,
            createdAt: $this->date($action['date'] ?? null) ?? $this->createdAt($id) ?? new DateTimeImmutable('@0'),
            inlineImageUrls: $this->imageUrls($body),
            author: $author,
            updatedAt: $this->date($data['dateLastEdited'] ?? null),
        );
    }

    /**
     * A Trello member (`{id, fullName, username}`); null without a valid id. Trello gives no e-mail address.
     */
    public function person(mixed $member): ?RemotePersonRef
    {
        if (!is_array($member)) {
            return null;
        }
        $id = $this->id($member['id'] ?? null);
        if ($id === null) {
            return null;
        }
        $name = $this->line($member['fullName'] ?? null, 120);
        if ($name === '') {
            $name = $this->line($member['username'] ?? null, 120);
        }

        return new RemotePersonRef($id, $name !== '' ? $name : $id);
    }

    /**
     * The creation time inside a Trello object id (the first eight hex characters, seconds since the epoch); null when it
     * falls outside 2000–2100.
     */
    public function createdAt(string $id): ?DateTimeImmutable
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }
        $seconds = (int) hexdec(substr($id, 0, 8));

        return $seconds >= self::MIN_DATE && $seconds < self::MAX_DATE ? new DateTimeImmutable('@' . $seconds) : null;
    }

    /**
     * A Trello date-time (`2026-11-02T09:15:00.000Z`) in UTC; null for anything else or outside 2000–2100.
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

    /** A Trello object id, or null. */
    public function id(mixed $value): ?string
    {
        $value = $this->string($value);

        return preg_match(self::ID_PATTERN, $value) === 1 ? $value : null;
    }

    /**
     * The card's members as people (each once).
     *
     * @return list<RemotePersonRef>
     */
    private function members(mixed $members): array
    {
        $refs = [];
        foreach (is_array($members) ? array_slice($members, 0, 100) : [] as $member) {
            $ref = $this->person($member);
            if ($ref instanceof RemotePersonRef) {
                $refs[$ref->providerUserId] = $ref;
            }
        }

        return array_values($refs);
    }

    /**
     * Labels as tags: the name, or the colour of an unnamed label; one clean line each, at most 64 bytes and 100 labels.
     *
     * @return list<string>
     */
    private function labels(mixed $labels): array
    {
        $tags = [];
        foreach (is_array($labels) ? array_slice($labels, 0, 100) : [] as $label) {
            if (!is_array($label)) {
                continue;
            }
            $tag = $this->line($label['name'] ?? null, 64);
            if ($tag === '') {
                $tag = $this->line($label['color'] ?? null, 64);
            }
            if ($tag !== '') {
                $tags[$tag] = true;
            }
        }

        return array_keys($tags);
    }

    /**
     * The uploaded files of a card (`isUpload` true, the address of the card's own download path). A link attachment is
     * not a file: it is never downloaded.
     *
     * @return list<RemoteAttachment>
     */
    private function attachments(mixed $files): array
    {
        $out = [];
        foreach (is_array($files) ? array_slice($files, 0, 200) : [] as $file) {
            if (!is_array($file) || ($file['isUpload'] ?? false) !== true) {
                continue;
            }
            $id  = $this->id($file['id'] ?? null);
            $url = $this->string($file['url'] ?? null);
            if ($id === null || preg_match(self::UPLOAD_URL_PATTERN, $url) !== 1) {
                continue;
            }
            $out[] = new RemoteAttachment(
                id: $id,
                name: $this->line($file['name'] ?? null, 255) ?: 'file',
                size: is_int($file['bytes'] ?? null) && $file['bytes'] >= 0 ? $file['bytes'] : null,
                mime: ($mime = $this->line($file['mimeType'] ?? null, 127)) !== '' ? $mime : null,
                url: $url,
                updatedAt: $this->date($file['date'] ?? null),
            );
        }

        return $out;
    }

    /**
     * The card's checklists in Trello's order (`pos`); each item becomes a sub-task. An item's member is named when the
     * card's members name them.
     *
     * @param list<RemotePersonRef> $people
     *
     * @return list<RemoteChecklist>
     */
    private function checklists(mixed $checklists, array $people): array
    {
        $byId = [];
        foreach ($people as $person) {
            $byId[$person->providerUserId] = $person;
        }
        $out   = [];
        $total = 0;
        foreach ($this->sorted(is_array($checklists) ? array_slice($checklists, 0, self::MAX_CHECKLISTS) : []) as $checklist) {
            $id = $this->id($checklist['id'] ?? null);
            if ($id === null) {
                continue;
            }
            $items = [];
            foreach ($this->sorted(is_array($checklist['checkItems'] ?? null) ? array_slice($checklist['checkItems'], 0, self::MAX_ITEMS_PER_CHECKLIST) : []) as $item) {
                $itemId = $this->id($item['id'] ?? null);
                $name   = $this->line($item['name'] ?? null, 255);
                if ($itemId === null || $name === '' || $total >= self::MAX_ITEMS) {
                    continue;
                }
                ++$total;
                $member  = $this->id($item['idMember'] ?? null);
                $items[] = new RemoteChecklistItem($itemId, $name, count($items), ($item['state'] ?? null) === 'complete', $member !== null ? ($byId[$member] ?? null) : null);
            }
            $out[] = new RemoteChecklist($id, $this->line($checklist['name'] ?? null, 255) ?: 'Checklist', count($out), $items);
        }

        return $out;
    }

    /**
     * The array rows ordered by their numeric `pos` (a row without one goes last, then by position in the answer),
     * numbered from 0.
     *
     * @param array<mixed> $rows
     *
     * @return list<array<mixed>>
     */
    private function sorted(array $rows): array
    {
        $keyed = [];
        foreach (array_values($rows) as $index => $row) {
            if (is_array($row)) {
                $pos     = $row['pos'] ?? null;
                $keyed[] = [is_int($pos) || is_float($pos) ? (float) $pos : (is_string($pos) && is_numeric($pos) ? (float) $pos : INF), $index, $row];
            }
        }
        usort($keyed, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_values(array_map(static fn (array $entry): array => $entry[2], $keyed));
    }

    /**
     * The keys of the answer that carry a value (`[A-Za-z0-9_]{1,40}` only: remote keys are untrusted); `id` is the row's
     * own and not a field.
     *
     * @param array<mixed> $card
     *
     * @return list<string>
     */
    private function presentKeys(array $card): array
    {
        $keys = [];
        foreach ($card as $key => $value) {
            if (is_string($key) && $key !== 'id' && preg_match('/^[A-Za-z0-9_]{1,40}$/D', $key) === 1 && $value !== null && $value !== '' && $value !== [] && $value !== false) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * External images of the Markdown (Trello's own files are attachments, not addresses).
     *
     * @return list<string>
     */
    private function imageUrls(string $markdown): array
    {
        preg_match_all('/!\[[^\]\n]*\]\(\s*<?([^)\s>]+)/', $markdown, $matches);

        return array_values(array_unique($matches[1]));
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
