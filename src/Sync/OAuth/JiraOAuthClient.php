<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\OAuth;

use DateInterval;
use InvalidArgumentException;
use JsonException;
use Nowo\TaskBoardBundle\Sync\Content\RemoteContentSanitizer;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraAuthorization;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

use function array_slice;
use function array_unique;
use function array_values;
use function ctype_digit;
use function http_build_query;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function parse_url;
use function preg_match;
use function str_contains;
use function strlen;
use function strtolower;
use function trim;

use const JSON_THROW_ON_ERROR;
use const PHP_QUERY_RFC3986;

/**
 * Since 3.18.0 (TB-JIRA-OAUTH): the stateless helper a host calls from **its own** routes to connect Jira Cloud by
 * OAuth 2.0 (3LO, authorization code), on the {@see ClickUpOAuthClient} contract. The bundle has no callback route and
 * stores neither the tokens nor the app's client secret: the host passes the client id / secret of its instance-wide
 * Atlassian app on each call and stores what it gets back, encrypted.
 *
 * - {@see self::authorizationUrl()}: Atlassian's consent URL (constant base, `audience=api.atlassian.com`,
 *   `prompt=consent`, the scopes with `offline_access`, `state` always sent; Atlassian documents no PKCE, so as for
 *   ClickUp the protection is the confidential client plus the single-use {@see OAuthState}).
 * - {@see self::exchange()} / {@see self::refresh()}: POST to the constant token URL with the parameters in the JSON
 *   body (never the query string), no redirects, 10 s, 64 KiB answer cap. Both return an {@see OAuthGrant} with the
 *   access token, its expiry and the refresh token. Atlassian **rotates** refresh tokens: every refresh disables the
 *   one sent and returns a new one, which the host must store in the same write as the access token (see
 *   docs/sync.md, "Refreshing Jira tokens").
 * - {@see self::revoke()}: best effort (Atlassian documents no revoke endpoint; unconfirmed against the live API).
 * - {@see self::accessibleSites()} / {@see self::resolveSite()}: `GET /oauth/token/accessible-resources` — the Jira
 *   sites the token may call; the cloud id of a credential comes from here only, matched on the site the user chose.
 * - {@see self::describe()}: `GET /me` and the accessible sites (the authorising user and the Jira sites).
 *
 * Every request goes to `auth.atlassian.com` or `api.atlassian.com` (constants), never follows a redirect, and is
 * one bounded request (no retry, a 429 fails at once as `oauth_rate_limited`). Exceptions carry a code and the HTTP
 * status, never a response body or a token. No state between calls (FrankenPHP worker-safe with and without kernel
 * reset).
 */
final readonly class JiraOAuthClient
{
    /** Atlassian's consent page (constant, never configuration or input). */
    public const AUTHORIZE_URI = 'https://auth.atlassian.com/authorize';

    /** Atlassian's token endpoint: code exchange and refresh (constant). */
    public const TOKEN_URI = 'https://auth.atlassian.com/oauth/token';

    /** Best-effort revocation (RFC 7009 shape; Atlassian documents none: unconfirmed against the live API). */
    public const REVOKE_URI = 'https://auth.atlassian.com/oauth/revoke';

    /** The sites (cloud ids) a token may call. */
    public const ACCESSIBLE_RESOURCES_URI = JiraAuthorization::API_ORIGIN . '/oauth/token/accessible-resources';

    /** The authorising user (scope `read:me`). */
    public const ME_URI = JiraAuthorization::API_ORIGIN . '/me';

    /** The `audience` of every Atlassian 3LO consent. */
    public const AUDIENCE = 'api.atlassian.com';

    /** The refresh-token scope, always asked for. */
    public const OFFLINE_ACCESS = 'offline_access';

    /**
     * What the adapter reads, read-only: issues, projects, comments, worklogs and attachments (`read:jira-work`),
     * people (`read:jira-user`), boards of the Agile API (`read:board-scope:jira-software`, `read:project:jira`;
     * granular scopes, unconfirmed against the live API), the user (`read:me`) and the refresh token. The Atlassian app
     * must have every one of them.
     */
    public const DEFAULT_SCOPES = ['read:jira-work', 'read:jira-user', 'read:board-scope:jira-software', 'read:project:jira', 'read:me', self::OFFLINE_ACCESS];

    /** Seconds the code exchange, a refresh or a revocation may take (REQ-RUNTIME-001). */
    public const EXCHANGE_TIMEOUT = 10.0;

    /** The largest token answer read (Atlassian tokens are JWTs of a few KiB). */
    public const MAX_EXCHANGE_BYTES = 65_536;

    /** Seconds each `describe()` / `accessibleSites()` call may take (no retry). */
    public const DESCRIBE_TIMEOUT = 5.0;

    /** The largest `describe()` / `accessibleSites()` answer read. */
    public const MAX_DESCRIBE_BYTES = 1_048_576;

    /** The most accessible resources read from one answer. */
    public const MAX_SITES = 200;

    /** The longest token lifetime taken from `expires_in` (one year; Atlassian's access tokens last one hour). */
    public const MAX_EXPIRES_IN = 31_536_000;

    /**
     * Since audit ZID-2: the lifetime assumed when `expires_in` is missing or unusable (Atlassian's one hour), so the
     * host refreshes in time rather than treating the token as never expiring.
     */
    public const DEFAULT_EXPIRES_IN = 3600;

    private const CLIENT_ID_PATTERN = '/^[A-Za-z0-9_-]{1,128}$/D';

    /** An authorization code, an access token or a refresh token: 1-8192 printable ASCII characters (no space). */
    private const OPAQUE_PATTERN = '/^[\x21-\x7e]{1,8192}$/D';

    private const SCOPE_PATTERN = '/^[a-z0-9][a-z0-9:._-]{0,99}$/D';

    private const ACCOUNT_ID_PATTERN = '/^[A-Za-z0-9:_-]{1,128}$/D';

    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * @param HttpClientInterface $client the bundle's own client (never the profiler-traced one: it records bodies)
     *                                    — every call here is a single bounded request, never the sync retry policy
     * @param bool $allowLoopbackRedirect `http://localhost` / `127.0.0.1` redirect URIs (the bundle passes `kernel.debug`)
     */
    public function __construct(
        private HttpClientInterface $client,
        private RemoteContentSanitizer $sanitizer = new RemoteContentSanitizer(),
        private bool $allowLoopbackRedirect = false,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * The URL of Atlassian's consent page, for the host's start route to redirect to.
     *
     * @param string $redirectUri the host's callback URL, exactly as registered with the Atlassian app: `https://`, no
     *                            user info, no fragment (`http://localhost` only with `allowLoopbackRedirect`)
     * @param list<string>|null $scopes the scopes to ask for (default {@see self::DEFAULT_SCOPES}); `offline_access`
     *                                  is always added
     *
     * @throws InvalidArgumentException for a malformed client id, redirect URI or scope
     */
    public function authorizationUrl(string $clientId, string $redirectUri, OAuthState $state, ?array $scopes = null): string
    {
        $this->checkClientId($clientId);
        $this->checkRedirectUri($redirectUri);
        $scopes ??= self::DEFAULT_SCOPES;
        $scopes[] = self::OFFLINE_ACCESS;
        foreach ($scopes as $scope) {
            if (preg_match(self::SCOPE_PATTERN, $scope) !== 1) {
                throw new InvalidArgumentException('A Jira OAuth scope is malformed.');
            }
        }

        return self::AUTHORIZE_URI . '?' . http_build_query([
            'audience'      => self::AUDIENCE,
            'client_id'     => $clientId,
            'scope'         => implode(' ', array_values(array_unique($scopes))),
            'redirect_uri'  => $redirectUri,
            'state'         => $state->value,
            'response_type' => 'code',
            'prompt'        => 'consent',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges the callback's code for the tokens. Call it only after the host checked the `state`.
     *
     * @param string $redirectUri the same callback URL as in {@see self::authorizationUrl()} (Atlassian compares them)
     *
     * @throws InvalidArgumentException for a malformed client id or redirect URI, or an empty client secret
     * @throws OAuthException `oauth_exchange_failed` (malformed code, refused code, transport error, bad answer —
     *                        since audit ZID-2 also an answer without a refresh token: `offline_access` was not granted)
     */
    public function exchange(string $clientId, #[SensitiveParameter] string $clientSecret, #[SensitiveParameter] string $code, string $redirectUri): OAuthGrant
    {
        $this->checkClient($clientId, $clientSecret);
        $this->checkRedirectUri($redirectUri);
        if (preg_match(self::OPAQUE_PATTERN, $code) !== 1) {
            throw new OAuthException(OAuthErrorCode::ExchangeFailed);
        }

        return $this->token(
            ['grant_type' => 'authorization_code', 'client_id' => $clientId, 'client_secret' => $clientSecret, 'code' => $code, 'redirect_uri' => $redirectUri],
            static fn (?int $status): OAuthException => new OAuthException(OAuthErrorCode::ExchangeFailed, $status),
            true,
        );
    }

    /**
     * A new access token for a stored refresh token. Atlassian rotates the refresh token: the returned grant's
     * {@see OAuthGrant::refreshToken()} replaces the one sent, which no longer works (after a 10-minute leeway). The
     * host refreshes under its own lock per connection and stores both tokens in one write (docs/sync.md,
     * "Refreshing Jira tokens"). A grant without a refresh token (Atlassian sent none) keeps the one the host has.
     *
     * @throws InvalidArgumentException for a malformed client id or an empty client secret (host configuration)
     * @throws OAuthException `oauth_refresh_rejected` (400 / 401 / 403, Atlassian's `invalid_grant`, or a malformed
     *                        refresh token: connect again), `oauth_rate_limited` (429), `oauth_refresh_failed`
     *                        (transport, timeout, server error, bad answer: retry later)
     */
    public function refresh(string $clientId, #[SensitiveParameter] string $clientSecret, #[SensitiveParameter] string $refreshToken): OAuthGrant
    {
        $this->checkClient($clientId, $clientSecret);
        if (preg_match(self::OPAQUE_PATTERN, $refreshToken) !== 1) {
            throw new OAuthException(OAuthErrorCode::RefreshRejected);
        }

        return $this->token(
            ['grant_type' => 'refresh_token', 'client_id' => $clientId, 'client_secret' => $clientSecret, 'refresh_token' => $refreshToken],
            static fn (?int $status): OAuthException => match (true) {
                $status === 400, $status === 401, $status === 403 => new OAuthException(OAuthErrorCode::RefreshRejected, $status),
                $status === 429                                   => new OAuthException(OAuthErrorCode::RateLimited, 429),
                default                                           => new OAuthException(OAuthErrorCode::RefreshFailed, $status),
            },
        );
    }

    /**
     * Best effort: asks Atlassian to revoke a token (access or refresh). Atlassian documents no revoke endpoint for 3LO
     * apps (unconfirmed against the live API): whatever this answers, the host deletes the stored tokens and tells the
     * user to remove the app under their Atlassian account's *Connected apps*.
     *
     * @throws InvalidArgumentException for a malformed client id or an empty client secret (host configuration)
     *
     * @return bool true when Atlassian answered 2xx; false for anything else (never throws for the answer)
     */
    public function revoke(string $clientId, #[SensitiveParameter] string $clientSecret, #[SensitiveParameter] string $token): bool
    {
        $this->checkClient($clientId, $clientSecret);
        if (preg_match(self::OPAQUE_PATTERN, $token) !== 1) {
            return false;
        }

        try {
            $response = $this->client->request('POST', self::REVOKE_URI, [
                'json'          => ['token' => $token, 'client_id' => $clientId, 'client_secret' => $clientSecret],
                'headers'       => ['Accept' => 'application/json'],
                'max_redirects' => 0,
                'timeout'       => self::EXCHANGE_TIMEOUT,
                'max_duration'  => self::EXCHANGE_TIMEOUT,
            ]);
            $status = $response->getStatusCode();
            $response->cancel();

            return $status >= 200 && $status < 300;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The Jira Cloud sites the token may call (resources whose scopes name Jira; a Confluence-only resource is left
     * out). Resources with a malformed id or a site that is not `https://<name>.atlassian.net` are left out too.
     *
     * @throws OAuthException `oauth_token_rejected` (401), `oauth_rate_limited` (429)
     * @throws ProviderException any other failure (`unsupported_credential` for a credential that is not `oauth`,
     *                           `forbidden`, `not_found`, `server_error`, `timeout`, `transport`, `response_too_large`,
     *                           `invalid_response`)
     *
     * @return list<JiraCloudSite>
     */
    public function accessibleSites(ProviderCredential $credential): array
    {
        $sites = [];
        foreach (array_slice($this->getOnce(self::ACCESSIBLE_RESOURCES_URI, $this->bearer($credential)), 0, self::MAX_SITES) as $resource) {
            $site = is_array($resource) ? $this->site($resource) : null;
            if ($site instanceof JiraCloudSite) {
                $sites[] = $site;
            }
        }

        return $sites;
    }

    /**
     * The accessible site the user chose (`https://<name>.atlassian.net`, a trailing slash and upper case tolerated),
     * with the cloud id to store in the credential ({@see JiraCloudSite::credentialOptions()}). A cloud id is only
     * ever taken from Atlassian's answer for that site, never from the request.
     *
     * @throws ProviderException `unsafe_url` for a site that is not an Atlassian Cloud site (before any request), and
     *                           the failures of {@see self::accessibleSites()}
     * @throws OAuthException `oauth_site_not_accessible` when the token cannot reach the site, and the failures of
     *                        {@see self::accessibleSites()}
     */
    public function resolveSite(ProviderCredential $credential, string $site): JiraCloudSite
    {
        $origin = JiraAuthorization::normalizeSite($site) ?? throw new ProviderException(ProviderErrorCode::UnsafeUrl);
        foreach ($this->accessibleSites($credential) as $candidate) {
            if ($candidate->url === $origin) {
                return $candidate;
            }
        }

        throw new OAuthException(OAuthErrorCode::SiteNotAccessible);
    }

    /**
     * The authorising user (account id and name, never the e-mail; scope `read:me`) and the Jira sites the token may
     * call as workspaces (id: the cloud id; name: the site's name).
     *
     * @throws OAuthException `oauth_token_rejected` (401), `oauth_rate_limited` (429)
     * @throws ProviderException any other failure, as {@see self::accessibleSites()}
     */
    public function describe(ProviderCredential $credential): OAuthIdentity
    {
        $me        = $this->getOnce(self::ME_URI, $this->bearer($credential));
        $accountId = is_string($me['account_id'] ?? null) && preg_match(self::ACCOUNT_ID_PATTERN, $me['account_id']) === 1 ? $me['account_id'] : null;
        if ($accountId === null) {
            throw new ProviderException(ProviderErrorCode::InvalidResponse);
        }
        $workspaces = [];
        foreach ($this->accessibleSites($credential) as $site) {
            $workspaces[] = new OAuthWorkspace($site->cloudId, $site->name);
        }

        return new OAuthIdentity($accountId, $this->sanitizer->line(is_string($me['name'] ?? null) ? $me['name'] : '', 255), $workspaces);
    }

    /**
     * One POST to the token endpoint and the grant of its answer. Since audit ZID-2: a `token_type` other than
     * `Bearer` (any case) is refused, a missing or unusable `expires_in` counts as {@see self::DEFAULT_EXPIRES_IN}, and
     * with `$requireRefresh` (the code exchange) an answer without a refresh token is refused.
     *
     * @param array<string, string> $body
     * @param callable(?int): OAuthException $failure the exception of a failed step (the HTTP status, or null)
     */
    private function token(array $body, callable $failure, bool $requireRefresh = false): OAuthGrant
    {
        try {
            $response = $this->client->request('POST', self::TOKEN_URI, [
                'json'          => $body,
                'headers'       => ['Accept' => 'application/json'],
                'max_redirects' => 0,
                'timeout'       => self::EXCHANGE_TIMEOUT,
                'max_duration'  => self::EXCHANGE_TIMEOUT,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                $response->cancel();

                throw $failure($status);
            }
            $answer = $this->body($response, self::MAX_EXCHANGE_BYTES) ?? throw $failure($status);
        } catch (OAuthException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw $failure(null);
        }

        try {
            $data = json_decode($answer, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw $failure($status);
        }
        $data      = is_array($data) ? $data : [];
        $access    = $data['access_token'] ?? null;
        $refresh   = $data['refresh_token'] ?? null;
        $tokenType = $data['token_type'] ?? null;
        if (!is_string($access) || preg_match(self::OPAQUE_PATTERN, $access) !== 1
            || ($refresh !== null && (!is_string($refresh) || preg_match(self::OPAQUE_PATTERN, $refresh) !== 1))
            || ($refresh === null && $requireRefresh)
            || ($tokenType !== null && (!is_string($tokenType) || strtolower($tokenType) !== 'bearer'))) {
            throw $failure($status);
        }
        $expiresIn = $data['expires_in'] ?? null;
        $expiresIn = is_int($expiresIn) && $expiresIn > 0 && $expiresIn <= self::MAX_EXPIRES_IN ? $expiresIn : self::DEFAULT_EXPIRES_IN;

        return new OAuthGrant($access, $this->clock->now()->add(new DateInterval('PT' . $expiresIn . 'S')), $refresh);
    }

    /**
     * The Bearer header of an `oauth` credential (no cloud id needed: it is what these calls find).
     *
     * @throws ProviderException `unsupported_credential` for another scheme or a token that cannot be sent
     *
     * @return array<string, string>
     */
    private function bearer(ProviderCredential $credential): array
    {
        if ($credential->scheme() !== CredentialScheme::OAuth || preg_match(self::OPAQUE_PATTERN, $credential->reveal()) !== 1) {
            throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
        }

        return ['Authorization' => 'Bearer ' . $credential->reveal()];
    }

    /**
     * One accessible resource as a Jira site, or null (malformed id or site, or no Jira scope).
     *
     * @param array<mixed> $resource
     */
    private function site(array $resource): ?JiraCloudSite
    {
        $id     = is_string($resource['id'] ?? null) ? strtolower(trim($resource['id'])) : '';
        $url    = JiraAuthorization::normalizeSite($resource['url'] ?? null);
        $scopes = [];
        foreach (is_array($resource['scopes'] ?? null) ? array_slice($resource['scopes'], 0, 100) : [] as $scope) {
            if (is_string($scope) && preg_match(self::SCOPE_PATTERN, $scope) === 1) {
                $scopes[] = $scope;
            }
        }
        $jira = false;
        foreach ($scopes as $scope) {
            $jira = $jira || str_contains($scope, 'jira');
        }
        if (preg_match(JiraAuthorization::CLOUD_ID_PATTERN, $id) !== 1 || $url === null || !$jira) {
            return null;
        }

        return new JiraCloudSite($id, $url, $this->sanitizer->line(is_string($resource['name'] ?? null) ? $resource['name'] : '', 255), $scopes);
    }

    /**
     * The answer, or null when it is larger than `$maxBytes` (declared or streamed; the response is cancelled).
     */
    private function body(ResponseInterface $response, int $maxBytes): ?string
    {
        $length = $response->getHeaders(false)['content-length'][0] ?? null;
        if (is_string($length) && ctype_digit($length) && (int) $length > $maxBytes) {
            $response->cancel();

            return null;
        }
        $body = '';
        foreach ($this->client->stream($response) as $chunk) {
            $body .= $chunk->getContent();
            if (strlen($body) > $maxBytes) {
                $response->cancel();

                return null;
            }
        }

        return $body;
    }

    /**
     * One GET of the interactive callback — no retry, no inline rate-limit wait, no redirect, at most
     * {@see self::DESCRIBE_TIMEOUT} seconds.
     *
     * @param array<string, string> $headers
     *
     * @throws OAuthException `oauth_token_rejected` (401), `oauth_rate_limited` (429)
     * @throws ProviderException any other failure, with the provider error code
     *
     * @return array<mixed>
     */
    private function getOnce(string $url, array $headers): array
    {
        try {
            $response = $this->client->request('GET', $url, [
                'headers'       => $headers + ['Accept' => 'application/json'],
                'max_redirects' => 0,
                'timeout'       => self::DESCRIBE_TIMEOUT,
                'max_duration'  => self::DESCRIBE_TIMEOUT,
            ]);
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                $response->cancel();

                throw match (true) {
                    $status === 401                  => new OAuthException(OAuthErrorCode::TokenRejected, 401),
                    $status === 429                  => new OAuthException(OAuthErrorCode::RateLimited, 429),
                    $status === 403                  => new ProviderException(ProviderErrorCode::Forbidden),
                    $status === 404, $status === 410 => new ProviderException(ProviderErrorCode::NotFound),
                    $status >= 500                   => new ProviderException(ProviderErrorCode::ServerError),
                    default                          => new ProviderException(ProviderErrorCode::InvalidResponse),
                };
            }
            $body = $this->body($response, self::MAX_DESCRIBE_BYTES) ?? throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
        } catch (OAuthException|ProviderException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ProviderException($exception instanceof TimeoutExceptionInterface ? ProviderErrorCode::Timeout : ProviderErrorCode::Transport);
        }

        try {
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ProviderException(ProviderErrorCode::InvalidResponse);
        }

        return is_array($data) ? $data : throw new ProviderException(ProviderErrorCode::InvalidResponse);
    }

    private function checkClient(string $clientId, #[SensitiveParameter] string $clientSecret): void
    {
        $this->checkClientId($clientId);
        if ($clientSecret === '') {
            throw new InvalidArgumentException('The Jira client secret is empty.');
        }
    }

    private function checkClientId(string $clientId): void
    {
        if (preg_match(self::CLIENT_ID_PATTERN, $clientId) !== 1) {
            throw new InvalidArgumentException('The Jira client id is malformed.');
        }
    }

    private function checkRedirectUri(string $redirectUri): void
    {
        $parts  = preg_match('/[\s\x00-\x1f\x7f\\\\]/', $redirectUri) === 1 ? false : parse_url($redirectUri);
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host   = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        $valid  = is_array($parts) && $host !== '' && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment'])
            && ($scheme === 'https' || ($scheme === 'http' && $this->allowLoopbackRedirect && in_array($host, self::LOOPBACK_HOSTS, true)));
        if (!$valid) {
            throw new InvalidArgumentException('The OAuth redirect URI must be an https:// URL without user info or fragment.');
        }
    }
}
