<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Member;

use Doctrine\ORM\EntityManagerInterface;
use Nowo\TaskBoardBundle\Avatar\NullTaskMemberAvatarResolver;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatarResolverInterface;
use Nowo\TaskBoardBundle\Avatar\TaskMemberAvatars;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Support\ActorId;
use Nowo\TaskBoardBundle\Support\UserLabel;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;

use function array_map;
use function count;
use function in_array;
use function is_object;
use function is_string;
use function trim;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): the default {@see MemberCardDirectoryInterface}.
 *
 * - `database.user_reference: entity`: one scalar DQL query over the label fields of `user_class` that exist in its
 *   metadata (an allow-list: `id`, `displayName`, `fullName`). E-mail, username, password, tokens, phone and roles are
 *   never selected, and no user object is hydrated — unless the host configured an avatar resolver, which needs user
 *   objects: then one `SELECT u … WHERE u.id IN (…)` for the people shown (documented; implement the port instead).
 *   Since audit ZRO-L4, when `user_class` maps neither `displayName` nor `fullName` (a name from a computed getter),
 *   the people shown are hydrated the same way and named by {@see UserLabel::name()}, as with `model: entity`.
 * - `database.user_reference: id`: the host's `user_directory`, once per distinct user (as 3.33); implement the port.
 *
 * It keeps nothing between calls (worker safe).
 */
final readonly class DoctrineMemberCardDirectory implements MemberCardDirectoryInterface
{
    /** The user fields the default directory may read: never a credential or contact column. */
    public const LABEL_FIELDS = ['displayName', 'fullName'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskBoardUsers $users = new TaskBoardUsers(),
        private ?TaskMemberAvatars $avatars = null,
        private TaskMemberAvatarResolverInterface $avatarResolver = new NullTaskMemberAvatarResolver(),
    ) {
    }

    public function cardsFor(array $users, int $avatarSize): array
    {
        $ids = array_map(static fn (TaskBoardUserRef $user): string => $user->id, $users);
        if ($this->users->idMode()) {
            $objects = [];
            foreach ($ids as $id) {
                $user = $this->users->find($id);
                if ($user !== null) {
                    $objects[$id] = $user;
                }
            }

            return $this->withAvatars($this->labelsOf($objects), $objects);
        }

        $class    = $this->entityManager->getClassMetadata(TaskMember::class)->getAssociationTargetClass('user');
        $metadata = $this->entityManager->getClassMetadata($class);
        $idField  = $metadata->getSingleIdentifierFieldName();
        $select   = ['u.' . $idField . ' AS id'];
        foreach (self::LABEL_FIELDS as $field) {
            if (in_array($field, $metadata->getFieldNames(), true)) {
                $select[] = 'u.' . $field . ' AS ' . $field;
            }
        }
        if (count($select) === 1) {
            // Audit ZRO-L4: neither label field is mapped (a name from a computed getter, e.g. getDisplayName() built from
            // first and last name): the users are hydrated and named by their getters, as the entity path does.
            $objects = $this->objectsOf($class, $idField, $ids);

            return $this->withAvatars($this->labelsOf($objects), $objects);
        }
        /** @var list<array<string, mixed>&array{id: int|string}> $rows the id column is never null */
        $rows = $this->entityManager->createQueryBuilder()
            ->select($select)
            ->from($class, 'u')
            ->where('u.' . $idField . ' IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getArrayResult();
        $cards = [];
        foreach ($rows as $row) {
            $id    = $row['id'];
            $label = '';
            foreach (self::LABEL_FIELDS as $field) {
                $value = $row[$field] ?? null;
                if (is_string($value) && trim($value) !== '') {
                    $label = trim($value);
                    break;
                }
            }
            $cards[(string) $id] = new MemberCard((string) $id, $label);
        }
        if (!$this->hasAvatars()) {
            return $cards;
        }

        return $this->withAvatars($cards, $this->objectsOf($class, $idField, $ids));
    }

    /**
     * The users of `$ids`, hydrated, in the order of `$ids` (the avatar resolver sees the people in the cards' order, as
     * the entity path primes them, not the database's).
     *
     * @param class-string $class
     * @param list<string> $ids
     *
     * @return array<string, object>
     */
    private function objectsOf(string $class, string $idField, array $ids): array
    {
        $found = [];
        foreach ($this->entityManager->createQueryBuilder()->select('u')->from($class, 'u')->where('u.' . $idField . ' IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult() as $user) {
            $id = is_object($user) ? ActorId::of($user) : null;
            if ($id !== null) {
                $found[$id] = $user;
            }
        }
        $objects = [];
        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $objects[$id] = $found[$id];
            }
        }

        return $objects;
    }

    /**
     * @param array<string, object> $objects
     *
     * @return array<string, MemberCard>
     */
    private function labelsOf(array $objects): array
    {
        $cards = [];
        foreach ($objects as $id => $user) {
            $cards[$id] = new MemberCard((string) $id, UserLabel::name($user) ?? '');
        }

        return $cards;
    }

    /**
     * @param array<string, MemberCard> $cards
     * @param array<string, object> $objects
     *
     * @return array<string, MemberCard>
     */
    private function withAvatars(array $cards, array $objects): array
    {
        if (!$this->hasAvatars() || $objects === []) {
            return $cards;
        }
        $this->avatars?->prime($objects);
        foreach ($cards as $id => $card) {
            $url = isset($objects[$id]) ? $this->avatars?->urlOf($objects[$id]) : null;
            if ($url !== null) {
                $cards[$id] = new MemberCard($card->id, $card->displayName, $url);
            }
        }

        return $cards;
    }

    private function hasAvatars(): bool
    {
        return $this->avatars instanceof TaskMemberAvatars && !$this->avatarResolver instanceof NullTaskMemberAvatarResolver;
    }
}
