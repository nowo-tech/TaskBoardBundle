<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Trello;

use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Provider\CredentialScheme;
use Nowo\TaskBoardBundle\Sync\Provider\ProviderCredential;

use function is_string;
use function preg_match;
use function trim;

/**
 * Since 3.19.0: what a Trello credential gives the adapter — the `Authorization` header. Only a `key_token` credential is
 * taken (any other scheme: `unsupported_credential`): the user token is the secret, the API key the `api_key` option.
 *
 * Trello's documented query parameters (`?key=…&token=…`) are never used: both values travel in the
 * `Authorization: OAuth oauth_consumer_key="<key>", oauth_token="<token>"` header, so neither can reach a logged URL, an
 * exception message, a stored address or a redirect `Location`. A key or token that is not made of the characters Trello
 * issues (so it could break the header) is refused. Pure functions.
 *
 * @internal used by {@see TrelloTaskProvider}
 */
final class TrelloAuthorization
{
    /** An API key (32 hex characters today; letters and digits, 16 to 64). */
    public const KEY_PATTERN = '/^[A-Za-z0-9]{16,64}$/D';

    /** A user token (64 hex characters, or `ATTA` + 64 hex; letters, digits, `_` and `-`, 16 to 256). */
    public const TOKEN_PATTERN = '/^[A-Za-z0-9_-]{16,256}$/D';

    /**
     * `OAuth oauth_consumer_key="<key>", oauth_token="<token>"`.
     *
     * @throws ProviderException `unsupported_credential` for another scheme, a missing or malformed key, or a token that
     *                           cannot be sent
     */
    public static function header(ProviderCredential $credential): string
    {
        if ($credential->scheme() !== CredentialScheme::KeyToken) {
            throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
        }
        $key   = $credential->options[CredentialScheme::OPTION_API_KEY] ?? null;
        $key   = is_string($key) ? trim($key) : '';
        $token = $credential->reveal();
        if (preg_match(self::KEY_PATTERN, $key) !== 1 || preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            throw new ProviderException(ProviderErrorCode::UnsupportedCredential);
        }

        return 'OAuth oauth_consumer_key="' . $key . '", oauth_token="' . $token . '"';
    }
}
