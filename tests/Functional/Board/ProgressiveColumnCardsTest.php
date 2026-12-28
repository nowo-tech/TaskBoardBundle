<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Board;

use Nowo\TaskBoardBundle\Entity\BoardColumn;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Functional\App\PredictableCsrfTokenManager;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

use function array_key_last;
use function array_map;
use function base64_encode;
use function json_encode;
use function rawurlencode;
use function rtrim;
use function str_repeat;
use function strtr;
use function trim;

use const PHP_INT_MAX;
use const PHP_INT_MIN;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS, `board.cards.progressive`): each column draws `first_batch` cards and a "Show N
 * more" link; the column_cards route answers the next batch, a fragment with the X-Nowo-Task-Board-Cards header and a
 * page without it. A drop posts `placement=end`, the last place of the column whatever the page has of it, and a create
 * comes back to the board at `#nowo-task-card-<id>`.
 */
final class ProgressiveColumnCardsTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const FRAGMENT = ['HTTP_X_NOWO_TASK_BOARD_CARDS' => '1'];

    private const PROGRESSIVE = ['move' => ['enabled' => true], 'board' => ['cards' => ['progressive' => true, 'first_batch' => 2, 'batch_size' => 2]]];

    private TaskBoard $board;

    protected function setUp(): void
    {
        self::$taskBoardConfig = self::$taskBoardConfig !== [] ? self::$taskBoardConfig : self::PROGRESSIVE;
        parent::setUp();
        $this->board = $this->board();
        for ($i = 1; $i <= 5; ++$i) {
            $this->task($this->board, 'Card ' . $i, 0, position: $i - 1);
        }
        $this->task($this->board, 'Alone', 1);
    }

    public function testTheBoardDrawsTheFirstBatchAndTheMoreLink(): void
    {
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $this->boardUrl());
        self::assertResponseIsSuccessful();

        $first = $this->section($crawler, 0);
        self::assertSame('nowo-task-board-column-cards', $first->attr('data-controller'));
        self::assertSame('5', $first->attr('data-nowo-task-board-column-cards-total-value'));
        self::assertSame('false', $first->attr('data-nowo-task-board-column-complete'));
        self::assertSame('visible', $first->attr('data-nowo-task-board-column-cards-prefetch-value'));
        self::assertSame('Show %count% more', $first->attr('data-nowo-task-board-column-cards-more-label-value'));
        self::assertSame('Loading cards…', $first->attr('data-nowo-task-board-column-cards-loading-label-value'));
        self::assertSame($this->cardsPath(0), $first->attr('data-nowo-task-board-column-cards-url-value'));
        self::assertSame(['Card 1', 'Card 2'], $this->titles($first));
        self::assertSame('5', trim($first->filter('.nowo-task-column__count')->text()));
        $more = $first->filter('[data-testid="nowo-task-column-more"]');
        self::assertSame($this->cardsPath(0) . '?after=' . rawurlencode((string) $first->attr('data-nowo-task-board-column-cards-cursor-value')), $more->attr('href'));
        self::assertSame('Show 3 more', trim($more->text()));
        self::assertCount(1, $first->filter('[data-nowo-task-board-column-cards-target="error"][hidden]'));

        $second = $this->section($crawler, 1);
        self::assertNull($second->attr('data-controller'), 'a column the first batch completes has no loader');
        self::assertCount(0, $second->filter('[data-testid="nowo-task-column-more"]'));
        self::assertSame(['Alone'], $this->titles($second));
    }

    public function testTheFragmentsChainEveryCardOnceInOrder(): void
    {
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $this->boardUrl());
        $cursor  = (string) $this->section($crawler, 0)->attr('data-nowo-task-board-column-cards-cursor-value');
        $titles  = ['Card 1', 'Card 2'];
        $calls   = 0;
        while ($cursor !== '' && ++$calls < 10) {
            $fragment = $this->client->request('GET', $this->cardsPath(0) . '?after=' . rawurlencode($cursor), server: self::FRAGMENT);
            self::assertResponseIsSuccessful();
            $response = $this->client->getResponse();
            self::assertSame('5', $response->headers->get('X-Nowo-Task-Board-Total'));
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            self::assertContains('X-Nowo-Task-Board-Cards', $response->getVary());
            self::assertStringNotContainsString('<html', (string) $response->getContent(), 'a fragment, not a page');
            $titles = [...$titles, ...$this->titles($fragment)];
            $cursor = (string) $response->headers->get('X-Nowo-Task-Board-Next');
        }

        self::assertSame(['Card 1', 'Card 2', 'Card 3', 'Card 4', 'Card 5'], $titles);
        self::assertSame(2, $calls);

        // No cursor: from the first card.
        $start = $this->client->request('GET', $this->cardsPath(0), server: self::FRAGMENT);
        self::assertSame(['Card 1', 'Card 2'], $this->titles($start));
        self::assertNotSame('', $this->client->getResponse()->headers->get('X-Nowo-Task-Board-Next'));
    }

    public function testWithoutTheHeaderItIsAPageWithNextCards(): void
    {
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $this->cardsPath(0));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<html', (string) $this->client->getResponse()->getContent());
        $page = $crawler->filter('[data-testid="nowo-task-column-cards-page"]');
        self::assertSame(['Card 1', 'Card 2'], $this->titles($page));
        $next = $crawler->filter('[data-testid="nowo-task-column-cards-next"]');
        self::assertStringStartsWith($this->cardsPath(0) . '?after=', (string) $next->attr('href'));
        self::assertNotNull($crawler->filter('[data-testid="nowo-task-column-cards-back"]')->attr('href'));

        $crawler = $this->client->request('GET', (string) $next->attr('href'));
        self::assertSame(['Card 3', 'Card 4'], $this->titles($crawler->filter('[data-testid="nowo-task-column-cards-page"]')));
        $crawler = $this->client->request('GET', (string) $crawler->filter('[data-testid="nowo-task-column-cards-next"]')->attr('href'));
        self::assertSame(['Card 5'], $this->titles($crawler->filter('[data-testid="nowo-task-column-cards-page"]')));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-column-cards-next"]'), 'the column is complete');
    }

    public function testTheSortOfTheBoardGoesWithEveryBatch(): void
    {
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $this->boardUrl() . '&sort=priority');
        self::assertResponseIsSuccessful();
        $first = $this->section($crawler, 0);
        self::assertSame($this->cardsPath(0) . '?sort=priority', $first->attr('data-nowo-task-board-column-cards-url-value'));
        self::assertStringEndsWith('&sort=priority', (string) $first->filter('[data-testid="nowo-task-column-more"]')->attr('href'));

        $crawler = $this->client->request('GET', $this->cardsPath(0) . '?sort=priority');
        self::assertStringEndsWith('&sort=priority', (string) $crawler->filter('[data-testid="nowo-task-column-cards-next"]')->attr('href'));
    }

    public function testAMalformedCursorIsABadRequest(): void
    {
        $this->login($this->owner);
        $this->client->request('GET', $this->cardsPath(0) . '?after=not-a-cursor', server: self::FRAGMENT);
        self::assertResponseStatusCodeSame(400);
        $this->client->request('GET', $this->cardsPath(0) . '?after[]=x', server: self::FRAGMENT);
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * Audit ZRO-L1: a well-formed token with a position outside the 32-bit column or a year below 1000 is a bad request,
     * not a database error (a 500 on PostgreSQL); the DB matrix runs it on every platform.
     *
     * @param array<string, mixed> $data
     */
    #[DataProvider('forgedCursors')]
    public function testAForgedCursorIsABadRequest(array $data): void
    {
        $this->login($this->owner);
        $token = rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');
        $this->client->request('GET', $this->cardsPath(0) . '?after=' . rawurlencode($token), server: self::FRAGMENT);
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function forgedCursors(): iterable
    {
        yield 'year zero' => [['p' => 0, 'c' => '0000-01-01 00:00:00.000000', 'i' => 'x']];
        yield 'huge position' => [['p' => PHP_INT_MAX, 'c' => '2026-01-01 00:00:00.000000', 'i' => 'x']];
        yield 'tiny position' => [['p' => PHP_INT_MIN, 'c' => '2026-01-01 00:00:00.000000', 'i' => 'x']];
    }

    public function testACursorAtTheEdgesOfItsRangeIsAnsweredNotAnError(): void
    {
        $this->login($this->owner);
        $token = rtrim(strtr(base64_encode((string) json_encode(['p' => 0, 'c' => '9999-12-31 23:59:59.999999', 'i' => str_repeat('z', 300)])), '+/', '-_'), '=');
        $this->client->request('GET', $this->cardsPath(0) . '?after=' . rawurlencode($token), server: self::FRAGMENT);
        self::assertResponseIsSuccessful();
    }

    public function testAColumnOfAnotherBoardIsNotFound(): void
    {
        $other = $this->board('Other');
        $this->login($this->owner);
        $this->client->request('GET', self::BASE . '/board/' . $this->board->getId() . '/column/' . $this->column($other, 0)->getId() . '/cards', server: self::FRAGMENT);
        self::assertResponseStatusCodeSame(404);
    }

    public function testABoardTheUserMayNotReadIsDenied(): void
    {
        $this->login($this->user('stranger@example.com'));
        $this->client->request('GET', $this->cardsPath(0), server: self::FRAGMENT);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', self::BASE . '/board/missing/column/x/cards', server: self::FRAGMENT);
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheLegacyQueryHasNoColumnCards(): void
    {
        $this->boot(['board' => ['cards' => ['query' => 'legacy', 'progressive' => true, 'first_batch' => 2, 'batch_size' => 2]]]);
        $this->login($this->owner);
        $crawler = $this->client->request('GET', $this->boardUrl());
        self::assertSame(['Card 1', 'Card 2', 'Card 3', 'Card 4', 'Card 5'], $this->titles($this->section($crawler, 0)));
        self::assertCount(0, $crawler->filter('[data-testid="nowo-task-column-more"]'));
        $this->client->request('GET', $this->cardsPath(0), server: self::FRAGMENT);
        self::assertResponseStatusCodeSame(404);
    }

    public function testADropAtTheEndLandsLastAfterTheHiddenSubtasks(): void
    {
        $this->boot(['move' => ['enabled' => true], 'board' => ['top_level_only' => true]]);
        $tasks  = $this->em->getRepository(Task::class)->findBy(['title' => ['Card 1', 'Card 5']]);
        $parent = $tasks[0]->getTitle() === 'Card 1' ? $tasks[0] : $tasks[1];
        $this->task($this->board, 'Hidden subtask', 0, $parent, 9);
        $alone = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Alone']);
        self::assertInstanceOf(Task::class, $alone);
        $this->login($this->owner);

        // The page knows five cards in the column; the subtask has no card.
        $this->client->xmlHttpRequest('POST', self::BASE . '/task/' . $alone->getId() . '/move', [
            'columnId'  => $this->column($this->board, 0)->getId(),
            'placement' => 'end',
            'position'  => 5,
            '_token'    => PredictableCsrfTokenManager::value('task_board_task_move'),
        ]);
        self::assertTrue($this->client->getResponse()->isSuccessful() || $this->client->getResponse()->isRedirection(), substr((string) $this->client->getResponse()->getContent(), 0, 3000));

        $this->em->clear();
        $order = $this->em->getRepository(Task::class)->findBy(['column' => $this->column($this->board, 0)], ['position' => 'ASC']);
        self::assertSame('Alone', $order[array_key_last($order)]->getTitle(), 'last of the column, subtasks included');
        $crawler = $this->client->request('GET', $this->boardUrl());
        self::assertSame(['Card 1', 'Card 2', 'Card 3', 'Card 4', 'Card 5', 'Alone'], $this->titles($this->section($crawler, 0)));
    }

    public function testACreateComesBackToTheBoardAtTheNewCard(): void
    {
        $this->login($this->owner);
        $board = self::BASE . '/board/' . $this->board->getId();
        $this->client->request('POST', $board . '/create?inline=1&_target_path=' . rawurlencode($board . '?view=board'), ['task_form' => [
            'title'    => "First\nSecond",
            'columnId' => $this->column($this->board, 0)->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        $second = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Second']);
        self::assertInstanceOf(Task::class, $second);
        self::assertResponseRedirects($board . '?view=board#nowo-task-card-' . $second->getId());

        // The dialog (no target): the board too.
        $this->client->request('POST', $board . '/create', ['task_form' => [
            'title'    => 'Third',
            'priority' => 'normal',
            'columnId' => $this->column($this->board, 0)->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        $third = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Third']);
        self::assertInstanceOf(Task::class, $third);
        self::assertResponseRedirects($board . '#nowo-task-card-' . $third->getId());

        // Another page (the list) and a refused create: as before.
        $list = self::BASE . '/board/' . $this->board->getId() . '/list';
        $this->client->request('POST', $board . '/create?inline=1&_target_path=' . rawurlencode($list), ['task_form' => [
            'title'    => 'Fourth',
            'columnId' => $this->column($this->board, 0)->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        self::assertResponseRedirects($list);
        $this->client->request('POST', $board . '/create?inline=1&_target_path=' . rawurlencode($board), ['task_form' => [
            'title'    => '',
            'columnId' => $this->column($this->board, 0)->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        self::assertResponseRedirects($board);
    }

    public function testASubtaskWithoutACardHasNoFragment(): void
    {
        $this->boot(['board' => ['top_level_only' => true, 'cards' => ['progressive' => true]]]);
        $parent = $this->em->getRepository(Task::class)->findOneBy(['title' => 'Alone']);
        self::assertInstanceOf(Task::class, $parent);
        $this->login($this->owner);
        $board = self::BASE . '/board/' . $this->board->getId();
        $this->client->request('POST', $board . '/create', ['task_form' => [
            'title'    => 'Child',
            'priority' => 'normal',
            'columnId' => $this->column($this->board, 1)->getId(),
            'parentId' => $parent->getId(),
            '_token'   => PredictableCsrfTokenManager::value('task_form'),
        ]]);
        self::assertResponseRedirects($board);
        self::assertInstanceOf(Task::class, $this->em->getRepository(Task::class)->findOneBy(['title' => 'Child']));
    }

    private function boardUrl(): string
    {
        return self::BASE . '/board/' . $this->board->getId() . '?view=board';
    }

    private function cardsPath(int $column): string
    {
        return self::BASE . '/board/' . $this->board->getId() . '/column/' . $this->column($this->board, $column)->getId() . '/cards';
    }

    private function column(TaskBoard $board, int $index): BoardColumn
    {
        $board  = $this->em->find(TaskBoard::class, $board->getId()) ?? $board;
        $column = $board->getColumns()->get($index);
        self::assertInstanceOf(BoardColumn::class, $column);

        return $column;
    }

    private function section(Crawler $crawler, int $column): Crawler
    {
        return $crawler->filter('section[data-column-id="' . $this->column($this->board, $column)->getId() . '"]');
    }

    /** @return list<string> */
    private function titles(Crawler $scope): array
    {
        return array_map(trim(...), $scope->filter('[data-nowo-task-board-target="task"] .nowo-task-board__task-title')->each(static fn (Crawler $title): string => $title->text()));
    }

    /** @param array<string, mixed> $config */
    private function boot(array $config): void
    {
        self::ensureKernelShutdown();
        self::$taskBoardConfig = $config;
        $this->setUp();
    }
}
