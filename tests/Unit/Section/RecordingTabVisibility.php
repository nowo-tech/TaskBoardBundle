<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Section;

use Nowo\TaskBoardBundle\Section\TaskSectionViewer;
use Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface;

use function in_array;

/**
 * Since 3.8.0: a tab visibility check of the tests that records the keys asked.
 */
final class RecordingTabVisibility implements TaskTabVisibilityInterface
{
    /** @var list<string> */
    public array $asked = [];

    /**
     * @param list<string> $allowed
     */
    public function __construct(private readonly bool $all, private readonly array $allowed)
    {
    }

    public function isTabVisible(string $tabKey, TaskSectionViewer $viewer): bool
    {
        $this->asked[] = $tabKey;

        return $this->all || in_array($tabKey, $this->allowed, true);
    }
}
