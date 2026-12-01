<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi\Model;

use DateTimeImmutable;
use SensitiveParameter;

/**
 * Since 3.10.0 (client API v1, contract C-5): a signed GET URL of a task's file and what the client shows of it.
 */
final readonly class TaskClientFileUrl
{
    public function __construct(
        #[SensitiveParameter]
        public string $url,
        public DateTimeImmutable $expiresAt,
        public string $name,
        public int $size,
        public string $mime,
    ) {
    }
}
