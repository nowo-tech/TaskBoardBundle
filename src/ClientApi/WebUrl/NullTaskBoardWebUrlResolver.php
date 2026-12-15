<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\WebUrl;

use Nowo\TaskBoardBundle\ClientApi\Contract\TaskBoardWebUrlResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskBoardWebUrlTarget;

/**
 * Since 3.20.0: the default resolver — no URL of the application's own; the bundle then links its board and task pages.
 */
final class NullTaskBoardWebUrlResolver implements TaskBoardWebUrlResolverInterface
{
    /**
     * No URL.
     *
     * @param TaskBoardWebUrlTarget $target Ignored
     *
     * @return string|null Always null
     */
    public function urlFor(TaskBoardWebUrlTarget $target): ?string
    {
        return null;
    }
}
