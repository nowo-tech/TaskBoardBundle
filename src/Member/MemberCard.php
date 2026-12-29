<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Member;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): what a board card shows of a person — the id, the label and the avatar URL. Built by
 * a {@see MemberCardDirectoryInterface} once per page; it never holds an e-mail, a username or a credential.
 * `$displayName` is already the label others may see (display name, else full name; "" = an unnamed member, which the
 * `member_label` macro prints as "Unnamed member"). Framework-free.
 */
final readonly class MemberCard
{
    public function __construct(
        public string $id,
        public string $displayName,
        // Already through AvatarUrlPolicy::sanitize(); null = the initials only.
        public ?string $avatarUrl = null,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }
}
