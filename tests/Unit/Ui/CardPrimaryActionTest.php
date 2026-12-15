<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Ui;

use Nowo\TaskBoardBundle\Ui\CardPrimaryAction;
use Nowo\UiKitBundle\View\Action;
use PHPUnit\Framework\TestCase;

/**
 * Since 3.20.0 (Beacon CARD-PRIMARY): the card's copy of a page action is the same action, only its test id suffixed.
 */
final class CardPrimaryActionTest extends TestCase
{
    public function testTheCopyKeepsEverythingButSuffixesTheTestId(): void
    {
        $page = new Action(kind: 'create', label: 'New board', icon: 'plus', variant: 'primary', attributes: ['data-testid' => 'nowo-task-board-new', 'aria-haspopup' => 'dialog'], dialogId: 'nowo-task-board-create');

        $card = CardPrimaryAction::copyOf($page);

        self::assertNotSame($page, $card);
        self::assertSame(['data-testid' => 'nowo-task-board-new-card', 'aria-haspopup' => 'dialog'], $card->attributes);
        self::assertSame([$page->kind, $page->label, $page->icon, $page->variant, $page->dialogId, $page->method], [$card->kind, $card->label, $card->icon, $card->variant, $card->dialogId, $card->method]);
    }

    public function testWithoutATestIdNothingIsAdded(): void
    {
        $card = CardPrimaryAction::copyOf(new Action(kind: 'create', label: 'New', href: '/new', attributes: ['class' => 'x']));

        self::assertSame(['class' => 'x'], $card->attributes);
        self::assertSame('/new', $card->href);
    }
}
