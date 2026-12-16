<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Nowo\TaskBoardBundle\Entity\TaskBoard;

use function hash;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * Since 3.11.0 (REQ-RUNTIME-003 rule 4): a digest of the board fields the settings dialog writes (name, icon,
 * description, slug and, since 3.14.0, the column width). The dialog posts the digest of the board it showed (`baseDigest`); a save whose board no longer has
 * those values (someone else saved the settings meanwhile) is refused instead of overwriting them. Stateless.
 */
final class BoardSettingsDigest
{
    public static function of(TaskBoard $board): string
    {
        return self::ofValues($board->getName(), $board->getIcon(), $board->getDescription(), $board->getSlug(), $board->getColumnWidth(), $board->isVotesEnabled());
    }

    /** The digest of committed values read without the entity (a locking read of the row). */
    public static function ofValues(string $name, ?string $icon, ?string $description, string $slug, ?string $columnWidth = null, bool $votesEnabled = false): string
    {
        $values = [$name, $icon, $description, $slug];
        // Since 3.14.0: only a board that has a width carries it, so the digest of every other board is the one of 3.13.
        if ($columnWidth !== null) {
            $values[] = $columnWidth;
        }

        // Since 3.21.0: only a board with votes on carries the flag, so the digest of every other board is the one of 3.20.
        if ($votesEnabled) {
            $values[] = 'votes';
        }

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
