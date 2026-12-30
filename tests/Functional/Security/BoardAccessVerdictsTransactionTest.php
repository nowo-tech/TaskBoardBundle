<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Security;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Event\BoardAccessCheckEvent;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Since 3.35.0: a board verdict decided inside a transaction does not outlive it. The host keeps its grants in its own
 * entity manager (here: the grant is the row of one more user) and its listener reads them.
 */
final class BoardAccessVerdictsTransactionTest extends FunctionalTestCase
{
    private const GRANT = 'grant@example.com';

    private EntityManagerInterface $host;

    private TaskBoardResourceAccessChecker $access;

    private AppUser $guest;

    private TaskBoard $board;

    private int $asked = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->board = $this->board();
        $this->guest = $this->user('guest@example.com');
        $container   = self::getContainer();
        $host        = $container->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $host);
        $this->host = $host;
        $access     = $container->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $access);
        $this->access = $access;
        $dispatcher   = $container->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(TaskBoardEvents::BOARD_ACCESS_CHECK, function (BoardAccessCheckEvent $event): void {
            ++$this->asked;
            $this->host->getRepository(AppUser::class)->count(['email' => self::GRANT]) > 0 ? $event->grant() : $event->deny();
        });
        $stack = $container->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        $stack->push(new Request());
    }

    public function testAGrantRolledBackIsRefused(): void
    {
        self::assertFalse($this->mayView());

        $this->host->beginTransaction();
        $this->host->persist(new AppUser(self::GRANT));
        $this->host->flush();
        self::assertTrue($this->mayView(), 'the transaction sees its own grant');
        $this->host->rollback();

        self::assertFalse($this->mayView());
    }

    public function testAWithdrawalRolledBackIsAllowed(): void
    {
        $grant = new AppUser(self::GRANT);
        $this->host->persist($grant);
        $this->host->flush();
        self::assertTrue($this->mayView());

        $this->host->beginTransaction();
        $this->host->remove($grant);
        $this->host->flush();
        self::assertFalse($this->mayView());
        $this->host->rollback();

        self::assertTrue($this->mayView());
    }

    public function testACommittedGrantIsAllowedAndKept(): void
    {
        self::assertFalse($this->mayView());
        $this->host->beginTransaction();
        $this->host->persist(new AppUser(self::GRANT));
        $this->host->flush();
        $this->host->commit();

        self::assertTrue($this->mayView());
        $asked = $this->asked;
        self::assertTrue($this->mayView());
        self::assertSame($asked, $this->asked);
    }

    public function testAVerdictFromBeforeTheTransactionAnswersAfterIt(): void
    {
        self::assertFalse($this->mayView());
        self::assertFalse($this->mayView());
        self::assertSame(1, $this->asked);

        $this->host->beginTransaction();
        self::assertFalse($this->mayView());
        self::assertFalse($this->mayView());
        self::assertSame(3, $this->asked, 'asked every time inside');
        $this->host->commit();

        self::assertFalse($this->mayView());
        self::assertSame(3, $this->asked);
    }

    private function mayView(): bool
    {
        return $this->access->canViewBoard($this->guest, $this->board);
    }
}
