<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Support;

use Nowo\TaskBoardBundle\Support\UserLabel;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * 1.16.1: the people dialog lists a person by name. Since 3.34.0 (owner decision 2026-12-28) no label shown to another
 * person is an e-mail: display() and the picker options are the name only, numbered for duplicates (Q7); of() keeps the
 * e-mail fallback for internal matching.
 */
final class UserLabelTest extends TestCase
{
    public function testOptionShowsTheNameOnly(): void
    {
        $user              = new stdClass();
        $user->displayName = 'Ada Lovelace';
        $user->email       = 'ada@example.com';

        self::assertSame('Ada Lovelace', UserLabel::of($user));
        self::assertSame('Ada Lovelace', UserLabel::option($user));
        self::assertSame('Ada Lovelace', UserLabel::display($user));
    }

    public function testWithoutANameTheEmailIsForMatchingOnly(): void
    {
        $user        = new stdClass();
        $user->email = 'ada@example.com';

        self::assertSame('ada@example.com', UserLabel::of($user));
        self::assertSame('#?', UserLabel::option($user));
        self::assertSame('#?', UserLabel::display($user));
    }

    public function testDisplayOrder(): void
    {
        $full           = new stdClass();
        $full->fullName = ' Ada King ';
        $full->username = 'ada';
        self::assertSame('Ada King', UserLabel::display($full));

        $user           = new stdClass();
        $user->username = 'ada';
        self::assertSame('ada', UserLabel::display($user));
        self::assertSame('#?', UserLabel::display(new stdClass()));

        $mailLike = new class {
            public string $username = 'ada@example.com';

            public string $userIdentifier = 'ada@example.com';

            public function getId(): int
            {
                return 7;
            }
        };
        self::assertSame('#7', UserLabel::display($mailLike));
        self::assertSame('ada@example.com', UserLabel::of($mailLike));
    }

    public function testDuplicateNamesAreNumberedInAPicker(): void
    {
        $ana              = new stdClass();
        $ana->displayName = 'Ana';
        $bob              = new stdClass();
        $bob->displayName = 'Bob';

        self::assertSame(['a' => 'Ana', 'b' => 'Bob', 'c' => 'Ana (#2)', 'd' => 'Ana (#3)'], UserLabel::options(['a' => $ana, 'b' => $bob, 'c' => $ana, 'd' => clone $ana]));
        self::assertSame('Ana', UserLabel::unique('Ana', ['Bob']));
        self::assertSame('Ana (#3)', UserLabel::unique('Ana', ['Ana', 'Ana (#2)']));

        $label = UserLabel::choiceLabel();
        self::assertSame('Ana', $label($ana, 0, '1'));
        self::assertSame('Ana (#2)', $label(clone $ana, 1, '2'));
        // The same choice asked again keeps its label.
        self::assertSame('Ana', $label($ana, 0, '1'));
        self::assertSame('Bob', $label($bob, 2, '3'));
        // A new closure starts afresh (no state shared between form builds).
        self::assertSame('Ana', UserLabel::choiceLabel()($ana, 1, '2'));
    }
}
