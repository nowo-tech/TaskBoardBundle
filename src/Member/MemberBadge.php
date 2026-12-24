<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Member;

use InvalidArgumentException;

use function is_string;
use function mb_strlen;
use function preg_match;
use function trim;

/**
 * Since 2.18.0 (Beacon spec 234): a pill the host shows next to a member's name (e.g. "Agent" for a service account), as
 * {@see MemberBadgeProviderInterface} gives it. Plain text only: the templates print `label` and `title` escaped, so a
 * host never hands the bundle HTML. `variant` is an allow-list ({@see MemberBadgeVariant}).
 *
 * Refused (`InvalidArgumentException`): an empty label, a label over {@see self::LABEL_MAX} or a title over
 * {@see self::TITLE_MAX} characters, invalid UTF-8, control or format characters, an unknown variant.
 *
 * Since 3.25.0 (Beacon spec 234): an optional `icon`, a Tabler icon name (`robot`, `shield-check`: lower-case letters,
 * digits and single hyphens, at most {@see self::ICON_MAX} characters), drawn before the label through the UiKit icon set
 * like the bundle's own icons; anything else is refused. {@see self::toArray()} is the badge in JSON payloads.
 */
final readonly class MemberBadge
{
    public const LABEL_MAX = 40;
    public const TITLE_MAX = 120;

    /** Since 3.25.0. */
    public const ICON_MAX = 64;

    public string $label;
    public MemberBadgeVariant $variant;
    public ?string $title;

    /** Since 3.25.0: a Tabler icon name, or null. */
    public ?string $icon;

    public function __construct(string $label, MemberBadgeVariant|string $variant = MemberBadgeVariant::Neutral, ?string $title = null, ?string $icon = null)
    {
        $label = trim($label);
        if (!$this->isPlain($label) || $label === '' || mb_strlen($label) > self::LABEL_MAX) {
            throw new InvalidArgumentException('A member badge label is plain text of 1 to 40 characters.');
        }
        $resolved = is_string($variant) ? MemberBadgeVariant::tryFrom($variant) : $variant;
        if (!$resolved instanceof MemberBadgeVariant) {
            throw new InvalidArgumentException('A member badge variant is one of neutral, info, success, warning, agent.');
        }
        $title = $title === null ? null : trim($title);
        if ($title !== null && (!$this->isPlain($title) || mb_strlen($title) > self::TITLE_MAX)) {
            throw new InvalidArgumentException('A member badge title is plain text of at most 120 characters.');
        }
        if ($icon !== null && (mb_strlen($icon) > self::ICON_MAX || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $icon) !== 1)) {
            throw new InvalidArgumentException('A member badge icon is a Tabler icon name (lower-case letters, digits and hyphens, at most 64 characters).');
        }
        $this->label   = $label;
        $this->variant = $resolved;
        $this->title   = $title === '' ? null : $title;
        $this->icon    = $icon;
    }

    /**
     * Since 3.25.0: the badge in a JSON payload (the mention candidates of the comment box, the client API's people).
     *
     * @return array{label: string, variant: string, title: string|null, icon: string|null}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'variant' => $this->variant->value, 'title' => $this->title, 'icon' => $this->icon];
    }

    /** Valid UTF-8 without control or format characters. */
    private function isPlain(string $text): bool
    {
        return preg_match('/^[^\p{Cc}\p{Cf}\p{Zl}\p{Zp}]*$/u', $text) === 1;
    }
}
