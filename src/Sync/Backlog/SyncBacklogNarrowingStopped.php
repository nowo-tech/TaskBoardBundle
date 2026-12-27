<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Backlog;

use RuntimeException;

/**
 * Since 3.31.0 (audit ZQU-v-L3): a narrowing reached its request cap or the deadline. Never leaves the drainer.
 *
 * @internal
 */
final class SyncBacklogNarrowingStopped extends RuntimeException
{
}
