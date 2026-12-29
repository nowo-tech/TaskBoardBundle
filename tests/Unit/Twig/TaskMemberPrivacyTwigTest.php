<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Nowo\TaskBoardBundle\Tests\Stub\TestUser;
use Nowo\TaskBoardBundle\Twig\TaskBoardTwigExtension;
use Nowo\TaskBoardBundle\Twig\TaskMemberPrivacyTwigExtension;
use Nowo\TaskBoardBundle\User\TaskBoardUserDirectoryInterface;
use Nowo\TaskBoardBundle\User\TaskBoardUserLocator;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

use function trim;

/**
 * Since 3.34.0 (owner decision 2026-12-28): the member label never prints another person's e-mail (the viewer still reads
 * their own), and nowo_task_board_safe_label masks names stored as an e-mail before 3.34.0.
 */
final class TaskMemberPrivacyTwigTest extends TestCase
{
    private TestUser $viewer;

    private TestUser $other;

    private TokenStorage $tokens;

    protected function setUp(): void
    {
        $this->viewer = new TestUser('1', 'viewer', 'viewer@example.com');
        $this->other  = new TestUser('2', 'other', 'other@example.com');
        $this->tokens = new TokenStorage();
        $this->tokens->setToken(new UsernamePasswordToken($this->viewer, 'main', ['ROLE_USER']));
    }

    public function testTheMemberLabelShowsAnEmailOnlyToItsOwner(): void
    {
        $named              = new stdClass();
        $named->displayName = 'Ada Lovelace';
        $named->email       = 'ada@example.com';

        self::assertSame('task_board.task.unnamed_member', $this->label($this->other));
        self::assertSame('viewer@example.com', $this->label($this->viewer));
        self::assertSame('viewer@example.com', $this->label(new TestUser('1', 'again', 'viewer@example.com')));
        self::assertSame('Ada Lovelace', $this->label($named));
        self::assertSame('task_board.task.unknown_member', $this->label(null));
        // A username or an id is never printed either.
        self::assertSame('task_board.task.unnamed_member', $this->label(new TestUser('9', 'someone')));

        // Signed out: nobody's e-mail.
        $this->tokens->setToken(null);
        self::assertSame('task_board.task.unnamed_member', $this->label($this->viewer));
    }

    public function testAReferenceIsResolvedBeforeTheViewerIsCompared(): void
    {
        $users = new TaskBoardUsers(TaskBoardUsers::ID, $this->directory());

        self::assertSame('viewer@example.com', $this->label(new TaskBoardUserRef('1'), $users));
        self::assertSame('task_board.task.unnamed_member', $this->label(new TaskBoardUserRef('2'), $users));
        // Unknown to the directory: the reference itself, compared by id.
        self::assertSame('task_board.task.unnamed_member', $this->label(new TaskBoardUserRef('7'), $users));
    }

    public function testTheSafeLabelMasksStoredEmails(): void
    {
        $users     = new TaskBoardUsers(TaskBoardUsers::ID, $this->directory());
        $extension = new TaskMemberPrivacyTwigExtension($this->tokens, new TaskBoardUserLocator(TestUser::class, $users), $users, new IdentityTranslator());

        self::assertNull($extension->safeLabel(null));
        self::assertSame('Ana', $extension->safeLabel('Ana'));
        self::assertSame('no mail @ here', $extension->safeLabel('no mail @ here'));
        // The viewer's own e-mail is shown to them (any case).
        self::assertSame('Viewer@Example.com', $extension->safeLabel('Viewer@Example.com'));
        // Another person's: their current name, from the row's user, its id or a history context, else "Unnamed member".
        $named              = new stdClass();
        $named->displayName = 'Bea';
        self::assertSame('Bea', $extension->safeLabel('other@example.com', $named));
        self::assertSame('Ola', $extension->safeLabel('other@example.com', 'assignee user:3'));
        self::assertSame('Ola', $extension->safeLabel('other@example.com', 3));
        self::assertSame('#2', $extension->safeLabel('other@example.com', new TaskBoardUserRef('2')));
        self::assertSame('task_board.task.unnamed_member', $extension->safeLabel('other@example.com', 'assignee user:404'));
        self::assertSame('task_board.task.unnamed_member', $extension->safeLabel('other@example.com', 'assignee'));
        self::assertSame('task_board.task.unnamed_member', $extension->safeLabel('other@example.com', " bad\tid"));
        self::assertSame('task_board.task.unnamed_member', $extension->safeLabel('other@example.com'));
        self::assertTrue(TaskMemberPrivacyTwigExtension::isEmailShaped(' a@b.co '));
        self::assertFalse(TaskMemberPrivacyTwigExtension::isEmailShaped('a@b'));

        // Without a translator, a token storage or a locator: still masked, in English.
        $bare = new TaskMemberPrivacyTwigExtension();
        self::assertSame('Unnamed member', $bare->safeLabel('viewer@example.com', '1'));
        self::assertNull($bare->ownEmail($this->viewer));
    }

    public function testTheFilterRendersInTemplates(): void
    {
        $twig = $this->twig(null, ['t' => "{{ 'other@example.com'|nowo_task_board_safe_label }}|{{ 'Ana'|nowo_task_board_safe_label('x user:2') }}"]);

        self::assertSame('task_board.task.unnamed_member|Ana', $twig->render('t'));
    }

    private function label(?object $user, ?TaskBoardUsers $users = null): string
    {
        $twig = $this->twig($users, ['t' => "{% import '@NowoTaskBoardBundle/manage/_task_member_label.html.twig' as m %}{{ m.member_label(user) }}"]);

        return trim($twig->render('t', ['user' => $user]));
    }

    /**
     * @param array<string, string> $templates
     */
    private function twig(?TaskBoardUsers $users, array $templates): Environment
    {
        $filesystem = new FilesystemLoader();
        $filesystem->addPath(__DIR__ . '/../../../src/Resources/views', 'NowoTaskBoardBundle');
        $twig = new Environment(new ChainLoader([new ArrayLoader($templates), $filesystem]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new IdentityTranslator()));
        $twig->addExtension(new TaskBoardTwigExtension(users: $users));
        $twig->addExtension(new TaskMemberPrivacyTwigExtension($this->tokens, null, $users, new IdentityTranslator()));

        return $twig;
    }

    private function directory(): TaskBoardUserDirectoryInterface
    {
        return new class implements TaskBoardUserDirectoryInterface {
            public function find(string $id): ?object
            {
                return match ($id) {
                    '1' => new TestUser('1', 'viewer', 'viewer@example.com'),
                    '3' => new class {
                        public string $displayName = 'Ola';

                        public function getId(): string
                        {
                            return '3';
                        }
                    },
                    default => null,
                };
            }
        };
    }
}
