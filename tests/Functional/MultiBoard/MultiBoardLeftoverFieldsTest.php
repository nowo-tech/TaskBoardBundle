<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\MultiBoard;

use Nowo\TaskBoardBundle\Entity\TaskCustomFieldValue;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskFilter;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardTaskList;
use Nowo\TaskBoardBundle\MultiBoard\MultiBoardViewer;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Since 3.35.0: a row of the tasks of all boards, and its export, holds the values of its own board's fields only, also
 * when an earlier move left others.
 */
#[CoversClass(MultiBoardTaskList::class)]
final class MultiBoardLeftoverFieldsTest extends MultiBoardTestCase
{
    public function testARowHoldsTheFieldsOfItsBoardOnly(): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $fields = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        $board = $this->board('Here', tenantKey: 'acme');
        $other = $this->board('There', tenantKey: 'globex');
        $task  = $this->make($board, 'Moved');
        $fields->setField($task, $fields->define($this->owner, null, 'acme', 'Team', CustomFieldType::Text)->getId(), 'visible', $this->owner);
        foreach ([$fields->define($this->owner, null, 'globex', 'Shared', CustomFieldType::Text), $fields->define($this->owner, $other, null, 'Own', CustomFieldType::Text)] as $field) {
            $value = new TaskCustomFieldValue($task, $field);
            $value->change('leftover', null);
            $this->em->persist($value);
        }
        $this->em->flush();
        // Both boards: a person of both tenants.
        $this->allow($this->owner, $board, $other);

        $page = $this->hierarchy()->page(new MultiBoardViewer((string) $this->owner->getId()), new MultiBoardTaskFilter(), 1, 25);

        self::assertCount(1, $page->rows);
        self::assertSame([['name' => 'Team', 'value' => 'visible']], $page->rows[0]->customFields);

        $this->login($this->owner);
        $csv = $this->export('csv');
        self::assertStringContainsString('Team: visible', $csv);
        self::assertStringNotContainsString('leftover', $csv);
    }
}
