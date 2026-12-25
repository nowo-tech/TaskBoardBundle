<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;

use function file_get_contents;
use function preg_match_all;

use const PREG_SET_ORDER;

/**
 * Since 3.25.1: the provider browsers (import plan tree, connection containers) have their own `nowo-task-browse-tree`
 * block, so the tree-fold's `.nowo-task-tree__toggle` (a fixed 1.5rem square) never shrinks their text buttons.
 */
final class BrowseTreeCssTest extends TestCase
{
    private string $css;

    protected function setUp(): void
    {
        $this->css = (string) file_get_contents(__DIR__ . '/../../src/Resources/public/css/task-board.css');
    }

    public function testTheBrowserToggleHasItsOwnRule(): void
    {
        self::assertMatchesRegularExpression('/\.nowo-task-browse-tree__toggle\s*\{/', $this->css);
    }

    public function testNoBrowserRuleSharesTheFoldsFixedSize(): void
    {
        preg_match_all('/([^{}]*\.nowo-task-browse-tree[^{}]*)\{([^}]*)\}/', $this->css, $rules, PREG_SET_ORDER);
        self::assertNotEmpty($rules);
        foreach ($rules as $rule) {
            self::assertDoesNotMatchRegularExpression('/(?:^|[;\s])(?:width|height)\s*:/', $rule[2], $rule[1]);
            self::assertStringNotContainsString('nowo-task-tree__', $rule[1]);
        }
    }

    public function testTheFoldRuleDoesNotTargetTheBrowserBlock(): void
    {
        self::assertDoesNotMatchRegularExpression('/\.nowo-task-tree__toggle[^{]*nowo-task-browse-tree|nowo-task-browse-tree[^{]*\.nowo-task-tree__toggle/', $this->css);
    }
}
