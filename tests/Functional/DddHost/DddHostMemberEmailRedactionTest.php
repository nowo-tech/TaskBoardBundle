<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\DddHost;

use DateTimeImmutable;
use Doctrine\ORM\Tools\SchemaTool;
use InvalidArgumentException;
use Nowo\TaskBoardBundle\Doctrine\TaskBoardEntityManager;
use Nowo\TaskBoardBundle\Dto\TaskBoardFormData;
use Nowo\TaskBoardBundle\Dto\TaskFormData;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\PersonalData\MemberEmailRedactor;
use Nowo\TaskBoardBundle\Service\TaskBoardCreatorInterface;
use Nowo\TaskBoardBundle\Service\TaskManagerInterface;
use Nowo\TaskBoardBundle\Service\TaskTimeLoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

use function array_column;
use function array_sum;

/**
 * Since 3.34.0: nowo:task-board:redact-member-emails with `database.user_reference: id` and XML mapping: the user of a
 * row is its reference (found through `user_directory`), a plain id column (`voided_by_id`), or a history context;
 * a user the directory no longer knows becomes `#<id>`.
 */
final class DddHostMemberEmailRedactionTest extends KernelTestCase
{
    /**
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new DddHostKernel([]);
    }

    public function testStoredEmailsBecomeTheDirectoryName(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $em        = $container->get('app.task_board_em');
        self::assertInstanceOf(TaskBoardEntityManager::class, $em);
        $tool = new SchemaTool($em);
        $tool->dropDatabase();
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $bruno = DddUsers::all()['u-bruno'];
        $board = $container->get(TaskBoardCreatorInterface::class)->create(new TaskBoardFormData('Redact', 'redact'), $bruno);
        $task  = $container->get(TaskManagerInterface::class)->create($board, new TaskFormData('Redact me'), $bruno);
        $container->get(TaskTimeLoggerInterface::class)->log($task, $bruno, 5, new DateTimeImmutable('2026-12-01'));
        $em->persist(new TaskChangeHistory($em->find(Task::class, $task->getId()) ?? $task, null, TaskChangeType::MemberRemoved, 'gone@example.com', null, 'assignee user:u-gone'));
        // Holds an "@" but is no e-mail: read, left alone.
        $em->persist(new TaskChangeHistory($em->find(Task::class, $task->getId()) ?? $task, null, TaskChangeType::MemberAdded, null, 'team@home', 'assignee user:u-ana'));
        $em->flush();
        $em->createQuery('UPDATE ' . Task::class . " x SET x.creatorName = 'bruno@example.com'")->execute();
        $em->createQuery('UPDATE ' . TaskBoard::class . " x SET x.creatorName = 'bruno@example.com'")->execute();
        $em->createQuery('UPDATE ' . TaskTimeEntry::class . " x SET x.voidedById = 'u-ana', x.voidedByName = 'ana@example.com'")->execute();
        $em->clear();

        $redactor = $container->get(MemberEmailRedactor::class);
        self::assertInstanceOf(MemberEmailRedactor::class, $redactor);
        $report = $redactor->run();
        self::assertSame(['scanned' => 1, 'changed' => 1], $report['task.creator_name']);
        self::assertSame(['scanned' => 1, 'changed' => 1], $report['history.old_value']);

        self::assertSame('Bruno Domain', $em->createQuery('SELECT x.creatorName FROM ' . Task::class . ' x')->getSingleScalarResult());
        self::assertSame('Bruno Domain', $em->createQuery('SELECT x.creatorName FROM ' . TaskBoard::class . ' x')->getSingleScalarResult());
        self::assertSame('Ana Domain', $em->createQuery('SELECT x.voidedByName FROM ' . TaskTimeEntry::class . ' x')->getSingleScalarResult());
        self::assertSame('#u-gone', $em->createQuery('SELECT h.oldValue FROM ' . TaskChangeHistory::class . ' h WHERE h.changeType = :type')->setParameter('type', TaskChangeType::MemberRemoved)->getSingleScalarResult());
        self::assertSame(['scanned' => 1, 'changed' => 0], $report['history.new_value']);
        self::assertSame('team@home', $em->createQuery('SELECT h.newValue FROM ' . TaskChangeHistory::class . ' h WHERE h.changeType = :type')->setParameter('type', TaskChangeType::MemberAdded)->getSingleScalarResult());
        self::assertSame(0, array_sum(array_column($redactor->run(), 'changed')));

        $this->expectException(InvalidArgumentException::class);
        $redactor->run(0);
    }
}
