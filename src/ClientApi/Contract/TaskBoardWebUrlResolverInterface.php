<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\Contract;

use Nowo\TaskBoardBundle\ClientApi\Model\TaskBoardWebUrlTarget;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\NullTaskBoardWebUrlResolver;

/**
 * Since 3.20.0 (Beacon Desktop, "Open in the browser"): the absolute web URL of a board or a task in the application's web
 * UI, returned by the client API v1 as `webUrl` (a comment's is its task's URL plus the comment anchor). The pages belong
 * to the application, so it builds the URL (Beacon: its tasks module for that board or task). Set it with
 * `client_api.web_url_resolver` (a service id); the default, {@see NullTaskBoardWebUrlResolver},
 * answers null and the bundle then links its own board and task pages.
 *
 * - The bundle asks only for a board or a task the reader may open in the web UI; the page must still check access when
 *   it is opened.
 * - Only an absolute `https:` URL with an ASCII host, no user info and no `%` in the host is kept; anything else, or an
 *   exception (logged by class name only), gives null.
 * - Called once per item of a response: build the URL from the target (a router call), never with a query. Keep no
 *   per-request state (FrankenPHP worker mode).
 */
interface TaskBoardWebUrlResolverInterface
{
    /**
     * The absolute URL of the target in the application's web UI.
     *
     * @param TaskBoardWebUrlTarget $target The board or task, and the reader
     *
     * @return string|null The URL; null for none
     */
    public function urlFor(TaskBoardWebUrlTarget $target): ?string;
}
