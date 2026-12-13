<?php

declare(strict_types=1);

namespace App\Controller;

use Nowo\TaskBoardBundle\Sync\OAuth\OAuthReturnPath;
use Nowo\TaskBoardBundle\Sync\OAuth\OAuthState;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function is_array;
use function is_string;
use function time;

/**
 * Since 3.18.0 (TB-JIRA-OAUTH): the host's two Jira OAuth routes of docs/sync.md ("Connecting Jira with OAuth"), as a
 * stub with no network: the start route skips Atlassian's consent page and comes straight back with a placeholder
 * code, and the callback calls neither `JiraOAuthClient::exchange()` nor `resolveSite()`. A real host does both, lets
 * the user pick the site, stores the tokens encrypted and refreshes them under a lock.
 *
 * DEMO ONLY, NOT A TEMPLATE (as {@see DemoClickUpOAuthController}): it checks no board permission, binds no tenant
 * and "connects" on a plain GET. The demo has no Jira provider (its sync is an in-memory ClickUp stand-in), so nothing
 * reads this connection; copy the recipe in docs/sync.md instead.
 */
final class DemoJiraOAuthController extends AbstractController
{
    public const CONNECTED = 'demo_jira_oauth_connected';

    private const PENDING = 'demo_jira_oauth_pending';

    private const TTL = 600;

    #[Route('/demo/jira/oauth/start', name: 'app_demo_jira_oauth_start', methods: ['GET'])]
    public function start(Request $request): RedirectResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED');
        $returnTo = (string) $request->query->get('returnTo', '');
        if (!OAuthReturnPath::isSafe($returnTo)) {
            throw new BadRequestHttpException('Unsafe return path.');
        }
        $state = OAuthState::create();
        $request->getSession()->set(self::PENDING, ['state' => $state->value, 'returnTo' => $returnTo, 'expires' => time() + self::TTL]);

        // A real host redirects to $jiraOAuth->authorizationUrl($clientId, $callbackUrl, $state).
        return $this->redirectToRoute('app_demo_jira_oauth_callback', ['code' => 'demo_code_placeholder', 'state' => $state->value]);
    }

    #[Route('/demo/jira/oauth/callback', name: 'app_demo_jira_oauth_callback', methods: ['GET'])]
    public function callback(Request $request): RedirectResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED');
        $session = $request->getSession();
        $pending = $session->get(self::PENDING);
        $session->remove(self::PENDING); // single use, whatever happens next
        if (!is_array($pending) || !is_string($pending['state'] ?? null) || !OAuthState::isValid($pending['state'])
            || ($pending['expires'] ?? 0) < time() || !OAuthState::fromString($pending['state'])->matches($request->query->get('state'))) {
            throw new BadRequestHttpException('The connection request expired or was not started here.');
        }

        // A real host: $grant = $jiraOAuth->exchange($clientId, $clientSecret, $code, $callbackUrl);
        // $site = $jiraOAuth->resolveSite($grant->toCredential('pending'), $chosenSiteUrl); then it encrypts and stores
        // $grant->accessToken(), $grant->refreshToken(), $grant->expiresAt and $site->credentialOptions().
        $session->set(self::CONNECTED, true);

        return $this->redirect((string) $pending['returnTo']);
    }
}
