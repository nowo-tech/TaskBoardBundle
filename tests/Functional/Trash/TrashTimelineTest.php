<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Trash;

use Nowo\AuditKitBundle\Timeline\TimelineCriteria;
use Nowo\AuditKitBundle\Timeline\TimelineSubject;
use Nowo\TaskBoardBundle\Bridge\AuditKit\TaskTimelineSource;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Since 3.15.0 (spec 274): AuditKit's timeline of a task in the trash is empty, as for a task the viewer may not see.
 */
final class TrashTimelineTest extends FunctionalTestCase
{
    use TrashesRows;

    public function testATrashedTaskHasNoTimeline(): void
    {
        $board  = $this->board();
        $kept   = $this->task($board, 'Kept');
        $binned = $this->task($board, 'Binned');
        foreach ([$kept, $binned] as $task) {
            $this->em->persist(new TaskChangeHistory($task, $this->owner, TaskChangeType::Title, 'A', 'B'));
        }
        $this->em->flush();
        $this->trashTask($binned);
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $source = self::getContainer()->get('app.timeline_source');
        self::assertInstanceOf(TaskTimelineSource::class, $source);

        self::assertCount(1, $source->page(new TimelineSubject(TaskTimelineSource::SUBJECT_TASK, $kept->getId()), new TimelineCriteria(), null, 50));
        self::assertSame([], $source->page(new TimelineSubject(TaskTimelineSource::SUBJECT_TASK, $binned->getId()), new TimelineCriteria(), null, 50));
    }
}
