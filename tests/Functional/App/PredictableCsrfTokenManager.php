<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Closure;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * CSRF token manager of the functional kernel: the token of id X is "csrf-X", so tests post the token of the action
 * they call (and a wrong one to assert the refusal) without scraping it from the page.
 */
final class PredictableCsrfTokenManager implements CsrfTokenManagerInterface
{
    /** A test's hook, run when a token is checked (to change the world between a controller's checks and its write). */
    public static ?Closure $onValidate = null;

    public static function value(string $tokenId): string
    {
        return 'csrf-' . $tokenId;
    }

    public function getToken(string $tokenId): CsrfToken
    {
        return new CsrfToken($tokenId, self::value($tokenId));
    }

    public function refreshToken(string $tokenId): CsrfToken
    {
        return $this->getToken($tokenId);
    }

    public function removeToken(string $tokenId): ?string
    {
        return null;
    }

    public function isTokenValid(CsrfToken $token): bool
    {
        if (self::$onValidate instanceof Closure) {
            (self::$onValidate)();
        }

        return $token->getValue() === self::value($token->getId());
    }
}
