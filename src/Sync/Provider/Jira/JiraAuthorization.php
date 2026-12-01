<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Jira;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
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
 * Only a `basic` credential is taken (any other scheme: `unsupported_credential`); its `site` option must be the origin of
 * an Atlassian Cloud site, `https://<name>.atlassian.net` (anything else: `unsafe_url`, before any request), and its
 * `email` option a valid e-mail address. Pure functions.
 *
 * @internal used by {@see JiraTaskProvider}
 */
final class JiraAuthorization
{
    /** The only sites the adapter calls (the origin, lower case, no path, port or trailing dot). */
    public const SITE_PATTERN = '/^https:\/\/[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.atlassian\.net$/D';

    /**
     * The credential's site origin, e.g. `https://example.atlassian.net` (a trailing slash and upper case are tolerated).
     *
     * @throws ProviderException `unsupported_credential` for another scheme, `unsafe_url` for another address
     */
    public static function site(ProviderCredential $credential): string
    {
        if ($credential->scheme() !== CredentialScheme::Basic) {
            throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
        }
        $site = $credential->options[CredentialScheme::OPTION_SITE] ?? null;
        $site = is_string($site) ? strtolower(trim($site)) : '';
        if (strlen($site) > 1 && str_ends_with($site, '/')) {
            $site = substr($site, 0, -1);
        }
        if (preg_match(self::SITE_PATTERN, $site) !== 1) {
            throw new ProviderException(ProviderErrorCode::UnsafeUrl);
        }

        return $site;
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
     * `Basic base64(<email>:<token>)`.
     *
     * @throws ProviderException `unsupported_credential` for another scheme, a missing e-mail or a token that cannot be
     *                           sent; `unsafe_url` for a site that is not an Atlassian Cloud site
     */
    public static function header(ProviderCredential $credential): string
    {
        self::site($credential);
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
