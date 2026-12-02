<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use Nowo\TaskBoardBundle\Sync\Content\RemoteContentSanitizer;
use Nowo\TaskBoardBundle\Sync\Provider\Jira\JiraAdfRenderer;
use PHPUnit\Framework\TestCase;

use function array_fill;
use function array_map;
use function is_string;
use function str_repeat;
use function strlen;

/**
 * Since 3.12.0: Atlassian Document Format to Markdown — every node and mark the renderer knows, and that no remote text
 * becomes markup (HTML, links, images, blocks), whatever it holds.
 */
final class JiraAdfRendererTest extends TestCase
{
    public function testBlocks(): void
    {
        $doc = $this->doc(
            ['type' => 'heading', 'attrs' => ['level' => 9], 'content' => [$this->text('Title')]],
            ['type' => 'heading', 'content' => [$this->text('Plain')]],
            ['type' => 'paragraph', 'content' => [$this->text('a'), ['type' => 'hardBreak'], $this->text('- not a list')]],
            ['type' => 'orderedList', 'attrs' => ['order' => 3], 'content' => [
                $this->item($this->paragraph('three')),
                $this->item($this->paragraph('four'), ['type' => 'bulletList', 'content' => [$this->item($this->paragraph('nested'))]]),
            ]],
            ['type' => 'taskList', 'content' => [
                ['type' => 'taskItem', 'attrs' => ['state' => 'DONE'], 'content' => [$this->text('shipped')]],
                ['type' => 'taskItem', 'attrs' => ['state' => 'TODO'], 'content' => [$this->text('pending')]],
            ]],
            ['type' => 'decisionList', 'content' => [['type' => 'decisionItem', 'content' => [$this->text('agreed')]]]],
            ['type' => 'blockquote', 'content' => [$this->paragraph('quoted'), $this->paragraph('twice')]],
            ['type' => 'panel', 'attrs' => ['panelType' => 'info'], 'content' => []],
            ['type' => 'rule'],
            ['type' => 'expand', 'attrs' => ['title' => 'More *here*'], 'content' => [$this->paragraph('hidden')]],
            ['type' => 'nestedExpand', 'content' => [$this->paragraph('untitled')]],
            ['type' => 'codeBlock', 'attrs' => ['language' => 'bad lang!'], 'content' => [$this->text("a ``` b\n````"), ['type' => 'hardBreak'], ['type' => 'text', 'text' => 'c']]],
            ['type' => 'table', 'content' => [
                ['type' => 'tableRow', 'content' => [['type' => 'tableHeader', 'content' => [$this->paragraph('A')]], ['type' => 'tableHeader', 'content' => [$this->paragraph('B | C')]]]],
                ['type' => 'tableRow', 'content' => [['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [$this->text('x'), ['type' => 'hardBreak'], $this->text('y')]]]]]],
            ]],
            ['type' => 'table', 'content' => [['type' => 'tableRow']]],
            ['type' => 'mediaGroup', 'content' => [['type' => 'media', 'attrs' => ['type' => 'file', 'id' => 'm1']], ['type' => 'media', 'attrs' => ['type' => 'external', 'url' => 'https://example.test/a b.png', 'alt' => 'pic']], ['type' => 'media', 'attrs' => ['type' => 'external', 'url' => 'mailto:x@example.test']]]],
            ['type' => 'blockCard', 'attrs' => ['url' => 'https://example.test/card']],
            ['type' => 'embedCard', 'attrs' => ['url' => 'javascript:alert(1)']],
            ['type' => 'unknownBlock', 'content' => [$this->paragraph('kept')]],
            ['type' => 'text', 'text' => 'loose text'],
            'not a node',
        );
        $expected = <<<'MD'
            ###### Title

            # Plain

            a\
            \- not a list

            3. three
            4. four
               - nested

            - [x] shipped
            - [ ] pending

            - agreed

            > quoted
            >
            > twice

            ---

            **More \*here\***

            hidden

            untitled

            `````
            a ``` b
            ````
            c
            `````

            | A | B \| C |
            | --- | --- |
            | x y |  |

            \[attachment\] ![pic](https://example.test/a%20b.png) \[attachment\]

            [https://example.test/card](https://example.test/card)

            kept

            loose text
            MD;
        self::assertSame($expected, (new JiraAdfRenderer())->markdown($doc));
    }

    public function testInlineMarksAndNodes(): void
    {
        $doc = $this->doc(['type' => 'paragraph', 'content' => [
            $this->text(' bold ', ['strong']),
            $this->text('em', ['em', 'underline', ['type' => 'textColor', 'attrs' => ['color' => '#f00']]]),
            $this->text(' '),
            $this->text('gone', ['strike']),
            $this->text(' '),
            $this->text('a`b', ['code']),
            $this->text('   ', ['code']),
            $this->text('   ', ['strong']),
            $this->text('site', [['type' => 'link', 'attrs' => ['href' => 'https://example.test/a(b) c']]]),
            $this->text('x', [['type' => 'link', 'attrs' => ['href' => "https://example.test/a\x01b"]]]),
            $this->text('', ['strong']),
            ['type' => 'mention', 'attrs' => ['id' => 'a', 'text' => '@User 2']],
            ['type' => 'mention', 'attrs' => []],
            ['type' => 'emoji', 'attrs' => ['shortName' => ':smile:']],
            ['type' => 'emoji', 'attrs' => ['shortName' => ':x:', 'text' => '😀']],
            ['type' => 'inlineCard', 'attrs' => ['url' => 'https://example.test/i']],
            ['type' => 'date', 'attrs' => ['timestamp' => '1793500000000']],
            ['type' => 'date', 'attrs' => ['timestamp' => 'x']],
            ['type' => 'status', 'attrs' => ['text' => 'In progress']],
            ['type' => 'status', 'attrs' => []],
            ['type' => 'placeholder', 'attrs' => ['text' => 'Type here']],
            ['type' => 'mediaInline', 'attrs' => ['alt' => 'doc.pdf']],
            ['type' => 'futureInline', 'text' => '<i>'],
            ['type' => 'futureWrapper', 'content' => [$this->text('inner')]],
        ]]);
        self::assertSame(
            '**bold** *em* ~~gone~~ `` a`b ``      [site](https://example.test/a%28b%29%20c)x@User 2@someone:smile:😀[https://example.test/i](https://example.test/i)2026-11-01\\[In progress\\]\\[doc.pdf\\]\\<i\\>inner',
            (new JiraAdfRenderer())->markdown($doc),
        );
    }

    public function testNoRemoteTextBecomesMarkup(): void
    {
        $attacks = [
            '<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '[x](javascript:alert(1))', '![x](https://evil.test/p.png)',
            "[x]: javascript:alert(1)\n", '# heading', '1. list', '> quote', '`code`', '***', '| a | b |', '&lt;b&gt;', "x\n===",
        ];
        $renderer  = new JiraAdfRenderer();
        $sanitizer = new RemoteContentSanitizer();
        foreach ($attacks as $attack) {
            $markdown = $sanitizer->markdown($renderer->markdown($this->doc($this->paragraph($attack))), 1000);
            self::assertDoesNotMatchRegularExpression('/(?<!\\\\)</', $markdown, $attack);
            self::assertDoesNotMatchRegularExpression('/(?<!\\\\)[\[\]`*#|>&]/', $markdown, $attack . ': ' . $markdown);
        }
        // A link to anything but http, https or mailto keeps its label only.
        self::assertSame('label', $renderer->markdown($this->doc(['type' => 'paragraph', 'content' => [$this->text('label', [['type' => 'link', 'attrs' => ['href' => 'data:text/html,x']]])]])));
        // Code cannot close its fence: the fence is longer than any backtick run.
        self::assertSame("````\n```\n<b>\n````", $renderer->markdown($this->doc(['type' => 'codeBlock', 'content' => [$this->text("```\n<b>")]])));
    }

    public function testShapesAndBounds(): void
    {
        $renderer = new JiraAdfRenderer();
        self::assertSame('', $renderer->markdown(null));
        self::assertSame('', $renderer->markdown(12));
        self::assertSame('\\- a \\*b\\*', $renderer->markdown('- a *b*'), 'a plain string (v2) is escaped text');
        self::assertSame('2026\\. year', $renderer->markdown('2026. year'), 'the dot is escaped, never the digits');
        self::assertSame('', $renderer->markdown(['type' => 'doc', 'content' => 'x']));

        $deep = $this->paragraph('bottom');
        for ($i = 0; $i < JiraAdfRenderer::MAX_DEPTH + 5; ++$i) {
            $deep = ['type' => 'blockquote', 'content' => [$deep]];
        }
        self::assertStringNotContainsString('bottom', $renderer->markdown($this->doc($deep)), 'too deep: left out');
        self::assertStringNotContainsString('bottom', $renderer->plainText($this->doc($deep)));

        $many = $renderer->markdown($this->doc(...array_fill(0, JiraAdfRenderer::MAX_NODES, $this->paragraph('x'))));
        self::assertLessThan(JiraAdfRenderer::MAX_NODES * 3, strlen($many), 'the node budget');
        $list = $renderer->markdown($this->doc(['type' => 'bulletList', 'content' => array_fill(0, JiraAdfRenderer::MAX_NODES + 10, $this->item($this->paragraph('i')))]));
        self::assertLessThan((JiraAdfRenderer::MAX_NODES + 10) * 4, strlen($list));
        $inline = $renderer->markdown($this->doc(['type' => 'paragraph', 'content' => array_fill(0, JiraAdfRenderer::MAX_NODES + 10, $this->text('i'))]));
        self::assertLessThan(JiraAdfRenderer::MAX_NODES, strlen($inline), 'inline nodes count too');
        // Audit ZGV-I2: empty rows and cells count against the budget too.
        $rows = $renderer->markdown($this->doc(['type' => 'table', 'content' => array_fill(0, 1000, ['type' => 'tableRow', 'content' => array_fill(0, 100, ['type' => 'tableCell'])])]));
        self::assertLessThan(JiraAdfRenderer::MAX_NODES * 4, strlen($rows), 'the node budget stops the table');
        $code = $renderer->markdown($this->doc(['type' => 'codeBlock', 'content' => array_fill(0, JiraAdfRenderer::MAX_NODES + 10, $this->text('c'))]));
        self::assertLessThan(JiraAdfRenderer::MAX_NODES + 10, strlen($code));
    }

    public function testPlainText(): void
    {
        $renderer = new JiraAdfRenderer();
        self::assertSame('', $renderer->plainText(null));
        self::assertSame('as is', $renderer->plainText(' as is '));
        self::assertSame("One *two*\nthree @User 2 😀 [x]\n\nlist", $renderer->plainText($this->doc(
            ['type' => 'paragraph', 'content' => [$this->text('One '), $this->text('*two*', ['strong']), ['type' => 'hardBreak'], $this->text('three '), ['type' => 'mention', 'attrs' => ['text' => '@User 2']], $this->text(' '), ['type' => 'emoji', 'attrs' => ['text' => '😀']], $this->text(' [x]')]],
            ['type' => 'rule'],
            ['type' => 'rule'],
            ['type' => 'bulletList', 'content' => [$this->item($this->paragraph('list'))]],
        )));
        self::assertSame(str_repeat('x', 3), $renderer->plainText($this->doc($this->paragraph('xxx'))));
    }

    /**
     * @param array<mixed>|string ...$content
     *
     * @return array<string, mixed>
     */
    private function doc(array|string ...$content): array
    {
        return ['type' => 'doc', 'version' => 1, 'content' => $content];
    }

    /**
     * @return array<string, mixed>
     */
    private function paragraph(string $text): array
    {
        return ['type' => 'paragraph', 'content' => [$this->text($text)]];
    }

    /**
     * @param array<mixed> ...$content
     *
     * @return array<string, mixed>
     */
    private function item(array ...$content): array
    {
        return ['type' => 'listItem', 'content' => $content];
    }

    /**
     * @param list<array<string, mixed>|string> $marks
     *
     * @return array<string, mixed>
     */
    private function text(string $text, array $marks = []): array
    {
        $node = ['type' => 'text', 'text' => $text];
        if ($marks !== []) {
            $node['marks'] = array_map(static fn (string|array $mark): array => is_string($mark) ? ['type' => $mark] : $mark, $marks);
        }

        return $node;
    }
}
