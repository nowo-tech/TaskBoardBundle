<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional;

/**
 * Since 3.17.0: with `web_ui.dialog_direct_get: false` the form pages answer a direct GET as in 3.16 (no redirect).
 */
final class ModalOnlyFormsOffTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        self::$taskBoardConfig = ['web_ui' => ['dialog_direct_get' => false]];
        parent::setUp();
    }

    public function testADirectGetKeepsTheFormPage(): void
    {
        $board = $this->board('Off');
        $this->login($this->owner);
        $this->client->request('GET', '/tools/task-board/board/' . $board->getId() . '/settings', server: ['HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_SEC_FETCH_SITE' => 'none']);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }
}
