<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\OAuth;

/**
 * Since 3.1.0 (CU-1): why an OAuth connection failed. Each code has one fixed English message and a translation key
 * `task_board.sync.oauth.error.<value>` (for the host's callback page).
 */
enum OAuthErrorCode: string
{
    /** The user refused on the consent screen, or the callback carried no code (raised by the host's callback). */
    case Denied = 'oauth_denied';

    /** The callback's `state` is missing, malformed, expired or not the stored one (raised by the host's callback). */
    case StateInvalid = 'oauth_state_invalid';

    /** The provider did not exchange the code for a token. */
    case ExchangeFailed = 'oauth_exchange_failed';

    /** The provider refused the access token (HTTP 401). */
    case TokenRejected = 'oauth_token_rejected';

    /** Since ZBT-L2: the provider asked to slow down while connecting (HTTP 429); nothing waits, the user retries later. */
    case RateLimited = 'oauth_rate_limited';

    /**
     * Since 3.18.0 (Jira OAuth): the provider refused the refresh token (Atlassian `invalid_grant`: unknown, expired
     * after 90 idle days, already rotated, or the user removed the app). The user connects again.
     */
    case RefreshRejected = 'oauth_refresh_rejected';

    /** Since 3.18.0 (Jira OAuth): the refresh did not complete (transport, server error, bad answer); retry later. */
    case RefreshFailed = 'oauth_refresh_failed';

    /** Since 3.18.0 (Jira OAuth): the token cannot reach the chosen Jira site (not among its accessible resources). */
    case SiteNotAccessible = 'oauth_site_not_accessible';

    public function message(): string
    {
        return match ($this) {
            self::Denied            => 'The connection was not authorised.',
            self::StateInvalid      => 'The connection request expired or was not started here.',
            self::ExchangeFailed    => 'The provider did not complete the connection.',
            self::TokenRejected     => 'The provider refused the connection token.',
            self::RateLimited       => 'The provider is busy. Try connecting again in a minute.',
            self::RefreshRejected   => 'The provider no longer accepts this connection. Connect again.',
            self::RefreshFailed     => 'The provider did not renew the connection. Try again later.',
            self::SiteNotAccessible => 'The connection cannot reach this site.',
        };
    }
}
