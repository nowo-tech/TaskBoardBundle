<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync\OAuth;

use DateTimeImmutable;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\OAuth\JiraCloudSite;
use Nowo\TaskBoardBundle\Sync\OAuth\JiraOAuthClient;
use Nowo\TaskBoardBundle\Sync\OAuth\OAuthErrorCode;
use Nowo\TaskBoardBundle\Sync\OAuth\OAuthException;
use Nowo\TaskBoardBundle\Sync\OAuth\OAuthGrant;
use Nowo\TaskBoardBundle\Sync\OAuth\OAuthState;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraAuthorization;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function array_column;
use function array_map;
use function array_shift;
use function explode;
use function json_decode;
use function json_encode;
use function parse_str;
use function parse_url;
use function print_r;
use function str_repeat;

use const DATE_ATOM;
use const PHP_URL_QUERY;

/**
 * Since 3.18.0 (TB-JIRA-OAUTH): the stateless Jira OAuth 2.0 (3LO) helper — consent URL, code exchange, refresh with
 * rotating refresh tokens, best-effort revoke, accessible resources (cloud id resolution, never from the request) and
 * the identity; every request to Atlassian's two fixed hosts, no redirect, no token in an exception. Placeholders
 * only: no real client id, secret or token.
 */
final class JiraOAuthClientTest extends TestCase
{
    private const CLIENT_ID = 'CLIENT_ID_PLACEHOLDER';

    private const SECRET = 'client-secret-placeholder';

    private const CALLBACK = 'https://app.example.test/oauth/jira/callback';

    private const CLOUD_ID = '11111111-2222-4333-8444-555555555555';

    private const OTHER_CLOUD_ID = '66666666-7777-4888-9999-aaaaaaaaaaaa';

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    public function testTheAuthorizationUrlCarriesAudienceScopesPromptAndState(): void
    {
        $state = OAuthState::create();
        $url   = $this->client([])->authorizationUrl(self::CLIENT_ID, self::CALLBACK, $state);

        self::assertStringStartsWith('https://auth.atlassian.com/authorize?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame([
            'audience'      => 'api.atlassian.com',
            'client_id'     => self::CLIENT_ID,
            'scope'         => 'read:jira-work read:jira-user read:board-scope:jira-software read:project:jira read:me offline_access',
            'redirect_uri'  => self::CALLBACK,
            'state'         => $state->value,
            'response_type' => 'code',
            'prompt'        => 'consent',
        ], $query);
        self::assertStringNotContainsString('+', $url, 'RFC 3986: spaces as %20');

        // offline_access is always asked for (a refresh token), once.
        parse_str((string) parse_url($this->client([])->authorizationUrl(self::CLIENT_ID, self::CALLBACK, $state, ['read:jira-work']), PHP_URL_QUERY), $custom);
        self::assertSame('read:jira-work offline_access', $custom['scope']);
        parse_str((string) parse_url($this->client([])->authorizationUrl(self::CLIENT_ID, self::CALLBACK, $state, ['offline_access', 'read:me']), PHP_URL_QUERY), $twice);
        self::assertSame('offline_access read:me', $twice['scope']);

        self::assertStringStartsWith(JiraOAuthClient::AUTHORIZE_URI, $this->client([], loopback: true)->authorizationUrl(self::CLIENT_ID, 'http://localhost:8000/cb', $state));
        self::assertSame([], $this->requests, 'no request');
    }

    /**
     * @return iterable<string, array{string, string, bool, list<string>|null}>
     */
    public static function refusedAuthorizations(): iterable
    {
        yield 'empty client id' => ['', self::CALLBACK, false, null];
        yield 'client id with a slash' => ['a/b', self::CALLBACK, false, null];
        yield 'plain http' => [self::CLIENT_ID, 'http://app.example.test/cb', false, null];
        yield 'loopback http without debug' => [self::CLIENT_ID, 'http://localhost/cb', false, null];
        yield 'non-loopback http with debug' => [self::CLIENT_ID, 'http://app.example.test/cb', true, null];
        yield 'user info' => [self::CLIENT_ID, 'https://user:pass@app.example.test/cb', false, null];
        yield 'fragment' => [self::CLIENT_ID, 'https://app.example.test/cb#frag', false, null];
        yield 'relative' => [self::CLIENT_ID, '/cb', false, null];
        yield 'white space' => [self::CLIENT_ID, 'https://app.example.test/c b', false, null];
        yield 'backslash' => [self::CLIENT_ID, 'https://app.example.test\\@evil.test/cb', false, null];
        yield 'scope with a space' => [self::CLIENT_ID, self::CALLBACK, false, ['read:jira-work write:jira-work']];
        yield 'scope with an ampersand' => [self::CLIENT_ID, self::CALLBACK, false, ['read&x=1']];
        yield 'empty scope' => [self::CLIENT_ID, self::CALLBACK, false, ['']];
    }

    /**
     * @param list<string>|null $scopes
     */
    #[DataProvider('refusedAuthorizations')]
    public function testMalformedClientIdsRedirectUrisAndScopesAreRefused(string $clientId, string $redirectUri, bool $loopback, ?array $scopes): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client([], loopback: $loopback)->authorizationUrl($clientId, $redirectUri, OAuthState::create(), $scopes);
    }

    public function testTheExchangePostsTheSecretInTheBodyAndReturnsBothTokensAndTheExpiry(): void
    {
        $grant = $this->client([$this->json(['access_token' => 'access_placeholder_abcd', 'refresh_token' => 'refresh_placeholder_1', 'expires_in' => 3600, 'scope' => 'read:jira-work offline_access', 'token_type' => 'Bearer'])])
            ->exchange(self::CLIENT_ID, self::SECRET, 'code_placeholder', self::CALLBACK);

        self::assertSame('access_placeholder_abcd', $grant->accessToken());
        self::assertSame('refresh_placeholder_1', $grant->refreshToken());
        self::assertSame('2026-12-03T11:00:00+00:00', $grant->expiresAt?->format(DATE_ATOM));
        self::assertFalse($grant->expiresWithin(new DateTimeImmutable('2026-12-03T10:00:00+00:00')));
        self::assertTrue($grant->expiresWithin(new DateTimeImmutable('2026-12-03T10:55:00+00:00')));
        self::assertTrue($grant->expiresWithin(new DateTimeImmutable('2026-12-03T10:50:00+00:00'), 600));

        self::assertCount(1, $this->requests);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://auth.atlassian.com/oauth/token', $this->requests[0]['url'], 'nothing in the query string');
        self::assertSame(
            ['grant_type' => 'authorization_code', 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET, 'code' => 'code_placeholder', 'redirect_uri' => self::CALLBACK],
            json_decode((string) $this->requests[0]['options']['body'], true),
        );
        self::assertSame(0, $this->requests[0]['options']['max_redirects']);
        self::assertSame(10.0, $this->requests[0]['options']['timeout']);
        self::assertSame(10.0, $this->requests[0]['options']['max_duration']);

        // Audit ZID-2: a missing or unusable expires_in counts as one hour (refresh in time, never "never expires").
        foreach ([null, 0, -5, '3600', 1.5, 31_536_001] as $expiresIn) {
            $answer = ['access_token' => 'access_placeholder', 'refresh_token' => 'refresh_placeholder_1'] + ($expiresIn === null ? [] : ['expires_in' => $expiresIn]);
            $plain  = $this->client([$this->json($answer)])->exchange(self::CLIENT_ID, self::SECRET, 'code_placeholder', self::CALLBACK);
            self::assertSame('2026-12-03T11:00:00+00:00', $plain->expiresAt?->format(DATE_ATOM), (string) json_encode($expiresIn));
            self::assertSame(JiraOAuthClient::DEFAULT_EXPIRES_IN, 3600);
        }
        // token_type Bearer is accepted in any case.
        foreach (['bearer', 'BEARER', 'Bearer'] as $type) {
            self::assertSame('access_placeholder', $this->client([$this->json(['access_token' => 'access_placeholder', 'refresh_token' => 'r', 'token_type' => $type])])->exchange(self::CLIENT_ID, self::SECRET, 'code_placeholder', self::CALLBACK)->accessToken());
        }
    }

    /** Audit ZID-2: without offline_access Atlassian sends no refresh token; the exchange refuses such a grant. */
    public function testAnExchangeWithoutRefreshTokenFails(): void
    {
        try {
            $this->client([$this->json(['access_token' => 'access_placeholder', 'expires_in' => 3600])])->exchange(self::CLIENT_ID, self::SECRET, 'code_placeholder', self::CALLBACK);
            self::fail('no refresh token');
        } catch (OAuthException $exception) {
            self::assertSame(OAuthErrorCode::ExchangeFailed, $exception->errorCode);
            self::assertSame(200, $exception->httpStatus);
            self::assertStringNotContainsString('access_placeholder', $exception->getMessage());
        }
    }

    public function testExchangeInputErrorsNeverReachAtlassian(): void
    {
        $client = $this->client([]);
        foreach (['', 'has space', "code\n", str_repeat('c', 8193)] as $code) {
            try {
                $client->exchange(self::CLIENT_ID, self::SECRET, $code, self::CALLBACK);
                self::fail('malformed code');
            } catch (OAuthException $exception) {
                self::assertSame(OAuthErrorCode::ExchangeFailed, $exception->errorCode);
                self::assertNull($exception->httpStatus);
            }
        }
        foreach ([['bad id', self::SECRET, self::CALLBACK], [self::CLIENT_ID, '', self::CALLBACK], [self::CLIENT_ID, self::SECRET, 'http://evil.test/cb']] as [$id, $secret, $callback]) {
            try {
                $client->exchange($id, $secret, 'code', $callback);
                self::fail('configuration');
            } catch (InvalidArgumentException $exception) {
                self::assertStringNotContainsString(self::SECRET, $exception->getMessage());
            }
        }
        self::assertSame([], $this->requests);
    }

    /**
     * @return iterable<string, array{MockResponse, int|null}>
     */
    public static function failedTokenAnswers(): iterable
    {
        yield 'refused' => [new MockResponse('{"error": "invalid_grant", "error_description": "client-secret-placeholder"}', ['http_code' => 403]), 403];
        yield 'bad request' => [new MockResponse('{"error": "invalid_request"}', ['http_code' => 400]), 400];
        yield 'unauthorised' => [new MockResponse('', ['http_code' => 401]), 401];
        yield 'rate limited' => [new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => '30']]), 429];
        yield 'server error' => [new MockResponse('', ['http_code' => 503]), 503];
        yield 'redirect' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://evil.test/']]), 302];
        yield 'transport' => [new MockResponse([new TransportException('boom client-secret-placeholder')]), null];
        yield 'declared too large' => [new MockResponse(str_repeat(' ', 70_000), ['response_headers' => ['content-length' => '70000']]), 200];
        yield 'streamed too large' => [new MockResponse(['{"access_token": "', str_repeat('a', 65_600), '"}']), 200];
        yield 'not json' => [new MockResponse('<html>'), 200];
        yield 'json string' => [new MockResponse('"tok"'), 200];
        yield 'no access token' => [new MockResponse('{"refresh_token": "r"}'), 200];
        yield 'numeric access token' => [new MockResponse('{"access_token": 1234}'), 200];
        yield 'access token with a space' => [new MockResponse('{"access_token": "a b"}'), 200];
        yield 'access token too long' => [new MockResponse('{"access_token": "' . str_repeat('a', 8193) . '"}'), 200];
        yield 'numeric refresh token' => [new MockResponse('{"access_token": "a", "refresh_token": 5}'), 200];
        yield 'refresh token with a newline' => [new MockResponse('{"access_token": "a", "refresh_token": "r\\nx"}'), 200];
        yield 'too deep' => [new MockResponse(str_repeat('[', 20) . str_repeat(']', 20)), 200];
        // Audit ZID-2: a token type other than Bearer.
        yield 'mac token type' => [new MockResponse('{"access_token": "a", "refresh_token": "r", "token_type": "mac"}'), 200];
        yield 'numeric token type' => [new MockResponse('{"access_token": "a", "refresh_token": "r", "token_type": 1}'), 200];
        yield 'empty token type' => [new MockResponse('{"access_token": "a", "refresh_token": "r", "token_type": ""}'), 200];
    }

    #[DataProvider('failedTokenAnswers')]
    public function testFailedExchangesCarryACodeAndTheStatusNeverTheBody(MockResponse $response, ?int $status): void
    {
        try {
            $this->client([$response])->exchange(self::CLIENT_ID, self::SECRET, 'code_placeholder', self::CALLBACK);
            self::fail('exchange');
        } catch (OAuthException $exception) {
            self::assertSame(OAuthErrorCode::ExchangeFailed, $exception->errorCode);
            self::assertSame($status, $exception->httpStatus);
            self::assertSame('The provider did not complete the connection.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
        self::assertCount(1, $this->requests, 'one request: no retry');
    }

    public function testTheRefreshRotatesTheRefreshToken(): void
    {
        $grant = $this->client([$this->json(['access_token' => 'access_placeholder_2', 'refresh_token' => 'refresh_placeholder_2', 'expires_in' => 3600])])
            ->refresh(self::CLIENT_ID, self::SECRET, 'refresh_placeholder_1');

        self::assertSame('access_placeholder_2', $grant->accessToken());
        self::assertSame('refresh_placeholder_2', $grant->refreshToken(), 'the rotated token, to store with the access token');
        self::assertNotNull($grant->expiresAt);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame(JiraOAuthClient::TOKEN_URI, $this->requests[0]['url']);
        self::assertSame(
            ['grant_type' => 'refresh_token', 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET, 'refresh_token' => 'refresh_placeholder_1'],
            json_decode((string) $this->requests[0]['options']['body'], true),
        );
        self::assertSame(0, $this->requests[0]['options']['max_redirects']);
        $dump = print_r($grant, true);
        self::assertStringNotContainsString('placeholder', $dump);

        // No refresh token in the answer: the host keeps the one it has; no expires_in: one hour.
        $kept = $this->client([$this->json(['access_token' => 'access_placeholder_3', 'token_type' => 'bearer'])])->refresh(self::CLIENT_ID, self::SECRET, 'refresh_placeholder_1');
        self::assertNull($kept->refreshToken());
        self::assertSame('2026-12-03T11:00:00+00:00', $kept->expiresAt?->format(DATE_ATOM));
    }

    /**
     * @return iterable<string, array{MockResponse, OAuthErrorCode, int|null}>
     */
    public static function failedRefreshes(): iterable
    {
        yield 'invalid grant (rotated, expired, removed app)' => [new MockResponse('{"error": "invalid_grant", "error_description": "Unknown or invalid refresh token."}', ['http_code' => 403]), OAuthErrorCode::RefreshRejected, 403];
        yield 'bad request' => [new MockResponse('{"error": "invalid_grant"}', ['http_code' => 400]), OAuthErrorCode::RefreshRejected, 400];
        yield 'unauthorised client' => [new MockResponse('', ['http_code' => 401]), OAuthErrorCode::RefreshRejected, 401];
        yield 'rate limited' => [new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => '30']]), OAuthErrorCode::RateLimited, 429];
        yield 'server error' => [new MockResponse('', ['http_code' => 502]), OAuthErrorCode::RefreshFailed, 502];
        yield 'not found' => [new MockResponse('', ['http_code' => 404]), OAuthErrorCode::RefreshFailed, 404];
        yield 'redirect' => [new MockResponse('', ['http_code' => 307, 'response_headers' => ['location' => 'https://evil.test/token']]), OAuthErrorCode::RefreshFailed, 307];
        yield 'transport' => [new MockResponse([new TransportException('boom refresh_placeholder_1')]), OAuthErrorCode::RefreshFailed, null];
        yield 'not json' => [new MockResponse('<html>'), OAuthErrorCode::RefreshFailed, 200];
        yield 'no access token' => [new MockResponse('{"refresh_token": "refresh_placeholder_2"}'), OAuthErrorCode::RefreshFailed, 200];
        yield 'not a Bearer token (audit ZID-2)' => [new MockResponse('{"access_token": "a", "refresh_token": "r", "token_type": "mac"}'), OAuthErrorCode::RefreshFailed, 200];
    }

    #[DataProvider('failedRefreshes')]
    public function testFailedRefreshesTellReconnectFromRetry(MockResponse $response, OAuthErrorCode $code, ?int $status): void
    {
        try {
            $this->client([$response])->refresh(self::CLIENT_ID, self::SECRET, 'refresh_placeholder_1');
            self::fail('refresh');
        } catch (OAuthException $exception) {
            self::assertSame($code, $exception->errorCode);
            self::assertSame($status, $exception->httpStatus);
            self::assertStringNotContainsString('refresh_placeholder', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
        self::assertCount(1, $this->requests, 'one request: no retry');
    }

    public function testRefreshInputErrorsNeverReachAtlassian(): void
    {
        $client = $this->client([]);
        foreach (['', 'a b', str_repeat('r', 8193)] as $refreshToken) {
            try {
                $client->refresh(self::CLIENT_ID, self::SECRET, $refreshToken);
                self::fail('malformed refresh token');
            } catch (OAuthException $exception) {
                self::assertSame(OAuthErrorCode::RefreshRejected, $exception->errorCode);
                self::assertNull($exception->httpStatus);
            }
        }
        try {
            $client->refresh(self::CLIENT_ID, '', 'refresh_placeholder_1');
            self::fail('secret');
        } catch (InvalidArgumentException) {
        }
        self::assertSame([], $this->requests);
    }

    public function testRevokeIsBestEffort(): void
    {
        self::assertTrue($this->client([new MockResponse('', ['http_code' => 200])])->revoke(self::CLIENT_ID, self::SECRET, 'refresh_placeholder_1'));
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://auth.atlassian.com/oauth/revoke', $this->requests[0]['url']);
        self::assertSame(['token' => 'refresh_placeholder_1', 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET], json_decode((string) $this->requests[0]['options']['body'], true));
        self::assertSame(0, $this->requests[0]['options']['max_redirects']);

        self::assertFalse($this->client([new MockResponse('', ['http_code' => 404])])->revoke(self::CLIENT_ID, self::SECRET, 'refresh_placeholder_1'));
        self::assertFalse($this->client([new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://evil.test/']])])->revoke(self::CLIENT_ID, self::SECRET, 'tok'));
        self::assertFalse($this->client([new TimeoutException('slow')])->revoke(self::CLIENT_ID, self::SECRET, 'tok'));
        self::assertFalse($this->client([])->revoke(self::CLIENT_ID, self::SECRET, 'a b'));
        self::assertSame([], $this->requests, 'a malformed token is not sent');

        $this->expectException(InvalidArgumentException::class);
        $this->client([])->revoke('bad id', self::SECRET, 'tok');
    }

    public function testAccessibleSitesKeepOnlyWellFormedJiraSites(): void
    {
        $sites = $this->client([$this->json([
            ['id' => self::CLOUD_ID, 'url' => 'https://Example.atlassian.net', 'name' => "Example \u{202E}site", 'scopes' => ['read:jira-work', 'read:jira-user', 'offline_access', 7, 'bad scope'], 'avatarUrl' => 'https://example.test/a.png'],
            ['id' => self::OTHER_CLOUD_ID, 'url' => 'https://wiki.atlassian.net', 'name' => 'Confluence only', 'scopes' => ['read:confluence-content.all']],
            ['id' => 'not-a-uuid', 'url' => 'https://bad.atlassian.net', 'name' => 'Bad id', 'scopes' => ['read:jira-work']],
            ['id' => self::OTHER_CLOUD_ID, 'url' => 'https://evil.test', 'name' => 'Not Atlassian', 'scopes' => ['read:jira-work']],
            ['id' => self::OTHER_CLOUD_ID, 'url' => 'https://other.atlassian.net/', 'scopes' => 'read:jira-work'],
            ['id' => self::OTHER_CLOUD_ID, 'url' => 'https://other.atlassian.net/', 'scopes' => ['read:board-scope:jira-software']],
            'junk',
        ])])->accessibleSites($this->token());

        self::assertSame([self::CLOUD_ID, self::OTHER_CLOUD_ID], array_map(static fn (JiraCloudSite $site): string => $site->cloudId, $sites));
        self::assertSame('https://example.atlassian.net', $sites[0]->url);
        self::assertSame('Example site', $sites[0]->name);
        self::assertSame(['read:jira-work', 'read:jira-user', 'offline_access'], $sites[0]->scopes);
        self::assertTrue($sites[0]->hasScope('read:jira-user'));
        self::assertFalse($sites[0]->hasScope('write:jira-work'));
        self::assertSame('', $sites[1]->name);
        self::assertSame([CredentialScheme::OPTION_SITE => 'https://example.atlassian.net', CredentialScheme::OPTION_CLOUD_ID => self::CLOUD_ID], $sites[0]->credentialOptions());

        self::assertSame('GET', $this->requests[0]['method']);
        self::assertSame('https://api.atlassian.com/oauth/token/accessible-resources', $this->requests[0]['url']);
        self::assertSame('Authorization: Bearer access_placeholder', $this->requests[0]['options']['normalized_headers']['authorization'][0]);
        self::assertSame(0, $this->requests[0]['options']['max_redirects']);
        self::assertSame(JiraOAuthClient::DESCRIBE_TIMEOUT, $this->requests[0]['options']['timeout']);

        // At most MAX_SITES resources are read.
        $many = [];
        for ($i = 0; $i < JiraOAuthClient::MAX_SITES + 5; ++$i) {
            $many[] = ['id' => self::CLOUD_ID, 'url' => 'https://example.atlassian.net', 'scopes' => ['read:jira-work']];
        }
        self::assertCount(JiraOAuthClient::MAX_SITES, $this->client([$this->json($many)])->accessibleSites($this->token()));
    }

    public function testResolveSiteTakesTheCloudIdFromAtlassianOnly(): void
    {
        $resources = [
            ['id' => self::OTHER_CLOUD_ID, 'url' => 'https://other.atlassian.net', 'name' => 'Other', 'scopes' => ['read:jira-work']],
            ['id' => self::CLOUD_ID, 'url' => 'https://example.atlassian.net', 'name' => 'Example', 'scopes' => ['read:jira-work']],
        ];
        $site = $this->client([$this->json($resources)])->resolveSite($this->token(), 'HTTPS://Example.atlassian.net/');
        self::assertSame(self::CLOUD_ID, $site->cloudId);
        self::assertSame('https://example.atlassian.net', $site->url);

        // The credential it gives is one the adapter accepts, on the API gateway.
        $credential = (new OAuthGrant('access_placeholder'))->toCredential('conn-jira', $site->credentialOptions());
        self::assertSame('https://api.atlassian.com/ex/jira/' . self::CLOUD_ID, JiraAuthorization::apiBase($credential));
        self::assertSame('Bearer access_placeholder', JiraAuthorization::header($credential));

        // Cloud id mismatch: a site the token cannot reach is refused, whatever cloud id the request carried.
        try {
            $this->client([$this->json($resources)])->resolveSite($this->token(), 'https://victim.atlassian.net');
            self::fail('not accessible');
        } catch (OAuthException $exception) {
            self::assertSame(OAuthErrorCode::SiteNotAccessible, $exception->errorCode);
            self::assertSame('The connection cannot reach this site.', $exception->getMessage());
        }

        foreach (['https://evil.test', 'http://example.atlassian.net', 'https://example.atlassian.net.evil.test', self::CLOUD_ID, ''] as $unsafe) {
            try {
                $this->client([$this->json($resources)])->resolveSite($this->token(), $unsafe);
                self::fail('unsafe: ' . $unsafe);
            } catch (ProviderException $exception) {
                self::assertSame(ProviderErrorCode::UnsafeUrl, $exception->code());
                self::assertSame([], $this->requests, 'refused before any request');
            }
        }
    }

    public function testDescribeReadsTheUserAndTheSitesWithABearerToken(): void
    {
        $identity = $this->client([
            $this->json(['account_id' => '557058:00000000-0000-4000-8000-000000000001', 'name' => "Ada \u{202E}Lovelace", 'email' => 'ada@example.test']),
            $this->json([['id' => self::CLOUD_ID, 'url' => 'https://example.atlassian.net', 'name' => 'Example', 'scopes' => ['read:jira-work']]]),
        ])->describe($this->token());

        self::assertSame('557058:00000000-0000-4000-8000-000000000001', $identity->userId);
        self::assertSame('Ada Lovelace', $identity->userName);
        self::assertSame([self::CLOUD_ID], $identity->workspaceIds());
        self::assertSame('Example', $identity->workspaces[0]->name);
        self::assertSame([JiraOAuthClient::ME_URI, JiraOAuthClient::ACCESSIBLE_RESOURCES_URI], array_column($this->requests, 'url'));
        self::assertSame('https://api.atlassian.com/me', JiraOAuthClient::ME_URI);

        $nameless = $this->client([$this->json(['account_id' => 'abc']), $this->json([])])->describe($this->token());
        self::assertSame('', $nameless->userName);
        self::assertSame([], $nameless->workspaces);

        foreach ([['name' => 'x'], ['account_id' => 'a b'], ['account_id' => 7]] as $me) {
            try {
                $this->client([$this->json($me), $this->json([])])->describe($this->token());
                self::fail('no account id');
            } catch (ProviderException $exception) {
                self::assertSame(ProviderErrorCode::InvalidResponse, $exception->code());
                self::assertCount(1, $this->requests);
            }
        }
    }

    public function testOnlyAnOAuthTokenIsSentAndOnlyToAtlassian(): void
    {
        $refused = [
            new ProviderCredential('jira_test_token', 'c', [CredentialScheme::OPTION => 'basic', 'site' => 'https://example.atlassian.net', 'email' => 'user1@example.test']),
            new ProviderCredential('pk_placeholder', 'c'),
            new ProviderCredential('a b', 'c', [CredentialScheme::OPTION => 'oauth']),
            new ProviderCredential('', 'c', [CredentialScheme::OPTION => 'oauth']),
        ];
        foreach ($refused as $credential) {
            foreach (['accessibleSites', 'describe'] as $method) {
                try {
                    $this->client([])->{$method}($credential);
                    self::fail($method);
                } catch (ProviderException $exception) {
                    self::assertSame(ProviderErrorCode::UnsupportedCredential, $exception->code());
                    self::assertSame([], $this->requests);
                }
            }
        }

        foreach ([JiraOAuthClient::AUTHORIZE_URI, JiraOAuthClient::TOKEN_URI, JiraOAuthClient::REVOKE_URI, JiraOAuthClient::ACCESSIBLE_RESOURCES_URI, JiraOAuthClient::ME_URI] as $uri) {
            self::assertContains(explode('/', $uri)[2], ['auth.atlassian.com', 'api.atlassian.com'], $uri);
        }
    }

    /**
     * @return iterable<string, array{MockResponse|TimeoutException, OAuthErrorCode|ProviderErrorCode}>
     */
    public static function failedLookups(): iterable
    {
        yield 'rate limited' => [new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => '600']]), OAuthErrorCode::RateLimited];
        yield 'unauthorised' => [new MockResponse('', ['http_code' => 401]), OAuthErrorCode::TokenRejected];
        yield 'forbidden' => [new MockResponse('', ['http_code' => 403]), ProviderErrorCode::Forbidden];
        yield 'not found' => [new MockResponse('', ['http_code' => 404]), ProviderErrorCode::NotFound];
        yield 'gone' => [new MockResponse('', ['http_code' => 410]), ProviderErrorCode::NotFound];
        yield 'server error' => [new MockResponse('', ['http_code' => 503]), ProviderErrorCode::ServerError];
        yield 'redirect to another host' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'https://evil.test/']]), ProviderErrorCode::InvalidResponse];
        yield 'transport' => [new MockResponse([new TransportException('boom')]), ProviderErrorCode::Transport];
        yield 'timeout' => [new TimeoutException('slow'), ProviderErrorCode::Timeout];
        yield 'declared too large' => [new MockResponse(str_repeat(' ', 1_048_577), ['response_headers' => ['content-length' => '1048577']]), ProviderErrorCode::ResponseTooLarge];
        yield 'streamed too large' => [new MockResponse(['[{"name": "', str_repeat('a', 1_048_576), '"}]']), ProviderErrorCode::ResponseTooLarge];
        yield 'not json' => [new MockResponse('<html>'), ProviderErrorCode::InvalidResponse];
        yield 'json string' => [new MockResponse('"x"'), ProviderErrorCode::InvalidResponse];
    }

    /** The interactive callback never waits, retries or follows a redirect. */
    #[DataProvider('failedLookups')]
    public function testLookupsFailAtOnceWithoutRetryOrWait(MockResponse|TimeoutException $response, OAuthErrorCode|ProviderErrorCode $code): void
    {
        try {
            $this->client([$response, $this->json([])])->accessibleSites($this->token('access_placeholder_secret'));
            self::fail('lookup');
        } catch (OAuthException $exception) {
            self::assertSame($code, $exception->errorCode);
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('access_placeholder_secret', $exception->getMessage());
        } catch (ProviderException $exception) {
            self::assertSame($code, $exception->code());
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('access_placeholder_secret', $exception->getMessage());
        }
        self::assertCount(1, $this->requests, 'a single request: no retry');
        self::assertSame(0, $this->requests[0]['options']['max_redirects']);
        self::assertSame(JiraOAuthClient::DESCRIBE_TIMEOUT, $this->requests[0]['options']['max_duration']);
    }

    private function token(string $token = 'access_placeholder'): ProviderCredential
    {
        return new ProviderCredential($token, 'pending', [CredentialScheme::OPTION => CredentialScheme::OAuth->value]);
    }

    private function json(mixed $data): MockResponse
    {
        return new MockResponse((string) json_encode($data), ['response_headers' => ['content-type' => 'application/json']]);
    }

    /**
     * @param list<MockResponse|TimeoutException> $responses
     */
    private function client(array $responses, bool $loopback = false): JiraOAuthClient
    {
        $this->requests = [];
        $http           = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            $next = array_shift($responses) ?? new MockResponse('', ['http_code' => 500]);

            return $next instanceof MockResponse ? $next : throw $next;
        });

        return new JiraOAuthClient($http, allowLoopbackRedirect: $loopback, clock: new MockClock('2026-12-03T10:00:00+00:00'));
    }
}
