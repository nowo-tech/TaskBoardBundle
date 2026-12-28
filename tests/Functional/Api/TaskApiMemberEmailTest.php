<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Api;

use Nowo\TaskBoardBundle\Api\Value\TaskApiMember;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Tests\Functional\Api\App\ApiTestHost;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;

use function array_column;

/**
 * Since 3.34.0 (owner decision 2026-12-28): the API shows a member's `email` only to that member. The key stays, null
 * for anybody else (Q6): team members, a task's creator, assignees, watchers and members, and a comment's user.
 */
final class TaskApiMemberEmailTest extends ApiTestCase
{
    private AppUser $other;

    protected function setUp(): void
    {
        parent::setUp();
        ApiTestHost::$tenants = ['tenant-a'];
        $this->other          = $this->user('b@example.com');
        $this->issueToken();
    }

    public function testTeamMembersShowOnlyTheViewersEmail(): void
    {
        $self                           = 'uuid-' . $this->owner->getId();
        $other                          = 'uuid-' . $this->other->getId();
        ApiTestHost::$members['team-1'] = [new TaskApiMember($self, 'A', false, 'owner@example.com'), new TaskApiMember($other, 'B', false, 'b@example.com')];

        $this->get('/api/tasks/v2/team/team-1/member');
        self::assertResponseIsSuccessful();
        $members = $this->listOf('members');
        self::assertSame([$self, $other], array_column($members, 'id'));
        self::assertSame(['owner@example.com', null], array_column($members, 'email'));
        self::assertArrayHasKey('email', $members[1]);

        $this->get('/api/tasks/v2/team');
        self::assertSame(['owner@example.com', null], array_column(array_column($this->json()['teams'][0]['members'], 'user'), 'email'));

        // B's token: B's e-mail, and none of A's.
        $this->issueToken(email: 'b@example.com');
        $this->get('/api/tasks/v2/team/team-1/member');
        self::assertSame([null, 'b@example.com'], array_column($this->listOf('members'), 'email'));
    }

    public function testTaskPeopleAndCommentUsersShowOnlyTheViewersEmail(): void
    {
        $board = $this->board('Roadmap', creator: $this->other, tenantKey: 'tenant-a');
        $task  = $this->task($board, 'Shared');
        $task->reassignCreator($this->other);
        $task->addMember(new TaskMember(task: $task, user: $this->other, memberRole: TaskMemberRole::Assignee));
        $task->addMember(new TaskMember(task: $task, user: $this->owner, memberRole: TaskMemberRole::Assignee));
        $task->addMember(new TaskMember(task: $task, user: $this->other, memberRole: TaskMemberRole::Watcher));
        $this->em->persist(new TaskComment($task, $this->other, 'From B'));
        $this->em->persist(new TaskComment($task, $this->owner, 'From A'));
        $this->em->flush();

        $this->get('/api/tasks/v2/task/' . $task->getId());
        self::assertResponseIsSuccessful();
        $json = $this->json();
        self::assertIsArray($json['creator']);
        self::assertArrayHasKey('email', $json['creator']);
        self::assertNull($json['creator']['email']);
        self::assertEqualsCanonicalizing([null, 'owner@example.com'], array_column($json['assignees'], 'email'));
        self::assertSame([null], array_column($json['watchers'], 'email'));

        $this->get('/api/tasks/v2/task/' . $task->getId() . '/comment');
        $comments = $this->listOf('comments');
        self::assertEqualsCanonicalizing([null, 'owner@example.com'], array_column(array_column($comments, 'user'), 'email'));

        $this->get('/api/tasks/v2/task/' . $task->getId() . '/member');
        self::assertEqualsCanonicalizing([null, 'owner@example.com'], array_column($this->listOf('members'), 'email'));

        // The list endpoint uses the same page.
        $this->get('/api/tasks/v2/list/' . $board->getId() . '/task');
        self::assertNull($this->listOf('tasks')[0]['creator']['email']);
    }

    public function testAViewerTheHostDoesNotKnowSeesNoEmail(): void
    {
        ApiTestHost::$members['team-1'] = [new TaskApiMember('uuid-' . $this->owner->getId(), 'A', false, 'owner@example.com')];
        ApiTestHost::$unknownEmails     = ['owner@example.com'];

        $this->get('/api/tasks/v2/team/team-1/member');
        self::assertSame([null], array_column($this->listOf('members'), 'email'));
    }
}
