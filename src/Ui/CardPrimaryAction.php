<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Ui;

use Nowo\UiKitBundle\View\Action;

use function is_string;

/**
 * Since 3.20.0 (Beacon CARD-PRIMARY, D-20261215-10): a list's primary action (New board) is shown in the page actions
 * AND at the top right of the list's card, as the same action — same gate, label, icon and on-demand dialog. Only the
 * test id of the card's copy differs: `<testid>-card`.
 *
 * Stopgap until UiKit ships the shared contract (`View\Action` card-primary flag rendered by `ListPage` itself): then
 * the page's action is flagged instead, this copy and `manage/_board_list_card_header.html.twig`'s primary slot go.
 *
 * @internal
 */
final class CardPrimaryAction
{
    /** Appended to the page action's `data-testid` on the card's copy. */
    public const TESTID_SUFFIX = '-card';

    /**
     * The card's copy of a page action: every argument kept, the test id suffixed.
     */
    public static function copyOf(Action $action): Action
    {
        $attributes = $action->attributes;
        if (is_string($attributes['data-testid'] ?? null)) {
            $attributes['data-testid'] .= self::TESTID_SUFFIX;
        }

        return new Action(
            kind: $action->kind,
            label: $action->label,
            href: $action->href,
            route: $action->route,
            params: $action->params,
            method: $action->method,
            csrfToken: $action->csrfToken,
            confirm: $action->confirm,
            icon: $action->icon,
            variant: $action->variant,
            attributes: $attributes,
            form: $action->form,
            csrfField: $action->csrfField,
            modalId: $action->modalId,
            disabled: $action->disabled,
            visible: $action->visible,
            display: $action->display,
            confirmScope: $action->confirmScope,
            fallbackHref: $action->fallbackHref,
            dialogId: $action->dialogId,
            title: $action->title,
        );
    }
}
