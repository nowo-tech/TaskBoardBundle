<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\OAuth;

use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;

use function in_array;

/**
 * Since 3.18.0 (TB-JIRA-OAUTH): one Jira Cloud site an OAuth token may call, as Atlassian's
 * `GET /oauth/token/accessible-resources` lists it — the cloud id the API base is built on, the site origin
 * (`https://<name>.atlassian.net`, lower case), its name and the scopes granted on it. Built by {@see JiraOAuthClient}
 * only from Atlassian's answer, never from user input.
 */
final readonly class JiraCloudSite
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public string $cloudId,
        public string $url,
        public string $name,
        public array $scopes,
    ) {
    }

    /** Whether the token was granted this scope on the site. */
    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * The non-secret options of a Jira `oauth` credential for this site, e.g.
     * `$grant->toCredential($ref, $site->credentialOptions())` (the scheme is set by `toCredential()`).
     *
     * @return array<string, string>
     */
    public function credentialOptions(): array
    {
        return [CredentialScheme::OPTION_SITE => $this->url, CredentialScheme::OPTION_CLOUD_ID => $this->cloudId];
    }
}
