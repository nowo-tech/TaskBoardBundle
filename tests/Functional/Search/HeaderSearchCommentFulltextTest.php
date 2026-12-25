<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Search;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Search\Header\TaskHeaderSearch;
use Nowo\TaskBoardBundle\Search\Header\TaskSearchExtras;
use Nowo\TaskBoardBundle\Search\Header\TaskTextMatch;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;

/**
 * Since 3.25.0 (Beacon spec 240, T019): with `search_kit.comments`, `search.fulltext` and `search.comments` on MySQL /
 * MariaDB, comment words go through the comments' FULLTEXT index (`NOWO_TB_COMMENT_FULLTEXT`, `+word*`); deleted
 * comments stay out. Skipped on the other platforms (they keep the LIKE of HeaderSearchCommentsTest).
 */
final class HeaderSearchCommentFulltextTest extends HeaderSearchTestCase
{
    protected function setUp(): void
    {
        self::$taskBoardConfig = ['search' => ['fulltext' => true, 'comments' => true]];
        parent::setUp();
        if (!$this->em->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            self::markTestSkipped('FULLTEXT runs on MySQL / MariaDB only.');
        }
    }

    public function testCommentWordsUseTheCommentsFulltextIndex(): void
    {
        $board = $this->board();
        $found = $this->described($board, 'Invoice run', null);
        $this->em->persist(new TaskComment($found, $this->owner, 'Nightly reconciliation of the ledger'));
        $gone = $this->described($board, 'Gone', null);
        $this->em->persist((new TaskComment($gone, $this->owner, 'reconciliation'))->markDeleted());
        $this->em->flush();

        $hits = $this->search()->search($this->viewer($this->owner), 'reconcil', 10)->hits;
        self::assertSame(['Invoice run'], self::titles($hits), 'a word prefix (+word*) on the comments\' index');
        self::assertSame('Nightly reconciliation of the ledger', $hits[0]->excerpt);
        self::assertSame(['Invoice run'], self::titles($this->search()->search($this->viewer($this->owner), 'invoice ledger', 10)->hits));
    }

    /** Audit ZPS-N4: "run" inside "brunch" is no word start, so the description misses it and the comment shows. */
    public function testAWordInsideADescriptionWordStillShowsTheComment(): void
    {
        $task = $this->described($this->board(), 'Weekend', 'brunch booked');
        $this->em->persist($comment = new TaskComment($task, $this->owner, 'running late'));
        $this->em->flush();

        $hits = $this->search()->search($this->viewer($this->owner), 'run', 10)->hits;
        self::assertSame(['Weekend'], self::titles($hits));
        self::assertSame([$comment->getId(), 'running late'], [$hits[0]->commentId, $hits[0]->excerpt]);
    }

    private function search(): TaskHeaderSearch
    {
        $checker = self::getContainer()->get(TaskBoardResourceAccessChecker::class);
        self::assertInstanceOf(TaskBoardResourceAccessChecker::class, $checker);

        return new TaskHeaderSearch($this->scope(), $this->em, $checker, $this->mapper(), 100, new TaskTextMatch(3, true, 3, false, true, true), new TaskSearchExtras($this->em, null, true, 3, true, 3));
    }
}
