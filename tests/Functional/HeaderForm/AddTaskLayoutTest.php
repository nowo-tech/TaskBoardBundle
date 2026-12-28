<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HeaderForm;

use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Since 3.33.0 (TB-HEADER-FORM, items 1 and 2): the column field reads "Column", every field wrapper of the Add task form
 * names its field, and `web_ui.add_task.layout` / `description_rows` change only the layout and the description height;
 * the defaults keep the 3.32 markup.
 */
final class AddTaskLayoutTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    public function testTheColumnLabelIsColumnInEveryLocale(): void
    {
        $board = $this->board();
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $id = (string) $crawler->filter('[data-nowo-task-field="columnId"] select')->attr('id');
        self::assertSame('Column', trim($crawler->filter('label[for="' . $id . '"]')->text()));
        self::assertStringNotContainsString('Column ID', (string) $this->client->getResponse()->getContent());

        $expected   = ['es' => 'Columna', 'de' => 'Spalte', 'fr' => 'Colonne', 'it' => 'Colonna', 'nl' => 'Kolom', 'pt' => 'Coluna'];
        $translator = self::getContainer()->get('translator');
        foreach ($expected as $locale => $text) {
            self::assertSame($text, $translator->trans('task_board.form.task.column', [], 'NowoTaskBoardBundle', $locale));
        }
    }

    public function testTheClassicLayoutKeepsThe332OrderAndNamesEveryField(): void
    {
        $board = $this->board();
        $this->task($board, 'Parent');
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form#nowo-task-board-add-task-form');
        self::assertStringNotContainsString('nowo-task-form--grouped', (string) $form->attr('class'));
        self::assertCount(0, $form->filter('[data-nowo-task-form-row]'));
        self::assertCount(2, $form->filter('.nowo-task-dialog__grid'));
        self::assertSame(['title', 'priority', 'columnId', 'parentId', 'description', 'estimatedMinutes', 'startAt', 'dueAt', 'tags', 'color'], self::fieldOrder($form));
        // The 3.32 heights.
        $description = $form->filter('[data-nowo-task-field="description"] textarea');
        if ($description->count() > 0) {
            self::assertSame('8', $description->attr('rows'));
        } else {
            self::assertStringContainsString('220px', $form->filter('[data-nowo-task-field="description"]')->html());
        }
    }

    public function testTheGroupedLayoutReordersTheDomInRows(): void
    {
        self::$taskBoardConfig = ['web_ui' => ['add_task' => ['layout' => 'grouped', 'description_rows' => 3]]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        $this->task($board, 'Parent');
        $this->login($this->owner);

        foreach ([self::DIALOG, []] as $server) {
            $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new', server: $server);
            self::assertResponseIsSuccessful();
            $form = $crawler->filter('form#nowo-task-board-add-task-form');
            self::assertStringContainsString('nowo-task-form--grouped', (string) $form->attr('class'));
            self::assertSame(['title', 'place', 'parent', 'description', 'schedule', 'tags', 'colour'], $form->filter('[data-nowo-task-form-row]')->each(static fn (Crawler $row): string => (string) $row->attr('data-nowo-task-form-row')));
            self::assertSame(['1', '2', '1', '1', '3', '1', '1'], $form->filter('[data-nowo-task-form-row]')->each(static fn (Crawler $row): string => (string) $row->attr('data-nowo-task-form-cols')));
            self::assertSame(['title', 'columnId', 'priority', 'parentId', 'description', 'startAt', 'dueAt', 'estimatedMinutes', 'tags', 'color'], self::fieldOrder($form));
            $description = $form->filter('[data-nowo-task-field="description"] textarea');
            if ($description->count() > 0 && $description->attr('rows') !== null) {
                self::assertSame('3', $description->attr('rows'));
            } else {
                self::assertStringContainsString('4.5em', $form->filter('[data-nowo-task-field="description"]')->html());
            }
            // The transition fieldset and the rest of the form stay after the rows.
            self::assertCount(1, $form->filter('input[name="task_form[_token]"]'));
        }
    }

    public function testAGroupedRowHasNoHoleForAFieldTheFormHasNot(): void
    {
        self::$taskBoardConfig = ['web_ui' => ['add_task' => ['layout' => 'grouped']]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board('Empty', []);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/task/new', server: self::DIALOG);
        self::assertResponseIsSuccessful();
        $place = $crawler->filter('[data-nowo-task-form-row="place"]');
        self::assertSame('1', $place->attr('data-nowo-task-form-cols'), 'no column field on a board without columns');
        self::assertCount(0, $crawler->filter('[data-nowo-task-form-row="parent"]'), 'no parent row without tasks');
    }

    /** @return list<string> the data-nowo-task-field values of the form, in DOM order */
    private static function fieldOrder(Crawler $form): array
    {
        return $form->filter('[data-nowo-task-field]')->each(static fn (Crawler $field): string => (string) $field->attr('data-nowo-task-field'));
    }
}
