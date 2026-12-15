<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\ClientApi\WebUrl;

use Nowo\TaskBoardBundle\ClientApi\Model\TaskBoardWebUrlTarget;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\NullTaskBoardWebUrlResolver;
use Nowo\TaskBoardBundle\ClientApi\WebUrl\TaskBoardWebUrls;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;

/** Since 3.20.0: the URL checks of the client API's `webUrl` (ChatKit 2.18.1 ZKA-L1 hardening, https only). */
final class TaskBoardWebUrlsTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function urls(): iterable
    {
        yield 'https' => ['https://app.example/t/1', true];
        yield 'upper-case scheme' => ['HTTPS://app.example/t/1', true];
        yield 'punycode host' => ['https://xn--80ak6aa92e.com/x', true];
        yield 'at after the host' => ['https://app.example/u/@me?x=a@b#c@d', true];
        yield 'http' => ['http://app.example/t/1', false];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'relative' => ['/t/1', false];
        yield 'empty' => ['', false];
        yield 'no host' => ['https:///t', false];
        yield 'backslash' => ['https://evil.example\\good.example/', false];
        yield 'space' => ['https://app.example/a b', false];
        yield 'tab' => ["https://app.example/a\tb", false];
        yield 'nul' => ["https://app.example/a\0b", false];
        yield 'del' => ["https://app.example/a\x7Fb", false];
        yield 'rtl override' => ["https://app.example/\u{202E}gnp.exe", false];
        yield 'line separator' => ["https://app.example/\u{2028}", false];
        yield 'next line' => ["https://app.example/\u{0085}", false];
        yield 'no-break space' => ["https://app.example/\u{00A0}", false];
        yield 'invalid utf-8' => ["https://app.example/\xC3\x28", false];
        yield 'homoglyph host' => ["https://\u{0430}\u{0440}\u{0440}\u{04CF}\u{0435}.com/", false];
        yield 'percent host' => ['https://app%2Eexample/', false];
        yield 'user info' => ['https://good.example@evil.example/', false];
        yield 'user and password' => ['https://u:p@app.example/', false];
        yield 'too long' => ['https://app.example/' . str_repeat('a', TaskBoardWebUrls::MAX_LENGTH), false];
        yield 'unparsable' => ['https://:80', false];
    }

    #[DataProvider('urls')]
    public function testIsAcceptable(string $url, bool $expected): void
    {
        self::assertSame($expected, TaskBoardWebUrls::isAcceptable($url));
    }

    public function testACommentIsItsTasksUrlWithItsAnchor(): void
    {
        self::assertSame('https://app.example/t/1#nowo-task-comment-c9', TaskBoardWebUrls::comment('https://app.example/t/1', 'c9'));
        self::assertSame('https://app.example/t/1#nowo-task-comment-c9', TaskBoardWebUrls::comment('https://app.example/t/1#history', 'c9'));
        self::assertNull(TaskBoardWebUrls::comment(null, 'c9'));
        self::assertNull(TaskBoardWebUrls::comment('https://app.example/t/1', "c\u{202E}9"));
    }

    public function testTheDefaultResolverHasNoUrl(): void
    {
        self::assertNull((new NullTaskBoardWebUrlResolver())->urlFor(new TaskBoardWebUrlTarget(TaskBoardWebUrlTarget::BOARD, 'u1', 'b1')));
    }
}
