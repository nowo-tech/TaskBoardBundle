<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Twig;

use Nowo\TaskBoardBundle\Support\MemberLabelPrivacy;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\Sync\People\SyncUser;
use Nowo\TaskBoardBundle\TaskBoardBundle;
use Nowo\TaskBoardBundle\User\TaskBoardUserLocator;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\UserRef;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

use function is_object;
use function is_string;
use function mb_strtolower;
use function method_exists;
use function preg_match;
use function trim;

/**
 * Since 3.34.0 (owner decision 2026-12-28: a co-member's e-mail is shown only to that member):
 *
 * - `nowo_task_board_own_email(user)`: the viewer's own e-mail when `user` is the signed-in person (a reference with
 *   `database.user_reference: id` is resolved first), else null; the `member_label` macro prints it only then;
 * - `label|nowo_task_board_safe_label(user = null)`: render-time masking of a stored name (history member values,
 *   author / creator / answerer snapshots). An e-mail-shaped label renders as the current {@see UserLabel::display()}
 *   of its user — `user` is the row's user (an object), its id, or a history context (`assignee user:<id>`) — else as
 *   `task_board.task.unnamed_member`. The viewer's own e-mail is still shown to that viewer. Any other label is
 *   unchanged.
 *
 * Stateless: the viewer is read from the token storage on every call (FrankenPHP worker mode).
 */
final class TaskMemberPrivacyTwigExtension extends AbstractExtension
{
    /** An e-mail-shaped value, as the stored labels before 3.34.0 could hold ({@see MemberLabelPrivacy}). */
    public const EMAIL_PATTERN = MemberLabelPrivacy::EMAIL_PATTERN;

    public function __construct(
        private readonly ?TokenStorageInterface $tokenStorage = null,
        private readonly ?TaskBoardUserLocator $locator = null,
        private readonly ?TaskBoardUsers $users = null,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('nowo_task_board_own_email', $this->ownEmail(...))];
    }

    public function getFilters(): array
    {
        return [new TwigFilter('nowo_task_board_safe_label', $this->safeLabel(...))];
    }

    public static function isEmailShaped(?string $value): bool
    {
        return MemberLabelPrivacy::isEmailShaped($value);
    }

    /** The viewer's e-mail when `$user` is the viewer; null for anybody else, and without a signed-in person. */
    public function ownEmail(?object $user): ?string
    {
        $viewer = $this->viewer();
        if ($user === null || $viewer === null) {
            return null;
        }
        $user = $this->users?->resolve($user) ?? $user;

        return SyncUser::same($viewer, $user) ? self::emailOf($viewer) : null;
    }

    /**
     * @param int|object|string|null $user the row's user, its id, or a history context (`… user:<id>`)
     */
    public function safeLabel(?string $label, object|string|int|null $user = null): ?string
    {
        if (!self::isEmailShaped($label)) {
            return $label;
        }
        $own = $this->viewerEmail();
        if ($own !== null && mb_strtolower(trim((string) $label)) === mb_strtolower($own)) {
            return $label;
        }
        $found = $this->userOf($user);

        return $found !== null ? UserLabel::display($found) : $this->unnamed();
    }

    private function userOf(object|string|int|null $user): ?object
    {
        if (is_object($user)) {
            return $this->users?->resolve($user) ?? $user;
        }
        $id = $user === null ? '' : (string) $user;
        if (preg_match('/(?:^|\s)user:(\S+)$/', $id, $match) === 1) {
            $id = $match[1];
        }
        if ($id === '' || !UserRef::isValid($id)) {
            return null;
        }

        return $this->locator?->find(UserRef::ofId($id));
    }

    private function viewer(): ?object
    {
        $user = $this->tokenStorage?->getToken()?->getUser();

        return is_object($user) ? $user : null;
    }

    private function viewerEmail(): ?string
    {
        $viewer = $this->viewer();

        return $viewer === null ? null : self::emailOf($viewer);
    }

    private static function emailOf(object $user): ?string
    {
        $email = method_exists($user, 'getEmail') ? $user->getEmail() : ($user->email ?? null);

        return is_string($email) && trim($email) !== '' ? trim($email) : null;
    }

    private function unnamed(): string
    {
        return $this->translator?->trans('task_board.task.unnamed_member', [], TaskBoardBundle::TRANSLATION_DOMAIN) ?? 'Unnamed member';
    }
}
