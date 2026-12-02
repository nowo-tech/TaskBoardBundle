<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

/**
 * Since 3.14.0 (Beacon 2026-12-02, TB-VIA-ICON): the icon of each write channel shown next to the actor in the history and
 * the comments (`history.channel_icons`). Stateless.
 */
final class ChannelIcons
{
    /** Channel => icon id ("<set>:<name>"). */
    public const DEFAULTS = [
        'web' => 'tabler:browser',
        'app' => 'tabler:device-desktop',
        'api' => 'tabler:api',
        'mcp' => 'tabler:robot',
        'cli' => 'tabler:terminal-2',
    ];

    /** The icon of a channel the map has no icon for. */
    public const GENERIC = 'tabler:circle';

    /** A channel key: lower-case letters, digits and `_`, starting with a letter. */
    public const CHANNEL_PATTERN = '/^[a-z][a-z0-9_]{0,15}$/D';

    /** An icon name: letters, digits and dashes, with an optional `set:` prefix. */
    public const ICON_PATTERN = '/^[a-z0-9-]+(:[a-z0-9-]+)?$/D';
}
