<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider;

/**
 * Since 3.1.0 (ClickUp OAuth, CU-1): how a provider adapter sends a {@see ProviderCredential}, read from its
 * `options['scheme']`. A credential without the option is a personal token (the 1.23 behaviour). An adapter refuses
 * any other value with `ProviderErrorCode::UnsupportedCredential`.
 */
enum CredentialScheme: string
{
    /** The option key in {@see ProviderCredential::$options}. */
    public const OPTION = 'scheme';

    /** Since 3.12.0: the option holding the site origin of a {@see self::Basic} credential (`https://<site>.atlassian.net`). */
    public const OPTION_SITE = 'site';

    /** Since 3.12.0: the option holding the account e-mail of a {@see self::Basic} credential (redacted in debug output). */
    public const OPTION_EMAIL = 'email';

    /**
     * Since 3.18.0 (TB-JIRA-OAUTH): the option holding the Jira Cloud id of an {@see self::OAuth} Jira credential (a UUID
     * the host got from `JiraOAuthClient::resolveSite()`, never typed by a user); the credential keeps
     * {@see self::OPTION_SITE} too.
     */
    public const OPTION_CLOUD_ID = 'cloud_id';

    /** Since 3.19.0 (Trello): the option holding the API key of a {@see self::KeyToken} credential (redacted in debug output). */
    public const OPTION_API_KEY = 'api_key';

    /** A personal API token pasted by a user (ClickUp: `pk_…`, sent as is in `Authorization`). */
    case Personal = 'personal';

    /**
     * An OAuth 2 access token (sent as `Authorization: Bearer <token>`). Since 3.18.0 Jira takes it too, with the
     * options {@see self::OPTION_SITE} and {@see self::OPTION_CLOUD_ID}.
     */
    case OAuth = 'oauth';

    /**
     * Since 3.12.0 (Jira Cloud): an API token sent as `Authorization: Basic base64(<email>:<token>)`. The credential's
     * non-secret options {@see self::OPTION_SITE} and {@see self::OPTION_EMAIL} name the site and the account.
     */
    case Basic = 'basic';

    /**
     * Since 3.19.0 (Trello): an API key plus a user token. The token is the credential's secret; the key is the non-secret
     * option {@see self::OPTION_API_KEY}. The Trello adapter sends both in the `Authorization: OAuth oauth_consumer_key="…",
     * oauth_token="…"` header — never as query parameters, so neither can reach a logged URL.
     */
    case KeyToken = 'key_token';
}
