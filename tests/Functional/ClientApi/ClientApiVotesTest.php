<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Service\TaskVoteManager;


/**
 * Since 3.21.0: the cards and the detail of the client API carry the votes of a board that has them on, and whether the
 * reader voted; a board with votes off answers `null` and `false`.
 */
final class ClientApiVotesTest extends ClientApiTestCase
{
    public function testCardsAndDetailCarryTheVotes(): void
    {
        $voting = $this->board('Feedback', tenantKey: 'tenant-a');
        $voting->setVotesEnabled(true);
        $this->em->flush();
        $voted = $this->task($voting, 'Dark mode');
        $this->task($voting, 'Export to CSV');
        $plain = $this->task($this->board('Plain', tenantKey: 'tenant-a'), 'Plain task');

        $votes = self::getContainer()->get(TaskVoteManager::class);
        self::assertInstanceOf(TaskVoteManager::class, $votes);
        $task = $this->em->find(Task::class, $voted->getId());
        self::assertInstanceOf(Task::class, $task);
        self::assertTrue($votes->vote($task, $this->owner));

        $this->call('GET', '/boards/' . $voting->getId() . '/tasks');
        self::assertResponseIsSuccessful();
        $cards = $this->json()['tasks'];
        self::assertSame([['Dark mode', 1, true], ['Export to CSV', 0, false]], $this->rows($cards));

        $this->call('GET', '/tasks/' . $voted->getId());
        self::assertSame([1, true], [$this->json()['task']['votes'], $this->json()['task']['voted']]);

        $this->call('GET', '/tasks/' . $plain->getId());
        self::assertSame([null, false], [$this->json()['task']['votes'], $this->json()['task']['voted']]);
    }

    /**
     * @param list<array<string, mixed>> $cards
     *
     * @return list<array{0: mixed, 1: mixed, 2: mixed}>
     */
    private function rows(array $cards): array
    {
        $rows = [];
        foreach ($cards as $card) {
            $rows[] = [$card['title'], $card['votes'], $card['voted']];
        }
        usort($rows, static fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return $rows;
    }
}
