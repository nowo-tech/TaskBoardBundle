<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ClientApiTestHost;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function in_array;

/**
 * Since 3.24.1: the client API and the Task API recognise their requests as the router does (the matched route, else the
 * path decoded once), so another spelling of a path gets the API's own answer and headers.
 */
final class ClientApiEncodedPathTest extends ClientApiTestCase
{
    private const FRONT_CONTROLLER = ['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/app/public/index.php'];

    /**
     * @return iterable<string, array{0: string, 1?: array<string, string>}>
     */
    public static function clientPaths(): iterable
    {
        yield 'plain' => ['/api/task-board/v1/'];
        yield 'encoded letter of the prefix' => ['/api/t%61sk-board/v1/'];
        yield 'upper-case hexadecimal digits' => ['/api/task%2Dboard/v1/'];
        yield 'encoded slash' => ['/api%2Ftask-board/v1%2f'];
        yield 'front controller' => ['/index.php/api/t%61sk-board/v1/', self::FRONT_CONTROLLER];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('clientPaths')]
    public function testEverySpellingTheRouterMatchesGetsTheClientApisAnswer(string $prefix, array $server = []): void
    {
        foreach ([null, 'never-issued'] as $token) {
            foreach (['me', 'm%65'] as $path) {
                $this->request('GET', $prefix . $path, $token, $server);
                $this->assertError(401, 'invalid_token');
                self::assertStringStartsWith('Bearer', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
            }
        }
        self::assertSame(['never-issued', 'never-issued'], ClientApiTestHost::$resolved, 'one resolver call per token');
        self::assertSame(0, ApiTestHost::$consumed);

        $this->request('GET', $prefix . 'me', self::CLIENT_TOKEN, $server);
        self::assertResponseIsSuccessful();
        self::assertSame(1, ApiTestHost::$consumed, 'the budget is spent once');

        // A refused logout counts one failed token for the address.
        $this->request('POST', $prefix . 'logout', 'never-issued', $server);
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, ApiTestHost::$failedIps);

        // An address over its failed-token budget is refused in the API's words.
        ApiTestHost::$ipLimitAccepts = false;
        $this->request('POST', $prefix . 'logout', 'never-issued', $server);
        $this->assertError(429, 'rate_limited');
        $this->assertNoErrorLogged();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownClientPaths(): iterable
    {
        yield 'encoded prefix' => ['/api/t%61sk-board/v1/nothing'];
        yield 'other letter case after the prefix' => ['/api/t%61sk-board/v1/ME'];
        yield 'encoded twice after the prefix' => ['/api/task-board/v1/m%2565'];
    }

    #[DataProvider('unknownClientPaths')]
    public function testAnUnknownPathUnderTheEncodedPrefixIsTheClientApis404(string $path): void
    {
        foreach ([null, self::CLIENT_TOKEN] as $token) {
            $this->request('GET', $path, $token);
            $this->assertError(404, 'not_found');
        }
        $this->assertNoErrorLogged();
    }

    public function testATrailingSlashIsAuthenticatedAndRedirected(): void
    {
        foreach (['/api/task-board/v1/me/', '/api/t%61sk-board/v1/me/'] as $path) {
            $this->request('GET', $path, null);
            $this->assertError(401, 'invalid_token');
            $this->request('GET', $path, self::CLIENT_TOKEN);
            self::assertResponseStatusCodeSame(301);
        }
        $this->assertNoErrorLogged();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignPaths(): iterable
    {
        yield 'client API, encoded twice' => ['/api/t%2561sk-board/v1/me'];
        yield 'client API, other letter case' => ['/API/task-board/v1/me'];
        yield 'client API, other letter case, encoded' => ['/api/%54ask-board/v1/me'];
        yield 'Task API, encoded twice' => ['/api/t%2561sks/v2/user'];
        yield 'Task API, other letter case' => ['/api/%54asks/v2/user'];
    }

    #[DataProvider('foreignPaths')]
    public function testAPathTheRouterDoesNotMatchIsNotTheApis(string $path): void
    {
        $this->client->request('GET', $path, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . self::CLIENT_TOKEN]);

        self::assertResponseStatusCodeSame(404);
        self::assertStringStartsWith('text/html', (string) $this->client->getResponse()->headers->get('Content-Type'), 'the host\'s own 404');
        self::assertSame([], ClientApiTestHost::$resolved);
    }

    /**
     * @return iterable<string, array{0: string, 1?: array<string, string>}>
     */
    public static function taskApiPaths(): iterable
    {
        yield 'plain' => ['/api/tasks/v2/'];
        yield 'encoded letter of the prefix' => ['/api/t%61sks/v2/'];
        yield 'encoded slash' => ['/api%2Ftasks/v2%2f'];
        yield 'front controller' => ['/index.php/api/t%61sks/v2/', self::FRONT_CONTROLLER];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('taskApiPaths')]
    public function testTheTaskApiAnswersEverySpellingToo(string $prefix, array $server = []): void
    {
        $this->issueToken();

        $this->request('GET', $prefix . 'user', null, $server);
        $this->assertRefused(401, 'OAUTH_017');
        $this->request('GET', $prefix . 'user', 'never-issued', $server);
        $this->assertRefused(401, 'OAUTH_019');
        self::assertCount(1, ApiTestHost::$failedIps, 'one failed token for the address');
        $this->request('GET', $prefix . 'user', self::TOKEN, $server);
        self::assertResponseIsSuccessful();
        self::assertSame(1, ApiTestHost::$consumed, 'the budget is spent once');
        foreach (['nothing', 'USER', 'us%2565r'] as $path) {
            foreach ([null, self::TOKEN] as $token) {
                $this->request('GET', $prefix . $path, $token, $server);
                $this->assertRefused(404, 'ACCESS_001');
            }
        }
        $this->request('GET', $prefix . 'user/', self::TOKEN, $server);
        self::assertResponseStatusCodeSame(301);
        $this->assertNoErrorLogged();
    }

    /**
     * An API request by its whole path; every answer carries the API's headers.
     *
     * @param array<string, string> $server
     */
    private function request(string $method, string $path, ?string $token, array $server = []): void
    {
        $server += ['HTTP_X_BEACON_CONTEXT' => 'personal'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $this->client->request($method, $path, [], [], $server);
        $headers = $this->client->getResponse()->headers;
        self::assertSame('no-store, private', $headers->get('Cache-Control'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
    }

    private function assertNoErrorLogged(): void
    {
        self::assertSame([], array_filter($this->logger()->records, static fn (array $record): bool => in_array($record['level'], ['error', 'critical', 'alert', 'emergency'], true)));
    }
}
