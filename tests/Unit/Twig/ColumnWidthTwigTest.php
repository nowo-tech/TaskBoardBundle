<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use Nowo\TaskBoardBundle\View\TaskBoardColumnWidthPreferenceInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use function hash_hmac;
use function substr;

/**
 * Since 3.14.0 (Beacon 2026-12-01): `nowo_task_board_column_width()` and the `board_fit_viewport` / `board_pan` switches.
 */
final class ColumnWidthTwigTest extends TestCase
{
    public function testTheSwitchesDefaultToOffAndFollowTheConfiguration(): void
    {
        $off = (new TaskBoardTwigExtension())->getGlobals()['nowo_task_board_ui'];
        self::assertFalse($off['board_fit_viewport']);
        self::assertFalse($off['board_pan']);
        self::assertFalse($off['board_column_resize']);

        $on = (new TaskBoardTwigExtension(boardFitViewport: true, boardPan: true, boardColumnResize: true))->getGlobals()['nowo_task_board_ui'];
        self::assertTrue($on['board_fit_viewport']);
        self::assertTrue($on['board_pan']);
        self::assertTrue($on['board_column_resize']);
    }

    public function testWithoutAPersonTheBoardsWidthIsPrinted(): void
    {
        $board = new TaskBoard('Sprint', 'sprint', new TestUser('1', 'owner@example.com'));
        self::assertSame(['css' => null, 'user' => null, 'host' => false, 'userKey' => null], (new TaskBoardTwigExtension())->columnWidth($board));

        $board->setColumnWidth('normal');
        self::assertSame('19rem', (new TaskBoardTwigExtension())->columnWidth($board)['css']);
        $board->setColumnWidth('310');
        self::assertSame('310px', (new TaskBoardTwigExtension())->columnWidth($board)['css']);
    }

    public function testThePersonsWidthWinsAndTheKeyIsOpaque(): void
    {
        $user  = new TestUser('u1', 'someone@example.com');
        $board = new TaskBoard('Sprint', 'sprint', $user);
        $board->setColumnWidth('wide');
        $token = new TokenStorage();
        $token->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));

        $none = (new TaskBoardTwigExtension(tokenStorage: $token, userKeySecret: 's3cret'))->columnWidth($board);
        self::assertSame('24rem', $none['css']);
        self::assertNull($none['user']);
        self::assertFalse($none['host']);
        self::assertSame(substr(hash_hmac('sha256', $user->getUserIdentifier(), 's3cret'), 0, 16), $none['userKey']);
        self::assertNotSame($none['userKey'], (new TaskBoardTwigExtension(tokenStorage: $token, userKeySecret: 'other'))->columnWidth($board)['userKey'], 'keyed by the secret');
        self::assertStringNotContainsString('someone', (string) $none['userKey']);

        $port = static fn (?int $width): TaskBoardColumnWidthPreferenceInterface => new class($width) implements TaskBoardColumnWidthPreferenceInterface {
            public function __construct(private readonly ?int $width)
            {
            }

            public function columnWidth(object $user, string $boardId): ?int
            {
                return $this->width;
            }
        };

        $stored = (new TaskBoardTwigExtension(tokenStorage: $token, columnWidthPreference: $port(300)))->columnWidth($board);
        self::assertSame('24rem', $stored['css'], 'the board setting stays apart');
        self::assertSame(300, $stored['user']);
        self::assertTrue($stored['host']);

        self::assertNull((new TaskBoardTwigExtension(tokenStorage: $token, columnWidthPreference: $port(null)))->columnWidth($board)['user']);
        self::assertNull((new TaskBoardTwigExtension(tokenStorage: $token, columnWidthPreference: $port(9000)))->columnWidth($board)['user'], 'out of range is ignored');
    }
}
