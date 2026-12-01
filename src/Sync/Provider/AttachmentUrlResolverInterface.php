<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\File\RemoteFileFetcher;

/**
 * Since 3.12.0 (Jira Cloud), optional: a provider whose attachment addresses need the credential (Jira's
 * `/rest/api/3/attachment/content/{id}`). Just before a file is downloaded, the adapter asks the provider — with the
 * credential, to the provider's own API only — for the short-lived download address it hands out (Jira: the redirect to
 * its media host). {@see RemoteFileFetcher} then downloads that address as any other: allow-listed host, no credential.
 */
interface AttachmentUrlResolverInterface
{
    /**
     * The address to download, or null when the provider gives none (the file is counted as refused).
     *
     * @throws ProviderException
     */
    public function resolveAttachmentUrl(ProviderCredential $credential, RemoteAttachment $attachment): ?string;
}
