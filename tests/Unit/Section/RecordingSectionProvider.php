<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Section;

use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionProviderInterface;
use Nowo\TaskBoardBundle\Section\TaskSectionViewer;

/**
 * Since 3.8.0: a section provider of the tests that records its calls.
 */
final class RecordingSectionProvider implements TaskSectionProviderInterface
{
    public int $calls = 0;

    public ?TaskSectionViewer $viewer = null;

    /**
     * @param list<TaskSection> $sections
     */
    public function __construct(private readonly array $sections)
    {
    }

    public function sections(TaskSectionViewer $viewer): iterable
    {
        ++$this->calls;
        $this->viewer = $viewer;

        return $this->sections;
    }
}
