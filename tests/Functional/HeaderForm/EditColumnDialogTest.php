<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\HeaderForm;

use Nowo\TaskBoardBundle\Tests\Functional\FunctionalTestCase;

use function file_get_contents;

/**
 * Since 3.33.0 (TB-COLUMN-DIALOG, item 9): the Edit column dialog — no 14rem-tall help in the body (the height bug),
 * People only with a visible label, Delete column and its help together in the footer as an outline danger secondary, the
 * round custom colour marked when picked, and a title that quotes the column name.
 */
final class EditColumnDialogTest extends FunctionalTestCase
{
    private const BASE = '/tools/task-board';

    private const DIALOG = ['HTTP_X_NOWO_DIALOG' => '1', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'text/html'];

    public function testTheDialogHasTheLabelTheFooterDeleteAndNoBodyHelp(): void
    {
        self::$taskBoardConfig = ['board' => ['column_humans_only_field' => true]];
        self::ensureKernelShutdown();
        $this->setUp();
        $board = $this->board();
        $this->login($this->owner);
        $column = $board->getColumns()->first();
        self::assertNotFalse($column);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId() . '/column/' . $column->getId() . '/edit', server: self::DIALOG);
        self::assertResponseIsSuccessful();

        // People only: one visible label beside the box, the help as its description.
        $field = $crawler->filter('[data-nowo-task-field="humansOnly"]');
        self::assertCount(1, $field);
        $box = $field->filter('.nowo-task-field__check input[type="checkbox"].nowo-task-field__check-input');
        self::assertCount(1, $box);
        $id = (string) $box->attr('id');
        self::assertCount(1, $crawler->filter('label[for="' . $id . '"]'), 'no second label from the form theme');
        self::assertSame('People only', trim($field->filter('label.nowo-task-field__check-label')->text()));
        self::assertStringContainsString($id . '_help', (string) $box->attr('aria-describedby'));

        // The body has no help any more; Delete column and its help are in the footer.
        $form = $crawler->filter('form#nowo-task-board-edit-column-form');
        self::assertCount(0, $form->filter('#nowo-task-board-column-delete-help'));
        self::assertCount(0, $form->filter('.nowo-task-dialog__danger-help'));
        $delete = $crawler->filter('[data-nowo-ui-dialog-actions] [data-testid="nowo-task-column-delete"]');
        self::assertCount(1, $delete);
        $button = $delete->filter('[data-testid="nowo-task-column-delete-button"]');
        self::assertSame('nowo-task-board-column-delete-form', $button->attr('form'));
        self::assertSame('nowo-task-board-column-delete-help', $button->attr('aria-describedby'));
        self::assertStringContainsString('nowo-task-btn--danger-outline', (string) $button->attr('class'));
        self::assertStringNotContainsString('nowo-task-btn-danger', (string) $button->attr('class'));
        self::assertSame('Its tasks move to the first column of the board.', trim($delete->filter('p.nowo-task-column-delete__help#nowo-task-board-column-delete-help')->text()));
        self::assertCount(1, $crawler->filter('form#nowo-task-board-column-delete-form[hidden]'));

        // The column colour field is the round custom swatch the picker marks.
        self::assertCount(1, $crawler->filter('.nowo-task-picker input[type="color"].nowo-task-picker__custom'));
    }

    public function testTheTitleQuotesTheColumnName(): void
    {
        $board = $this->board('Roadmap', ['To do', 'Done']);
        $this->login($this->owner);

        $crawler = $this->client->request('GET', self::BASE . '/board/' . $board->getId());
        self::assertResponseIsSuccessful();
        $pencil = $crawler->filter('.nowo-task-column__edit')->first();
        self::assertSame('Edit column “To do”', $pencil->attr('aria-label'));
        self::assertSame('Edit column “To do”', $pencil->attr('data-nowo-ui-dialog-title'));

        $translator = self::getContainer()->get('translator');
        $expected   = ['es' => 'Editar columna «X»', 'de' => 'Spalte „X“ bearbeiten', 'fr' => "Modifier la colonne «\u{202F}X\u{202F}»", 'it' => 'Modifica colonna «X»', 'nl' => 'Kolom “X” bewerken', 'pt' => 'Editar coluna «X»'];
        foreach ($expected as $locale => $text) {
            self::assertSame($text, $translator->trans('task_board.board.edit_column_title', ['%column%' => 'X'], 'NowoTaskBoardBundle', $locale));
            self::assertSame($text, $translator->trans('task_board.board.edit_column_named', ['%column%' => 'X'], 'NowoTaskBoardBundle', $locale));
        }
    }

    public function testTheCssFixesTheHeightAndStylesTheFooter(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../src/Resources/public/css/task-board.css');
        self::assertMatchesRegularExpression('/\.nowo-task-dialog__danger-help \{\s*flex: none;/', $css);
        self::assertStringNotContainsString('flex: 1 1 14rem', $css);
        self::assertStringContainsString("form.nowo-task-column-delete-form[hidden] {\n    display: none;", $css);
        self::assertStringContainsString('.nowo-task-picker .nowo-task-picker__custom.is-selected {', $css);
        self::assertStringContainsString('var(--nowo-task-picker-swatch-size, 1.75rem)', $css);
        self::assertStringContainsString(':is(.nowo-ui-dialog__footer, .nowo-task-dialog__actions):has(> .nowo-task-column-delete) {', $css);
        self::assertStringContainsString(':is(.nowo-ui-dialog__footer, .nowo-task-dialog__footer, .nowo-task-dialog__actions) .nowo-task-btn--danger-outline {', $css);
        foreach (['--nowo-task-btn-danger-outline-border', '--nowo-task-btn-danger-outline-text', '--nowo-task-btn-danger-outline-hover-bg', '--nowo-task-column-delete-gap', '--nowo-task-column-delete-max-width', '--nowo-task-check-gap', '--nowo-task-picker-selected-ring'] as $token) {
            self::assertStringContainsString('var(' . $token . ',', $css);
        }
    }
}
