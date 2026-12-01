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
 * description, slug). The dialog posts the digest of the board it showed (`baseDigest`); a save whose board no longer has
 * those values (someone else saved the settings meanwhile) is refused instead of overwriting them. Stateless.
 */
final class BoardSettingsDigest
{
    public static function of(TaskBoard $board): string
    {
        return self::ofValues($board->getName(), $board->getIcon(), $board->getDescription(), $board->getSlug());
    }

    /** The digest of committed values read without the entity (a locking read of the row). */
    public static function ofValues(string $name, ?string $icon, ?string $description, string $slug): string
    {
        return hash('sha256', json_encode([$name, $icon, $description, $slug], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
