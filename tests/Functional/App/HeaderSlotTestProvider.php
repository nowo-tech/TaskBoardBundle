<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Nowo\UiKitBundle\HeaderSlot\HeaderActionsProviderInterface;
use Nowo\UiKitBundle\View\Action;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;

/**
 * Since 3.20.0: a host's header actions (UiKit 2.84 header slot) — a safe "Share in chat" and an unsafe `javascript:`
 * one for every subject a test enables; the calls (subject type, id, viewer) are recorded.
 */
final class HeaderSlotTestProvider implements HeaderActionsProviderInterface
{
    /** @var list<string> subject types answered */
    public static array $subjects = [];

    /** @var list<array{0: string, 1: string, 2: string|null}> */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$subjects = [];
        self::$calls    = [];
    }

    public function actions(string $subjectType, string $subjectId, ?UserInterface $viewer): iterable
    {
        self::$calls[] = [$subjectType, $subjectId, $viewer?->getUserIdentifier()];
        if (!in_array($subjectType, self::$subjects, true)) {
            return [];
        }

        return [
            new Action(label: 'Share in chat', href: '/chat/share/' . $subjectType . '/' . $subjectId, attributes: ['data-testid' => 'host-share']),
            new Action(label: 'Bad', href: 'javascript:alert(1)', attributes: ['data-testid' => 'host-bad']),
        ];
    }
}
