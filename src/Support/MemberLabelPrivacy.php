<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use function preg_match;
use function trim;

/**
 * Since 3.34.0 (owner decision 2026-12-28, audit ZRO-L2): the one rule for the person labels stored before 3.34.0, which
 * could hold an e-mail (author / creator / asker / answerer name snapshots, member history values). Pages mask them at
 * render time (`nowo_task_board_safe_label`, which shows the current name of the user instead); the values the bundle hands
 * out without a viewer — host port / event snapshots, the AuditKit timeline, the API — drop them ({@see self::orNull()}):
 * the person's id, when there is one, stays next to it.
 */
final class MemberLabelPrivacy
{
    /** An e-mail-shaped value. */
    public const EMAIL_PATTERN = '/^[^@\s]+@[^@\s]+\.[^@\s]+$/';

    public static function isEmailShaped(?string $value): bool
    {
        return $value !== null && preg_match(self::EMAIL_PATTERN, trim($value)) === 1;
    }

    /** The label, or null when it is e-mail-shaped. */
    public static function orNull(?string $label): ?string
    {
        return self::isEmailShaped($label) ? null : $label;
    }
}
