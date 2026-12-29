<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Member;

use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\Mapping\ClassMetadata;
use Nowo\TaskBoardBundle\Tests\Functional\App\Entity\AppUser;

/**
 * The test app's entity manager, except that `user_class` reports no `displayName` / `fullName` field (as a host whose
 * name is a computed getter).
 */
final class UnmappedLabelsEntityManager extends EntityManagerDecorator
{
    public function getClassMetadata(string $className): ClassMetadata
    {
        $metadata = parent::getClassMetadata($className);
        if ($className !== AppUser::class) {
            return $metadata;
        }
        $copy = clone $metadata;
        unset($copy->fieldMappings['displayName'], $copy->fieldMappings['fullName']);

        return $copy;
    }
}
