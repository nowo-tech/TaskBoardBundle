<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientPrincipal;
use Nowo\TaskBoardBundle\ClientApi\Security\TaskClientApiListener;
use Symfony\Component\Routing\RouterInterface;

use function str_contains;
use function str_starts_with;

/**
 * Since 3.9.0 (docs/CLIENT-API.md "Host routes under the prefix"): a host route under the client API's prefix that sets
 * the `TaskClientApiListener::ROUTE_SCOPE` default gets the client API's checks (Bearer token, scope, context, budget)
 * and the host's own controller answers; the bundle takes no `notifications/…` path (ChatKit's
 * `notifications/preview/{id}` and other hosts' stay theirs).
 */
final class ClientApiHostRoutesTest extends ClientApiTestCase
{
    public function testTheBundleTakesNoNotificationsPath(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        foreach ($router->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, 'nowo_task_board_')) {
                self::assertFalse(str_contains($route->getPath(), '/notifications'), $name . ' ' . $route->getPath());
            }
        }
    }

    public function testAHostRouteWithTheScopeDefaultGetsTheClientApiChecks(): void
    {
        $this->call('GET', '/notifications/preview/n-1');
        self::assertResponseIsSuccessful();
        self::assertSame(['ok' => true, 'route' => 'app_host_notification_preview', 'checked' => true], $this->json());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->call('GET', '/notifications/preview/n-1', token: null);
        $this->assertError(401, 'invalid_token');

        $this->clientToken([TaskClientPrincipal::SCOPE_READ]);
        $this->call('GET', '/host/probe');
        $this->assertError(403, 'insufficient_scope');
    }

    public function testTheScopeDefaultIsTheListenersPublicContract(): void
    {
        self::assertSame('_nowo_task_board_client_scope', TaskClientApiListener::ROUTE_SCOPE);
    }
}
