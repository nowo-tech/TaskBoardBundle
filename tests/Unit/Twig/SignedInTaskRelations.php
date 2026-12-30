<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Twig;

use Nowo\TaskBoardBundle\Repository\TeamMemberRepositoryInterface;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\Security\TaskBoardTeamMembershipResolverInterface;
use Nowo\TaskBoardBundle\Security\TaskRelationAccess;
use Nowo\TaskBoardBundle\Twig\TaskRelationsTwigExtension;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Since 3.34.1: the Twig extension of the related tasks, for a signed-in person no board or task is hidden from.
 */
trait SignedInTaskRelations
{
    private function taskRelationsExtension(): TaskRelationsTwigExtension
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('reader', null), 'main'));

        return new TaskRelationsTwigExtension(new TaskRelationAccess(new TaskBoardResourceAccessChecker($this->createStub(TeamMemberRepositoryInterface::class), $this->createStub(TaskBoardTeamMembershipResolverInterface::class), scopingEnabled: false)), $tokens);
    }
}
