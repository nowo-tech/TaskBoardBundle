<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Diagnostics;

use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;

/**
 * Since 3.28.0 (ClickUp P0, diagnostic capture): what a provider adapter hands over of each decoded answer while a
 * diagnostic run reads (it travels on {@see ProviderCredential::$capture}, so it lives for that run only). An adapter
 * passes the request path without the base URL and the query; never a header, never the token.
 */
interface ResponseCaptureInterface
{
    /**
     * @param string $path the API path without the base URL (e.g. `task/86a1x1/comment`)
     * @param array<string, mixed> $query the query of the request (only its keys are kept)
     * @param array<mixed> $data the decoded JSON answer
     */
    public function observe(string $path, array $query, array $data): void;
}
