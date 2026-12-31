<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\View;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatarResolverInterface;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatars;
use Nowo\TaskBoardBundle\DependencyInjection\Compiler\BoardCardTemplateOverridesPass;
use Nowo\TaskBoardBundle\Dto\BoardCardCursor;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\Team;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Enum\TaskPriority;
use Nowo\TaskBoardBundle\Member\MemberCard;
use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskBoardTeamMembershipResolverInterface;
use Nowo\TaskBoardBundle\Support\TaskTree;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TaskBoardBundle\View\BoardCardMemberView;
use Nowo\TaskBoardBundle\View\BoardCardView;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function base64_encode;
use function restore_error_handler;
use function rtrim;
use function set_error_handler;
use function str_repeat;
use function strtr;

use const E_USER_DEPRECATED;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): the read-model card, its member, the cursor token, and the paths that take a card
 * instead of a task (avatars, subtask tree, participants).
 */
final class BoardCardViewTest extends TestCase
{
    public function testTheCardAnswersAsATask(): void
    {
        $member = new BoardCardMemberView('m1', 't1', 'u2', TaskMemberRole::Watcher, new MemberCard('u2', 'Bob', '/b.png'));
        $card   = $this->card()->withMembers([$member]);

        self::assertSame(3, $card->getPosition());
        self::assertEquals(new DateTimeImmutable('2026-12-02'), $card->getCompletedAt());
        self::assertNull($card->getArchivedAt());
        self::assertFalse($card->isTrashed());
        self::assertSame('#112233', $card->getColor());
        self::assertSame(45, $card->getEstimatedMinutes());
        self::assertSame('m1', $member->getId());
        self::assertSame('Bob', $member->getUser()->displayName);
        self::assertSame(TaskMemberRole::Watcher, $member->getMemberRole());

        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);
        try {
            self::assertNull($card->getDescription());
        } finally {
            restore_error_handler();
        }
        self::assertStringContainsString('Since nowo-tech/task-board-bundle 3.34', $deprecations[0] ?? '');
    }

    public function testTheCursorTokenRoundTripsAndRejectsJunk(): void
    {
        $cursor = BoardCardCursor::after($this->card());
        $back   = BoardCardCursor::fromToken($cursor->toToken());
        self::assertEquals($cursor, $back);

        $token = static fn (string $json): string => rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        self::assertNull(BoardCardCursor::fromToken(''));
        self::assertNull(BoardCardCursor::fromToken(str_repeat('a', 513)));
        self::assertNull(BoardCardCursor::fromToken('***'));
        self::assertNull(BoardCardCursor::fromToken($token('{"p":')));
        self::assertNull(BoardCardCursor::fromToken($token('{"p":1,"c":"2026-01-01 00:00:00.000000","i":""}')));
        self::assertNull(BoardCardCursor::fromToken($token('{"p":1,"c":"yesterday","i":"x"}')));
        // Audit ZRO-L1: a position outside the 32-bit column and a year the databases cannot compare are refused too.
        self::assertNull(BoardCardCursor::fromToken($token('{"p":2147483648,"c":"2026-01-01 00:00:00.000000","i":"x"}')));
        self::assertNull(BoardCardCursor::fromToken($token('{"p":-2147483649,"c":"2026-01-01 00:00:00.000000","i":"x"}')));
        self::assertNull(BoardCardCursor::fromToken($token('{"p":0,"c":"0999-12-31 23:59:59.999999","i":"x"}')));
        self::assertNull(BoardCardCursor::fromToken($token('{"p":0,"c":"0000-01-01 00:00:00.000000","i":"x"}')));
        self::assertNull(BoardCardCursor::fromToken($token('{"p":0,"c":"10000-01-01 00:00:00.000000","i":"x"}')));
        self::assertInstanceOf(BoardCardCursor::class, BoardCardCursor::fromToken($token('{"p":2147483647,"c":"1000-01-01 00:00:00.000000","i":"x"}')));
        self::assertInstanceOf(BoardCardCursor::class, BoardCardCursor::fromToken($token('{"p":-2147483648,"c":"9999-12-31 23:59:59.999999","i":"x"}')));
    }

    public function testACardIsNotNodeOfATreeOfEntities(): void
    {
        self::assertSame(0, TaskTree::fromTasks([])->progress($this->card())->total);
    }

    public function testAvatarsUseTheUrlTheCardAlreadyHolds(): void
    {
        $resolver = $this->createMock(TaskMemberAvatarResolverInterface::class);
        $resolver->expects(self::never())->method(self::anything());
        $avatars = new TaskMemberAvatars($resolver);
        $avatars->prime([new MemberCard('u1', 'Ana', '/a.png')]);

        self::assertSame('/a.png', $avatars->urlOf(new MemberCard('u1', 'Ana', '/a.png')));
    }

    public function testTheCompilerPassNeedsTheBundleParameters(): void
    {
        $container = new ContainerBuilder();
        (new BoardCardTemplateOverridesPass())->process($container);

        self::assertFalse($container->hasParameter('nowo_task_board.board.cards.model_resolved'));
    }

    /** Audit ZRO (info): every override the pass looks for is a container resource, so adding one resolves `auto` again. */
    public function testTheCompilerPassTracksTheOverridesItLooksFor(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', '/host');
        $container->setParameter('nowo_task_board.board.cards.model_resolved', 'auto');
        $container->setParameter('nowo_task_board.board.cards.menu_resolved', 'auto');
        (new BoardCardTemplateOverridesPass())->process($container);

        $tracked = [];
        foreach ($container->getResources() as $resource) {
            if ($resource instanceof FileExistenceResource) {
                $tracked[] = $resource->getResource();
            }
        }
        self::assertContains('/host/templates/bundles/NowoTaskBoardBundle/manage/_task_card.html.twig', $tracked);
        self::assertContains('/host/templates/bundles/NowoTaskBoardBundle/manage/board.html.twig', $tracked);
        // Since 3.35.0 also the two picker dialogs (board.views.pickers auto).
        self::assertCount(8, $tracked, 'the model, menu and picker templates, once each');
        self::assertSame('view', $container->getParameter('nowo_task_board.board.cards.model_resolved'));
        self::assertSame('shared', $container->getParameter('nowo_task_board.board.cards.menu_resolved'));
    }

    public function testParticipantsOfACardAreMatchedById(): void
    {
        $teams = $this->createMock(TeamMemberRepositoryInterface::class);
        $teams->method('findByUserId')->willReturn([]);
        $resolver = $this->createMock(TaskBoardTeamMembershipResolverInterface::class);
        $resolver->method('resolveTeamIds')->willReturn([]);
        $checker = new TaskBoardResourceAccessChecker($teams, $resolver);
        $card    = $this->card()->withMembers([new BoardCardMemberView('m1', 't1', '2', TaskMemberRole::Assignee, new MemberCard('2', 'Bob'))]);

        self::assertTrue($checker->canViewTask(new TestUser('2', 'bob@example.com'), $card), 'a member');
        self::assertTrue($checker->canViewTask(new TestUser('7', 'creator@example.com'), $card), 'the creator');
        self::assertFalse($checker->canViewTask(new TestUser('8', 'other@example.com'), $card));
        self::assertFalse($checker->canViewTask(new stdClass(), $card), 'a user without id');
    }

    private function card(): BoardCardView
    {
        $board = new TaskBoard('Board', 'board', new TestUser('1', 'owner@example.com'), team: new Team('Elsewhere'));

        return new BoardCardView(
            id: 't1',
            board: $board,
            title: 'Card',
            column: null,
            parentId: null,
            position: 3,
            createdAt: new DateTimeImmutable('2026-12-01 10:00:00.123456'),
            updatedAt: new DateTimeImmutable('2026-12-01 11:00:00'),
            completedAt: new DateTimeImmutable('2026-12-02'),
            archivedAt: null,
            priority: TaskPriority::High,
            color: '#112233',
            startAt: null,
            dueAt: null,
            estimatedMinutes: 45,
            tags: ['a'],
            number: 4,
            creatorId: '7',
            creatorName: 'Cleo',
        );
    }
}
