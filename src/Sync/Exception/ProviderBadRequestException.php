<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Exception;

/**
 * Since 3.31.0 (ClickUp complete import, Q-CK-10): the provider answered 400. It is still an
 * {@see ProviderErrorCode::InvalidResponse} (as before 3.31.0, so every existing catch keeps its meaning); a caller that
 * must tell "this feature is off for the workspace" apart (ClickUp API v3) catches this class.
 *
 * Audit ZQU-M1: only a bounded provider error code is read from the body (ClickUp's `ECODE`, `[A-Za-z0-9_]{1,64}`, from
 * the first 4 KiB); the body itself is never kept, logged or returned.
 */
final class ProviderBadRequestException extends ProviderException
{
    public function __construct(public readonly ?string $providerCode = null)
    {
        parent::__construct(ProviderErrorCode::InvalidResponse);
    }
}
