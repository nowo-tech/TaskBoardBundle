<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\Jira;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Sync\Content\RemoteContentSanitizer;

use function addcslashes;
use function array_fill;
use function array_slice;
use function count;
use function ctype_digit;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function ltrim;
use function max;
use function min;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_repeat;
use function strlen;
use function strpos;
use function strtr;
use function substr;
use function trim;

/**
 * Since 3.12.0: a Jira Cloud rich text (Atlassian Document Format, the `description` of an issue and the `body` of a
 * comment in REST API v3) as GitHub-flavoured Markdown, or as plain text (worklog comments).
 *
 * Security: ADF is JSON, never HTML, and the output is built from an allow-list of node and mark types. Every text is
 * escaped (Markdown punctuation and `<`), so a remote text can never open a link, an image, raw HTML or a block of its
 * own; link targets go through {@see RemoteContentSanitizer::isSafeUrl()} (http, https, mailto) and are percent-encoded
 * where they could end the target; code keeps its text inside a fence longer than any backtick run it holds. Unknown
 * nodes give their text only. The walk is bounded ({@see self::MAX_DEPTH}, {@see self::MAX_NODES}; table rows and cells
 * count too), and the result still passes through {@see RemoteContentSanitizer::markdown()} in the adapter. Stateless.
 *
 * Known limit (audit ZGV-I1): a code block inside a list item, a quote or a panel is indented, and
 * {@see RemoteContentSanitizer} only trusts fences at the start of a line, so a `<` in such code shows with a backslash
 * (`\<`). Safe, only less faithful; a code block at the top level keeps its text exactly.
 */
final readonly class JiraAdfRenderer
{
    /** The deepest node read (deeper content is left out). */
    public const MAX_DEPTH = 32;

    /** The most nodes one document is read for (the rest is left out). */
    public const MAX_NODES = 20_000;

    /** Every ASCII punctuation CommonMark gives a meaning to in running text, plus `&` (entities). */
    private const ESCAPED = '\\`*_[]<>|~#!&';

    private const INLINE_TYPES = ['text', 'hardBreak', 'mention', 'emoji', 'inlineCard', 'date', 'status', 'placeholder', 'mediaInline'];

    public function __construct(private RemoteContentSanitizer $sanitizer = new RemoteContentSanitizer())
    {
    }

    /** The document as Markdown ('' for anything that is not a document). A plain string (API v2 shape) is escaped text. */
    public function markdown(mixed $document): string
    {
        if (is_string($document)) {
            return $this->lineStarts($this->escape($document));
        }
        if (!is_array($document)) {
            return '';
        }
        $budget = self::MAX_NODES;

        return trim($this->blocks($this->children($document), 0, $budget));
    }

    /** The document's text, paragraphs on their own lines, no Markdown ('' for anything that is not a document). */
    public function plainText(mixed $document): string
    {
        if (is_string($document)) {
            return trim($document);
        }
        if (!is_array($document)) {
            return '';
        }
        $budget = self::MAX_NODES;

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $this->text($document, 0, $budget)));
    }

    /**
     * @param list<array<mixed>> $nodes
     */
    private function blocks(array $nodes, int $depth, int &$budget, string $glue = "\n\n"): string
    {
        $out = [];
        foreach ($nodes as $node) {
            $block = $this->block($node, $depth, $budget);
            if (trim($block) !== '') {
                $out[] = $block;
            }
        }

        return implode($glue, $out);
    }

    /**
     * @param array<mixed> $node
     */
    private function block(array $node, int $depth, int &$budget): string
    {
        if ($depth > self::MAX_DEPTH || --$budget < 0) {
            return '';
        }
        $type     = $this->type($node);
        $children = $this->children($node);
        $attrs    = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];

        return match ($type) {
            'paragraph'                  => $this->inline($children, $depth + 1, $budget),
            'heading'                    => str_repeat('#', min(6, max(1, is_numeric($attrs['level'] ?? null) ? (int) $attrs['level'] : 1))) . ' ' . $this->inline($children, $depth + 1, $budget),
            'bulletList', 'decisionList' => $this->listBlock($children, null, $depth + 1, $budget),
            'orderedList'                => $this->listBlock($children, is_numeric($attrs['order'] ?? null) ? max(0, min(999_999_999, (int) $attrs['order'])) : 1, $depth + 1, $budget),
            'taskList'                   => $this->listBlock($children, -1, $depth + 1, $budget),
            'blockquote', 'panel'        => $this->quote($this->blocks($children, $depth + 1, $budget)),
            'codeBlock'                  => $this->codeBlock($this->raw($children, $depth + 1, $budget), $attrs['language'] ?? null),
            'rule'                       => '---',
            'expand', 'nestedExpand'     => $this->expand($attrs['title'] ?? null, $this->blocks($children, $depth + 1, $budget)),
            'table'                      => $this->table($children, $depth + 1, $budget),
            'mediaSingle', 'mediaGroup'  => $this->blocks($children, $depth + 1, $budget, ' '),
            'media'                      => $this->media($attrs),
            'blockCard', 'embedCard'     => $this->card($attrs),
            default                      => in_array($type, self::INLINE_TYPES, true) ? $this->inline([$node], $depth, $budget) : $this->blocks($children, $depth + 1, $budget),
        };
    }

    /**
     * Inline nodes as one Markdown paragraph (a hard break is a backslash line break).
     *
     * @param list<array<mixed>> $nodes
     */
    private function inline(array $nodes, int $depth, int &$budget): string
    {
        $out = '';
        foreach ($nodes as $node) {
            if ($depth > self::MAX_DEPTH || --$budget < 0) {
                break;
            }
            $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
            $out .= match ($this->type($node)) {
                'text'        => $this->styled($this->string($node['text'] ?? null), is_array($node['marks'] ?? null) ? $node['marks'] : []),
                'hardBreak'   => "\\\n",
                'mention'     => '@' . $this->escape(ltrim($this->line($attrs['text'] ?? null), '@') ?: 'someone'),
                'emoji'       => $this->escape($this->line($attrs['text'] ?? null) ?: $this->line($attrs['shortName'] ?? null)),
                'inlineCard'  => $this->card($attrs),
                'date'        => $this->date($attrs['timestamp'] ?? null),
                'status'      => ($status = $this->line($attrs['text'] ?? null)) !== '' ? $this->escape('[' . $status . ']') : '',
                'mediaInline' => $this->media($attrs),
                'placeholder' => '',
                // An unknown inline node: its text, escaped, else its children's.
                default => isset($node['text']) ? $this->escape($this->string($node['text'])) : $this->inline($this->children($node), $depth + 1, $budget),
            };
        }

        return $this->lineStarts($out);
    }

    /**
     * A text node with its marks: code, strong, em, strike and link have a Markdown form; underline, colours and
     * sub / superscript keep their text only.
     *
     * @param array<mixed> $marks
     */
    private function styled(string $text, array $marks): string
    {
        if ($text === '') {
            return '';
        }
        $kinds = [];
        $href  = null;
        foreach ($marks as $mark) {
            $type         = is_array($mark) ? $this->type($mark) : '';
            $kinds[$type] = true;
            if ($type === 'link' && is_array($mark['attrs'] ?? null)) {
                $href = $this->safeUrl($this->string($mark['attrs']['href'] ?? null));
            }
        }
        if (trim($text) === '') {
            return isset($kinds['code']) ? $text : $this->escape($text);
        }
        $core  = trim($text);
        $start = (int) strpos($text, $core);
        $lead  = substr($text, 0, $start);
        $trail = substr($text, $start + strlen($core));
        $core  = isset($kinds['code']) ? $this->codeSpan($core) : $this->escape($core);
        foreach (['strong' => '**', 'em' => '*', 'strike' => '~~'] as $type => $wrap) {
            if (isset($kinds[$type])) {
                $core = $wrap . $core . $wrap;
            }
        }
        if ($href !== null) {
            $core = sprintf('[%s](%s)', $core, $href);
        }

        return $lead . $core . $trail;
    }

    /**
     * List items: `$start` null = bullets, -1 = tasks (`- [ ]` / `- [x]`), else ordered from `$start`. An item's other
     * lines are indented to its text, so nested lists and paragraphs stay inside it.
     *
     * @param list<array<mixed>> $items
     */
    private function listBlock(array $items, ?int $start, int $depth, int &$budget): string
    {
        $lines  = [];
        $number = $start ?? 0;
        foreach ($items as $item) {
            if (--$budget < 0) {
                break;
            }
            $children = $this->children($item);
            $attrs    = is_array($item['attrs'] ?? null) ? $item['attrs'] : [];
            $marker   = match (true) {
                $start === null => '- ',
                $start === -1   => ($attrs['state'] ?? null) === 'DONE' ? '- [x] ' : '- [ ] ',
                default         => $number++ . '. ',
            };
            $indent = str_repeat(' ', $start === -1 ? 2 : strlen($marker));
            $body   = $this->isInline($children) ? $this->inline($children, $depth + 1, $budget) : $this->blocks($children, $depth + 1, $budget, "\n");
            foreach (explode("\n", $body) as $index => $line) {
                $lines[] = $index === 0 ? $marker . $line : ($line === '' ? '' : $indent . $line);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * A GFM table: the first row is the header, cells are one line, missing cells are empty.
     *
     * @param list<array<mixed>> $rows
     */
    private function table(array $rows, int $depth, int &$budget): string
    {
        $table   = [];
        $columns = 0;
        foreach (array_slice($rows, 0, 1000) as $row) {
            $cells = [];
            // Audit ZGV-I2: rows and cells count against the node budget too.
            if (--$budget < 0) {
                break;
            }
            foreach (array_slice($this->children($row), 0, 100) as $cell) {
                if (--$budget < 0) {
                    break;
                }
                $text    = $this->blocks($this->children($cell), $depth + 2, $budget, ' ');
                $cells[] = trim((string) preg_replace('/\s*\\\\?\n\s*/', ' ', $text));
            }
            $columns = max($columns, count($cells));
            $table[] = $cells;
        }
        if ($table === [] || $columns === 0) {
            return '';
        }
        $lines = [];
        foreach ($table as $index => $cells) {
            $cells   = [...$cells, ...array_fill(0, $columns - count($cells), '')];
            $lines[] = '| ' . implode(' | ', $cells) . ' |';
            if ($index === 0) {
                $lines[] = '|' . str_repeat(' --- |', $columns);
            }
        }

        return implode("\n", $lines);
    }

    /** Every line behind `> ` (an empty line keeps the quote open). */
    private function quote(string $text): string
    {
        if (trim($text) === '') {
            return '';
        }
        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $lines[] = $line === '' ? '>' : '> ' . $line;
        }

        return implode("\n", $lines);
    }

    /** A collapsed section: its title in bold, then its content. */
    private function expand(mixed $title, string $content): string
    {
        $title = $this->line($title);

        return trim(($title !== '' ? '**' . $this->escape($title) . "**\n\n" : '') . $content);
    }

    /** A fence longer than any backtick run of the code (so no line of it closes the fence); the language is checked. */
    private function codeBlock(string $code, mixed $language): string
    {
        $fence    = str_repeat('`', max(3, $this->longestTickRun($code) + 1));
        $language = is_string($language) && preg_match('/^[A-Za-z0-9_+#.-]{1,32}$/D', $language) === 1 ? $language : '';

        return $fence . $language . "\n" . rtrim($code, "\n") . "\n" . $fence;
    }

    private function codeSpan(string $text): string
    {
        $ticks = str_repeat('`', $this->longestTickRun($text) + 1);

        return str_contains($text, '`') ? $ticks . ' ' . $text . ' ' . $ticks : $ticks . $text . $ticks;
    }

    private function longestTickRun(string $text): int
    {
        preg_match_all('/`+/', $text, $runs);
        $longest = 0;
        foreach ($runs[0] as $run) {
            $longest = max($longest, strlen($run));
        }

        return $longest;
    }

    /**
     * A file of the issue shown in the text: Jira gives a media id, not an address, so only its name stays (the file
     * itself is copied with the issue's attachments). An external image keeps its (safe) address.
     *
     * @param array<mixed> $attrs
     */
    private function media(array $attrs): string
    {
        $alt = $this->line($attrs['alt'] ?? null);
        if (($attrs['type'] ?? null) === 'external' && ($url = $this->safeUrl($this->string($attrs['url'] ?? null))) !== null && preg_match('#^https?://#i', $url) === 1) {
            return sprintf('![%s](%s)', $this->escape($alt), $url);
        }

        return $this->escape('[' . ($alt !== '' ? $alt : 'attachment') . ']');
    }

    /**
     * A smart link: the address as a link to itself when it is safe, nothing otherwise.
     *
     * @param array<mixed> $attrs
     */
    private function card(array $attrs): string
    {
        $url = $this->safeUrl($this->string($attrs['url'] ?? null));

        return $url === null ? '' : sprintf('[%s](%s)', $this->escape($this->string($attrs['url'] ?? null)), $url);
    }

    /** A date node (milliseconds since the epoch) as `Y-m-d` in UTC. */
    private function date(mixed $timestamp): string
    {
        $value = $this->string($timestamp);
        if (!ctype_digit($value) || strlen($value) > 15 || strlen($value) < 4) {
            return '';
        }

        return (new DateTimeImmutable('@' . substr($value, 0, -3)))->format('Y-m-d');
    }

    /**
     * The text of code: text nodes as they are, a hard break as a line feed.
     *
     * @param list<array<mixed>> $nodes
     */
    private function raw(array $nodes, int $depth, int &$budget): string
    {
        $out = '';
        foreach ($nodes as $node) {
            if ($depth > self::MAX_DEPTH || --$budget < 0) {
                break;
            }
            $out .= $this->type($node) === 'hardBreak' ? "\n" : $this->string($node['text'] ?? null);
        }

        return $out;
    }

    /**
     * Plain text of any node: text nodes, a line feed after each block.
     *
     * @param array<mixed> $node
     */
    private function text(array $node, int $depth, int &$budget): string
    {
        if ($depth > self::MAX_DEPTH || --$budget < 0) {
            return '';
        }
        $type  = $this->type($node);
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        if ($type === 'text') {
            return $this->string($node['text'] ?? null);
        }
        if ($type === 'hardBreak') {
            return "\n";
        }
        if (in_array($type, ['mention', 'emoji', 'status'], true)) {
            return $this->line($attrs['text'] ?? null);
        }
        $out = '';
        foreach ($this->children($node) as $child) {
            $out .= $this->text($child, $depth + 1, $budget);
        }

        return in_array($type, self::INLINE_TYPES, true) || $type === 'doc' ? $out : $out . "\n";
    }

    /**
     * @param list<array<mixed>> $nodes
     */
    private function isInline(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if (!in_array($this->type($node), self::INLINE_TYPES, true)) {
                return false;
            }
        }

        return true;
    }

    /** Markdown punctuation and `<` escaped: the text shows as it is and never becomes markup. */
    private function escape(string $text): string
    {
        return addcslashes($text, self::ESCAPED);
    }

    /**
     * A line that would start a block (`-`, `+`, `=`, `1.`, `1)`) keeps its text: the marker's punctuation is escaped
     * (a backslash before a digit would show).
     */
    private function lineStarts(string $text): string
    {
        $text = (string) preg_replace('/^([ \t]*)([-+=])/m', '$1\\\\$2', $text);

        return (string) preg_replace('/^([ \t]*\d{1,9})([.)])/m', '$1\\\\$2', $text);
    }

    /**
     * The target of a link, or null when the scheme is refused or it holds a control character. White space and the
     * characters that would end the target are percent-encoded.
     */
    private function safeUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1 || !$this->sanitizer->isSafeUrl($url)) {
            return null;
        }

        return strtr($url, [' ' => '%20', '(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E', '"' => '%22', '\\' => '%5C', '`' => '%60']);
    }

    /**
     * @param array<mixed> $node
     *
     * @return list<array<mixed>>
     */
    private function children(array $node): array
    {
        $children = [];
        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (is_array($child)) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * @param array<mixed> $node
     */
    private function type(array $node): string
    {
        return is_string($node['type'] ?? null) ? $node['type'] : '';
    }

    /** A one-line text: controls and white space runs collapsed. */
    private function line(mixed $value): string
    {
        return $this->sanitizer->line($this->string($value), 255);
    }

    private function string(mixed $value): string
    {
        return is_string($value) || is_numeric($value) ? (string) $value : '';
    }
}
