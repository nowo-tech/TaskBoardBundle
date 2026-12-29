<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Member;

use Nowo\TaskBoardBundle\Member\DoctrineMemberCardDirectory;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;

use function array_keys;
use function array_map;
use function strval;

/**
 * Since 3.34.0: the default member card directory reads the mapped label fields in one scalar query; audit ZRO-L4: when
 * `user_class` maps neither `displayName` nor `fullName` (its name comes from a computed getter), the people are hydrated
 * and named by their getters instead, so view mode shows the same names as entity mode.
 */
final class DoctrineMemberCardDirectoryTest extends FunctionalTestCase
{
    public function testMappedLabelFieldsAreReadWithoutHydratingUsers(): void
    {
        $ana = $this->user('ana@example.com')->setDisplayName('Ana');
        $bob = $this->user('bob@example.com');
        $this->em->flush();
        $this->em->clear();

        $cards = (new DoctrineMemberCardDirectory($this->em))->cardsFor($this->refs($bob, $ana), 32);

        self::assertSame('Ana', $cards[(string) $ana->getId()]->displayName);
        self::assertSame('', $cards[(string) $bob->getId()]->displayName);
        self::assertSame(0, $this->em->getUnitOfWork()->size(), 'no user was hydrated');
    }

    public function testWithoutAMappedLabelFieldTheUsersAreNamedByTheirGetters(): void
    {
        $ana = $this->user('ana@example.com')->setDisplayName('Ana Computed');
        $bob = $this->user('bob@example.com');
        $this->em->flush();
        $this->em->clear();

        $cards = (new DoctrineMemberCardDirectory(new UnmappedLabelsEntityManager($this->em)))->cardsFor($this->refs($bob, $ana), 32);

        self::assertSame([(string) $bob->getId(), (string) $ana->getId()], array_map(strval(...), array_keys($cards)), 'in the order asked');
        self::assertSame('Ana Computed', $cards[(string) $ana->getId()]->displayName);
        self::assertSame('', $cards[(string) $bob->getId()]->displayName, 'an unnamed member, never the e-mail');
    }

    /**
     * @return list<TaskBoardUserRef>
     */
    private function refs(AppUser ...$users): array
    {
        return array_map(static fn (AppUser $user): TaskBoardUserRef => new TaskBoardUserRef((string) $user->getId()), $users);
    }
}
