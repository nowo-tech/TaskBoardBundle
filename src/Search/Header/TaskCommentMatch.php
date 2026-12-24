<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Search\Header;

/**
 * Since 3.25.0 (Beacon spec 240, T019): the comment a header search row was found through — its id (the row links to its
 * anchor) and a plain-text excerpt of its body ({@see SearchText::excerpt()}: tags, entities and Markdown marks removed;
 * the search box escapes it, never HTML). Only comments that are not deleted, of tasks the search already keeps.
 */
final readonly class TaskCommentMatch
{
    public function __construct(
        public string $id,
        public string $excerpt,
    ) {
    }
}
