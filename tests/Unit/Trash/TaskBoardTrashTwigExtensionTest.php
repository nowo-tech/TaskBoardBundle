<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Trash;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\Twig\TaskBoardTrashTwigExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Since 3.15.0 (spec 274): without `trash.enabled` the trash's Twig functions exist and answer nothing.
 */
final class TaskBoardTrashTwigExtensionTest extends TestCase
{
    public function testWithoutTheTrashEveryFunctionAnswersNothing(): void
    {
        $extension = new TaskBoardTrashTwigExtension();
        self::assertCount(3, $extension->getFunctions());
        self::assertNull($extension->pageUrl());
        self::assertNull($extension->undo());
        $entry = new TaskBoardTrashEntry('batch-1', new TaskBoard('Board', 'board', null), null, TaskBoardTrashEntry::KIND_TASK, 'Task', 1, new DateTimeImmutable('2026-12-02'), 'web');
        self::assertNull($extension->restoreForm($entry, '/back'));
        self::assertSame('2027-01-01', $entry->purgeOn(30)->format('Y-m-d'));
    }

    public function testTheRememberedBatchIsTakenOnceEvenWithoutTheTrash(): void
    {
        $request = new Request();
        $session = new Session(new MockArraySessionStorage());
        $session->set(TaskBoardTrashTwigExtension::UNDO_SESSION_KEY, 'batch-1');
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        self::assertNull((new TaskBoardTrashTwigExtension(requestStack: $stack))->undo());
        self::assertFalse($session->has(TaskBoardTrashTwigExtension::UNDO_SESSION_KEY));
    }
}
