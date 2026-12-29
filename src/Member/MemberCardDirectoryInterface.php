<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Member;

use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS, config `member_card_directory`): the label and avatar of the people a board page
 * shows — one call per page, no query per person, no state kept between calls (FrankenPHP worker safe). An implementation
 * must never read an e-mail, password, token, phone or role column: the label is the name others may see.
 */
interface MemberCardDirectoryInterface
{
    /**
     * @param list<TaskBoardUserRef> $users distinct, never empty
     *
     * @return array<string, MemberCard> by user id; a missing id shows as an unnamed member without avatar
     */
    public function cardsFor(array $users, int $avatarSize): array;
}
