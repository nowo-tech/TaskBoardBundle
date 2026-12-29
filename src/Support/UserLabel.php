<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Support;

use Closure;

use function in_array;
use function is_scalar;
use function is_string;
use function method_exists;
use function sprintf;
use function str_contains;
use function trim;
use function ucfirst;

/**
 * Since 1.16: the name of a user.
 *
 * Since 3.34.0 (owner decision 2026-12-28: a co-member's e-mail is shown only to that member): {@see self::display()} is
 * the label for anything another person sees (HTML, JSON, activity, snapshots); {@see self::of()} keeps the e-mail
 * fallback for internal matching only and never reaches output (PHPStan forbids it in the output layers).
 */
final class UserLabel
{
    /**
     * Internal matching only (import, people mapping, sorting): display name, full name, e-mail, username, user
     * identifier, else "#id". Never shown: use {@see self::display()} for output.
     */
    public static function of(object $user): string
    {
        foreach (['displayName', 'fullName', 'email', 'username', 'userIdentifier'] as $name) {
            $value = self::read($user, $name);
            if ($value !== null) {
                return $value;
            }
        }

        return self::idLabel($user);
    }

    /**
     * Since 3.34.0: the label shown for a user: display name, full name, the username only when it holds no "@", else
     * "#id". Never an e-mail nor the user identifier.
     */
    public static function display(object $user): string
    {
        foreach (['displayName', 'fullName'] as $name) {
            $value = self::read($user, $name);
            if ($value !== null) {
                return $value;
            }
        }
        $username = self::read($user, 'username');
        if ($username !== null && !str_contains($username, '@')) {
            return $username;
        }

        return self::idLabel($user);
    }

    /**
     * Since 3.34.0: the name of a user others may see — display name, else full name; null when it has neither (an
     * unnamed member). Never an e-mail, a username nor an id.
     */
    public static function name(object $user): ?string
    {
        return self::read($user, 'displayName') ?? self::read($user, 'fullName');
    }

    /**
     * Since 1.16.1: a person picker option. Since 3.34.0 the name only ({@see self::display()}), no e-mail; a picker tells
     * two people with the same name apart with {@see self::options()} or {@see self::choiceLabel()}.
     */
    public static function option(object $user): string
    {
        return self::display($user);
    }

    /**
     * Since 3.34.0 (Q7): the picker labels of the users, in their order: the name, and a second, third… person with a
     * name already listed gets " (#2)", " (#3)"… (a running number, as the column choices do).
     *
     * @template K of array-key
     *
     * @param iterable<K, object> $users
     *
     * @return array<K, string>
     */
    public static function options(iterable $users): array
    {
        $labels = [];
        foreach ($users as $key => $user) {
            $labels[$key] = self::unique(self::display($user), $labels);
        }

        return $labels;
    }

    /**
     * Since 3.34.0 (Q7): `$label`, or `$label (#n)` with the first n from 2 not in `$taken` yet.
     *
     * @param array<array-key, string> $taken
     */
    public static function unique(string $label, array $taken): string
    {
        $unique = $label;
        for ($n = 2; in_array($unique, $taken, true); ++$n) {
            $unique = sprintf('%s (#%d)', $label, $n);
        }

        return $unique;
    }

    /**
     * Since 3.34.0 (Q7): a form `choice_label` callable that numbers people with the same name ({@see self::unique()}).
     * Its memory belongs to one form build (a new closure per call), never to a service: worker-safe.
     *
     * @return Closure(object, int|string, string): string
     */
    public static function choiceLabel(): Closure
    {
        /** @var array<string, string> $byValue */
        $byValue = [];

        return static function (object $user, int|string $key, string $value) use (&$byValue): string {
            return $byValue[$value] ??= self::unique(self::display($user), $byValue);
        };
    }

    private static function read(object $user, string $name): ?string
    {
        $getter = 'get' . ucfirst($name);
        $value  = method_exists($user, $getter) ? $user->{$getter}() : ($user->{$name} ?? null);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function idLabel(object $user): string
    {
        $id = method_exists($user, 'getId') ? $user->getId() : null;

        return '#' . (is_scalar($id) ? (string) $id : '?');
    }
}
