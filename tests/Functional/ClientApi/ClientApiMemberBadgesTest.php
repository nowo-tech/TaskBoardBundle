<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\ClientApi;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Member\MemberBadge;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\App\ScriptedMemberBadges;

/**
 * Since 3.25.0 (Beacon spec 234): with `member_badge_provider` the client API's people carry `badges`
 * (`[{label, variant, title, icon}]`) — the cards' assignees, the detail's members and the comments' authors — asked in
 * one call per answer; without a provider each list is empty.
 */
final class ClientApiMemberBadgesTest extends ClientApiTestCase
{
    private TaskBoard $roadmap;

    protected function setUp(): void
    {
        ScriptedMemberBadges::reset();
        self::$hostConfig = ['member_badge_provider' => 'app.member_badges'];
        parent::setUp();
        $this->roadmap = $this->board('Roadmap', tenantKey: 'tenant-a');
    }

    protected function tearDown(): void
    {
        ScriptedMemberBadges::reset();
        parent::tearDown();
    }

    public function testCardsDetailsAndCommentsCarryTheBadgesInOneCallEach(): void
    {
        $first  = $this->task($this->roadmap, 'First');
        $second = $this->task($this->roadmap, 'Second', 0, null, 1);
        $owner  = $this->em->find(AppUser::class, $this->owner->getId());
        self::assertInstanceOf(AppUser::class, $owner);
        foreach ([$first, $second] as $task) {
            $task = $this->em->find(Task::class, $task->getId());
            self::assertInstanceOf(Task::class, $task);
            $task->addMember(new TaskMember($task, $owner, TaskMemberRole::Assignee));
            $this->em->persist(new TaskComment($task, $owner, 'Hello'));
        }
        $this->em->flush();
        ScriptedMemberBadges::$badges[(string) $this->owner->getId()] = [new MemberBadge('Agent', 'agent', 'Service account', 'robot')];
        $expected                                                     = [['label' => 'Agent', 'variant' => 'agent', 'title' => 'Service account', 'icon' => 'robot']];

        $this->call('GET', '/boards/' . $this->roadmap->getId() . '/tasks');
        self::assertResponseIsSuccessful();
        foreach ($this->json()['tasks'] as $card) {
            self::assertSame($expected, $card['assignees'][0]['badges']);
        }
        self::assertCount(1, ScriptedMemberBadges::$batches, 'one call for the page of cards');

        $this->call('GET', '/tasks/' . $first->getId());
        self::assertSame($expected, $this->json()['task']['members'][0]['user']['badges']);
        self::assertSame($expected, $this->json()['task']['assignees'][0]['badges']);

        $this->call('GET', '/tasks/' . $first->getId() . '/comments');
        self::assertSame($expected, $this->json()['comments'][0]['author']['badges']);
        self::assertSame(0, ScriptedMemberBadges::$single, 'never one call per person');
    }

    public function testWithoutABadgeTheListIsEmpty(): void
    {
        $task  = $this->task($this->roadmap, 'Plain');
        $owner = $this->em->find(AppUser::class, $this->owner->getId());
        $row   = $this->em->find(Task::class, $task->getId());
        self::assertInstanceOf(AppUser::class, $owner);
        self::assertInstanceOf(Task::class, $row);
        $row->addMember(new TaskMember($row, $owner, TaskMemberRole::Assignee));
        $this->em->flush();

        $this->call('GET', '/tasks/' . $task->getId());
        self::assertSame([], $this->json()['task']['assignees'][0]['badges']);
    }
}
