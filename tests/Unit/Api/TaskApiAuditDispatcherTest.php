<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Api;

use Nowo\TaskBoardBundle\Api\Operation\TaskApiAudit;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Event\TaskBoardEvents;
use Nowo\TaskBoardBundle\Service\TaskBoardQuota;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Symfony 8.2 deprecates autowiring the component dispatcher interface: the audit is typed by the contracts one.
 */
final class TaskApiAuditDispatcherTest extends TestCase
{
    public function testComponentDispatcherWithoutListenersRefusesWrites(): void
    {
        $audit = new TaskApiAudit(new EventDispatcher(), new TaskBoardQuota());

        $this->expectException(TaskApiRefusal::class);
        $audit->requireListener();
    }

    public function testComponentDispatcherWithListenersAllowsWrites(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(TaskBoardEvents::API_WRITE, static function (): void {});
        $dispatcher->addListener(TaskBoardEvents::QUOTA_CHECK, static function (): void {});
        $audit = new TaskApiAudit($dispatcher, new TaskBoardQuota());

        $audit->requireListener();
        $audit->requireQuota('task_create', null, null, new stdClass());
        $this->addToAssertionCount(1);
    }

    public function testDispatcherThatCannotListListenersIsAssumedToHaveOne(): void
    {
        $dispatcher = new class implements EventDispatcherInterface {
            public function dispatch(object $event, ?string $eventName = null): object
            {
                return $event;
            }
        };
        $audit = new TaskApiAudit($dispatcher, new TaskBoardQuota());

        $audit->requireListener();
        $audit->requireQuota('task_create', null, null, new stdClass());
        $this->addToAssertionCount(1);
    }

    public function testComponentDispatcherWithoutQuotaListenerRefusesWhenRequired(): void
    {
        $audit = new TaskApiAudit(new EventDispatcher(), new TaskBoardQuota(), true);

        $this->expectException(TaskApiRefusal::class);
        $audit->requireQuota('task_create', null, null, new stdClass());
    }
}
