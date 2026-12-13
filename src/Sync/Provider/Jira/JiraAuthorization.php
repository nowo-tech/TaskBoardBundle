<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Jira;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\OAuth\JiraOAuthClient;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;

use function base64_encode;
use function filter_var;
use function hash;
use function is_string;
use function preg_match;
use function str_contains;
use function str_ends_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const FILTER_VALIDATE_EMAIL;

/**
 * Since 3.12.0: what a Jira Cloud credential gives the adapter — the site it may call and the `Authorization` header.
 * A `basic` credential (API token) is taken; its `site` option must be the origin of an Atlassian Cloud site,
 * `https://<name>.atlassian.net` (anything else: `unsafe_url`, before any request), and its `email` option a valid
 * e-mail address. Pure functions.
 *
 * Since 3.18.0 (TB-JIRA-OAUTH) an `oauth` credential (an OAuth 2.0 (3LO) access token) is taken too: the same `site`
 * option (the site the host resolved, kept for links, the workspace id and the import scope) plus a `cloud_id` option,
 * the site's cloud id as {@see JiraOAuthClient::resolveSite()} returned it (a UUID;
 * anything else: `unsupported_credential`). Its calls go to {@see self::API_ORIGIN}`/ex/jira/<cloud id>` with
 * `Authorization: Bearer <token>`, never to the site. Any other scheme: `unsupported_credential`.
 *
 * @internal used by {@see JiraTaskProvider}
 */
final class JiraAuthorization
{
    /** The only sites the adapter calls (the origin, lower case, no path, port or trailing dot). */
    public const SITE_PATTERN = '/^https:\/\/[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.atlassian\.net$/D';

    /** Since 3.18.0: the only origin an OAuth credential's calls go to (Atlassian's API gateway; constant). */
    public const API_ORIGIN = 'https://api.atlassian.com';

    /** Since 3.18.0: a Jira Cloud id (a UUID, lower case). */
    public const CLOUD_ID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    /** Since 3.18.0: an OAuth access token the adapter sends (printable ASCII, no space; Atlassian's are JWTs). */
    private const BEARER_PATTERN = '/^[\x21-\x7e]{1,8192}$/D';

    /**
     * The credential's site origin, e.g. `https://example.atlassian.net` (a trailing slash and upper case are tolerated).
     *
     * @throws ProviderException `unsupported_credential` for another scheme (or, since 3.18.0, an `oauth` credential
     *                           without a valid `cloud_id`), `unsafe_url` for another address
     */
    public static function site(ProviderCredential $credential): string
    {
        $scheme = $credential->scheme();
        if ($scheme !== CredentialScheme::Basic && $scheme !== CredentialScheme::OAuth) {
            throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
        }
        $site = self::normalizeSite($credential->options[CredentialScheme::OPTION_SITE] ?? null);
        if ($site === null) {
            throw new ProviderException(ProviderErrorCode::UnsafeUrl);
        }
        if ($scheme === CredentialScheme::OAuth) {
            self::cloudId($credential);
        }

        return $site;
    }

    /**
     * Since 3.18.0: a site origin as the adapter compares it (lower case, no trailing slash), or null when it is not
     * `https://<name>.atlassian.net`.
     */
    public static function normalizeSite(mixed $site): ?string
    {
        $site = is_string($site) ? strtolower(trim($site)) : '';
        if (strlen($site) > 1 && str_ends_with($site, '/')) {
            $site = substr($site, 0, -1);
        }

        return preg_match(self::SITE_PATTERN, $site) === 1 ? $site : null;
    }

    /**
     * Since 3.18.0: the base URL of the credential's API calls (no trailing slash): the site for `basic`,
     * `https://api.atlassian.com/ex/jira/<cloud id>` for `oauth`.
     *
     * @throws ProviderException as {@see self::site()}
     */
    public static function apiBase(ProviderCredential $credential): string
    {
        $site = self::site($credential);

        return $credential->scheme() === CredentialScheme::OAuth ? self::API_ORIGIN . '/ex/jira/' . self::cloudId($credential) : $site;
    }

    /**
     * Since 3.18.0: the `cloud_id` option of an `oauth` credential, lower case.
     *
     * @throws ProviderException `unsupported_credential` when it is missing or not a UUID
     */
    public static function cloudId(ProviderCredential $credential): string
    {
        $cloudId = $credential->options[CredentialScheme::OPTION_CLOUD_ID] ?? null;
        $cloudId = is_string($cloudId) ? strtolower(trim($cloudId)) : '';
        if (preg_match(self::CLOUD_ID_PATTERN, $cloudId) !== 1) {
            throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
        }

        return $cloudId;
    }

    /** The site's name: `example` for `https://example.atlassian.net` (the adapter's workspace id). */
    public static function siteName(ProviderCredential $credential): string
    {
        $site = self::site($credential);

        return substr($site, strlen('https://'), -strlen('.atlassian.net'));
    }

    /**
     * Since 3.12.0 (audit ZGV-M1): the import scope of the credential's site, `jira:<16 hex of the site's SHA-256>` (21
     * characters): issue ids are only unique within a site.
     */
    public static function importScope(ProviderCredential $credential): string
    {
        return JiraTaskProvider::ID . ':' . substr(hash('sha256', self::site($credential)), 0, 16);
    }

    /**
     * `Basic base64(<email>:<token>)`; since 3.18.0 `Bearer <token>` for an `oauth` credential.
     *
     * @throws ProviderException `unsupported_credential` for another scheme, a missing e-mail or a token that cannot be
     *                           sent; `unsafe_url` for a site that is not an Atlassian Cloud site
     */
    public static function header(ProviderCredential $credential): string
    {
        self::site($credential);
        if ($credential->scheme() === CredentialScheme::OAuth) {
            if (preg_match(self::BEARER_PATTERN, $credential->reveal()) !== 1) {
                throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
            }

            return 'Bearer ' . $credential->reveal();
        }
        $email = $credential->options[CredentialScheme::OPTION_EMAIL] ?? null;
        $email = is_string($email) ? trim($email) : '';
        $token = $credential->reveal();
        if ($email === '' || strlen($email) > 254 || str_contains($email, ':') || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || $token === '' || preg_match('/[\x00-\x20\x7F]/', $token) === 1) {
            throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
        }

        return 'Basic ' . base64_encode($email . ':' . $token);
    }
}
