<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Sync;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\AttachmentUrlResolverInterface;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Nowo\TaskBoardBundle\Sync\Provider\RemoteAttachment;
use Nowo\TaskBoardBundle\Sync\Testing\InMemoryTaskProvider;

/**
 * Since 3.12.0: the in-memory provider whose attachment addresses need the credential — each file id resolves to an
 * address, to nothing, or to a provider error; every call is recorded in `$calls` (never the credential).
 */
final class ResolvingTaskProvider extends InMemoryTaskProvider implements AttachmentUrlResolverInterface
{
    /** @var array<string, string|ProviderException|null> file id => download address, null or the error */
    public array $resolved = [];

    public function resolveAttachmentUrl(ProviderCredential $credential, RemoteAttachment $attachment): ?string
    {
        $this->calls[] = 'resolveAttachmentUrl:' . $attachment->id;
        $answer        = $this->resolved[$attachment->id] ?? null;
        if ($answer instanceof ProviderException) {
            throw $answer;
        }

        return $answer;
    }
}
