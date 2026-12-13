<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteChecklist;
use Nowo\TaskBoardBundle\Sync\Provider\RemotePersonRef;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloAuthorization;
use Nowo\TaskBoardBundle\Sync\Provider\Trello\TrelloCardMapper;
use PHPUnit\Framework\TestCase;

use function array_map;
use function count;
use function json_encode;
use function range;
use function sprintf;
use function str_repeat;
use function strlen;
use function strtoupper;

/**
 * Since 3.19.0: the Trello value mapping — what is left out, what is bounded, how dates and ids are read — and the
 * Authorization header (the only place the key and the token are used).
 */
final class TrelloCardMapperTest extends TestCase
{
    private const ID = '5f1a2b3c0000000000000d01';

    public function testIdsAndDates(): void
    {
        $mapper = new TrelloCardMapper();
        self::assertSame(self::ID, $mapper->id(' ' . self::ID . ' '));
        foreach ([null, 7, '', 'ABC', strtoupper(self::ID), self::ID . '0', [self::ID]] as $bad) {
            self::assertNull($mapper->id($bad), (string) json_encode($bad));
        }
        self::assertSame('2020-07-24T00:28:44+00:00', $mapper->createdAt(self::ID)?->format('c'));
        self::assertNull($mapper->createdAt('bad'));
        self::assertNull($mapper->createdAt('000000000000000000000000'), '1970 is not a creation time');
        self::assertNull($mapper->createdAt('ffffffff0000000000000000'), '2106 is not either');

        self::assertSame('2026-11-02T09:15:00+00:00', $mapper->date('2026-11-02T09:15:00.000Z')?->format('c'));
        self::assertSame('2026-11-02T07:15:00+00:00', $mapper->date('2026-11-02T09:15:00+02:00')?->format('c'));
        foreach ([null, '', 'nonsense', '2026-11-02', '1999-12-31T23:59:59.000Z', '2100-01-01T00:00:00.000Z', '2026-13-45T25:61:61Z', 12] as $bad) {
            self::assertNull($mapper->date($bad), (string) json_encode($bad));
        }
    }

    public function testPeople(): void
    {
        $mapper = new TrelloCardMapper();
        self::assertEquals(new RemotePersonRef(self::ID, 'Alex Example'), $mapper->person(['id' => self::ID, 'fullName' => 'Alex Example', 'username' => 'alex']));
        self::assertEquals(new RemotePersonRef(self::ID, 'alex'), $mapper->person(['id' => self::ID, 'fullName' => '', 'username' => 'alex']));
        self::assertEquals(new RemotePersonRef(self::ID, self::ID), $mapper->person(['id' => self::ID]), 'the id when there is no name');
        self::assertEquals(new RemotePersonRef(self::ID, 'A B'), $mapper->person(['id' => self::ID, 'fullName' => "A\n\x00B"]) ?? null, 'one clean line');
        self::assertNull($mapper->person(['id' => 'bad']));
        self::assertNull($mapper->person('x'));
        self::assertNull($mapper->person(null));
    }

    public function testACardNeedsAnIdAndAName(): void
    {
        $mapper = new TrelloCardMapper();
        self::assertNull($mapper->task(['name' => 'No id'], []));
        self::assertNull($mapper->task(['id' => 'bad', 'name' => 'Bad id'], []));
        self::assertNull($mapper->task(['id' => self::ID, 'name' => " \n "], []));
        $task = $mapper->task(['id' => self::ID, 'name' => 'Bare'], []);
        self::assertSame(['Bare', null, null, [], [], false, false], [$task?->task->title, $task?->task->status, $task?->task->sourceUrl, $task?->checklists, $task?->attachments, $task?->checklistsKnown, $task?->attachmentsKnown]);
        self::assertTrue($task?->watchersKnown ?? false);
        self::assertSame($mapper->createdAt(self::ID)?->format('c'), $task?->remoteUpdatedAt->format('c'));
        self::assertSame(['name'], $task?->presentKeys);
        self::assertSame([], $task?->task->assigneeNames);
    }

    public function testTheDescriptionIsCutAndSanitized(): void
    {
        $mapper = new TrelloCardMapper(maxDescriptionLength: 20);
        $task   = $mapper->task(['id' => self::ID, 'name' => 'Long', 'desc' => str_repeat('word ', 50) . '<script>alert(1)</script>', 'shortLink' => 'AbCd1234'], []);
        self::assertLessThanOrEqual(20, strlen((string) $task?->task->description));
        self::assertNotNull($task?->task->description);
        self::assertSame('https://trello.com/c/AbCd1234', $task->task->sourceUrl, 'built on the short link, never read from the answer');
        $odd = $mapper->task(['id' => self::ID, 'name' => 'Odd', 'shortLink' => 'AbCd 123', 'url' => 'https://evil.test/', 'shortUrl' => 'https://evil.test/'], []);
        self::assertNull($odd?->task->sourceUrl);
        self::assertNull($odd?->details?->customId);
        self::assertNull($mapper->task(['id' => self::ID, 'name' => 'Empty', 'desc' => '  '], [])?->task->description);
    }

    public function testChecklistsAreBounded(): void
    {
        $mapper = new TrelloCardMapper();
        $items  = static fn (int $count, int $c): array => array_map(static fn (int $i): array => ['id' => sprintf('5f1a2b3c4d%04x%010x', $c, $i), 'name' => 'Item ' . $i, 'pos' => $i], range(1, $count));
        $card   = ['id' => self::ID, 'name' => 'Big', 'checklists' => array_map(static fn (int $c): array => ['id' => sprintf('5f1a2b3c4d5e6f7a8b%06x', $c), 'name' => 'List ' . $c, 'pos' => $c, 'checkItems' => $items(300, $c)], range(1, 60))];
        $task   = $mapper->task($card, []);
        self::assertNotNull($task);
        self::assertCount(50, $task->checklists, 'fifty checklists at most');
        $total = 0;
        foreach ($task->checklists as $checklist) {
            self::assertLessThanOrEqual(200, count($checklist->items), 'two hundred items a checklist at most');
            $total += count($checklist->items);
        }
        self::assertSame(1000, $total, 'a thousand items in all');
        // A checklist without the list of items, and numeric-string, float and missing positions.
        $odd = $mapper->task(['id' => self::ID, 'name' => 'Odd', 'checklists' => [
            ['id' => '5f1a2b3c0000000000001101', 'name' => 'B', 'pos' => 1.5, 'checkItems' => 'x'],
            ['id' => '5f1a2b3c0000000000001102', 'name' => 'A', 'pos' => '1'],
            ['id' => '5f1a2b3c0000000000001103', 'name' => 'C', 'pos' => 'x'],
            ['id' => '5f1a2b3c0000000000001104', 'name' => 'D'],
        ]], []);
        self::assertSame(['A', 'B', 'C', 'D'], array_map(static fn (RemoteChecklist $c): string => $c->name, $odd?->checklists ?? []));
        self::assertSame([], $mapper->task(['id' => self::ID, 'name' => 'x', 'checklists' => 'nope'], [])?->checklists);
    }

    public function testTheAuthorizationHeader(): void
    {
        $credential = new ProviderCredential('placeholder-token-0001', 'c', ['scheme' => 'key_token', 'api_key' => 'placeholderkey0001']);
        self::assertSame('OAuth oauth_consumer_key="placeholderkey0001", oauth_token="placeholder-token-0001"', TrelloAuthorization::header($credential));
        // The new-style token (`ATTA` + 64 hex) fits.
        self::assertStringContainsString('ATTA' . str_repeat('a1', 32), TrelloAuthorization::header(new ProviderCredential('ATTA' . str_repeat('a1', 32), 'c', ['scheme' => 'key_token', 'api_key' => str_repeat('ab', 16)])));
        foreach ([new ProviderCredential('x', 'c'), new ProviderCredential('placeholder-token-0001', 'c', ['scheme' => 'key_token'])] as $bad) {
            try {
                TrelloAuthorization::header($bad);
                self::fail('refused');
            } catch (ProviderException $exception) {
                self::assertSame(ProviderErrorCode::UnsupportedCredential, $exception->errorCode);
                self::assertStringNotContainsString('placeholder-token', $exception->getMessage());
            }
        }
    }
}
