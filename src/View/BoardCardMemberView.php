<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\View;

use Nowo\TaskBoardBundle\Enum\TaskMemberRole;
use Nowo\TaskBoardBundle\Member\MemberCard;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): a member row of a {@see BoardCardView} — read as scalars, never a `TaskMember`
 * entity; `getUser()` is the person's {@see MemberCard}, so `member.user` in a card template works as on the entity.
 */
final readonly class BoardCardMemberView
{
    public function __construct(
        public string $id,
        public string $taskId,
        public string $userId,
        public TaskMemberRole $role,
        public MemberCard $user,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getUser(): MemberCard
    {
        return $this->user;
    }

    public function getMemberRole(): TaskMemberRole
    {
        return $this->role;
    }
}
