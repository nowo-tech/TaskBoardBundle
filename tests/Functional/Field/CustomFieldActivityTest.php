<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Field;

use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Enum\CustomFieldType;
use Nowo\TaskBoardBundle\Enum\TaskChangeType;
use Nowo\TaskBoardBundle\Field\TaskCustomFieldManager;
use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use function count;
use function is_array;

/**
 * Since 3.35.0: a custom field's row of the activity names the field from the row itself, escaped and without a query,
 * and says when a move did not keep the value; a row without a name reads as before.
 */
final class CustomFieldActivityTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string|null, string|null, string|null, string}>
     */
    public static function rows(): iterable
    {
        yield 'an edit' => ['field:f1 Sales stage', 'new', 'won', 'changed the field “Sales stage”'];
        yield 'a cleared value' => ['field:f1 Sales stage', 'won', null, 'changed the field “Sales stage”'];
        yield 'a value a move did not keep' => ['field:f1 Sales stage', null, null, 'changed the field “Sales stage”: its value was not kept when the task moved to another board'];
        yield 'HTML in the name' => ['field:f1 <img src=x onerror=alert(1)> & "co"', 'a', 'b', 'changed the field “<img src=x onerror=alert(1)> & "co"”'];
        yield 'no name' => ['field:f1', 'a', 'b', 'changed a custom field'];
        yield 'no context' => [null, 'a', 'b', 'changed a custom field'];
        yield 'another context' => ['f1 Sales stage', 'a', 'b', 'changed a custom field'];
        yield 'neither name nor value' => [null, null, null, 'changed a custom field'];
    }

    #[DataProvider('rows')]
    public function testTheRowNamesItsField(?string $context, ?string $old, ?string $new, string $text): void
    {
        $task = $this->task($this->board(), 'T');
        $this->em->persist(new TaskChangeHistory($task, $this->owner, TaskChangeType::CustomField, $old, $new, $context));
        $this->em->flush();

        foreach (['', '/panel'] as $suffix) {
            self::assertSame($text, $this->activity($task, $suffix));
            self::assertStringNotContainsString('<img src=x', (string) $this->client->getResponse()->getContent());
        }
    }

    public function testAnEditIsNamedWithoutAQueryMore(): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($this->owner, 'main', $this->owner->getRoles()));
        $fields = self::getContainer()->get(TaskCustomFieldManager::class);
        self::assertInstanceOf(TaskCustomFieldManager::class, $fields);
        $board = $this->board();
        $task  = $this->task($board, 'T');
        $field = $fields->define($this->owner, $board, null, 'Stage', CustomFieldType::Text);
        $fields->setField($task, $field->getId(), 'new', $this->owner);
        self::assertSame('changed the field “Stage”', $this->activity($task, ''));
        $one = $this->queries($task);

        foreach (['won', 'lost', 'open'] as $value) {
            $fields->setField($this->em->find(Task::class, $task->getId()) ?? $task, $field->getId(), $value, $this->owner);
        }

        self::assertSame($one, $this->queries($task), 'four rows cost what one does');
    }

    private function queries(Task $task): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);
        $this->em->clear();
        $holder->reset();
        $this->activity($task, '');
        $count = 0;
        foreach ($holder->getData() as $queries) {
            $count += is_array($queries) ? count($queries) : 0;
        }

        return $count;
    }

    private function activity(Task $task, string $suffix): string
    {
        $this->login($this->owner);
        $crawler = $this->client->request('GET', '/tools/task-board/task/' . $task->getId() . $suffix);
        self::assertResponseIsSuccessful();

        return $crawler->filter('.nowo-task-detail__history-item .nowo-task-activity__action')->last()->text();
    }
}
