<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Trash;

use Nowo\TaskBoardBundle\Ui\TaskBoardPages;
use Nowo\UiKitBundle\View\Crumb;
use Nowo\UiKitBundle\View\FormPage;
use Nowo\UiKitBundle\View\PageHeader;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

use function in_array;

/**
 * Since 3.15.0 (Beacon spec 274, `trash.show_trashed_page`): answers a {@see TaskBoardTrashedException} of a page request
 * (GET / HEAD) with the "In the trash" page (`templates.board_trashed`, status 404): the name, when it goes for good and,
 * for whoever may manage the board, Restore. Other requests keep the plain 404. Stateless.
 */
final readonly class TaskBoardTrashedPageListener
{
    /**
     * @param array<string, array{path: string, name: string}> $routes
     * @param array<string, string> $templates
     */
    public function __construct(
        private Environment $twig,
        private TaskBoardTrash $trash,
        private UrlGeneratorInterface $urls,
        private array $routes,
        private array $templates,
        private TaskBoardPages $pages = new TaskBoardPages(),
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $trashed = $event->getThrowable();
        if (!$trashed instanceof TaskBoardTrashedException || !in_array($event->getRequest()->getMethod(), [Request::METHOD_GET, Request::METHOD_HEAD], true)) {
            return;
        }
        $entry = $trashed->entry;
        $index = $this->urls->generate($this->routes['index']['name'], ['boards' => 1]);
        $page  = new FormPage(
            new PageHeader(
                TaskBoardPages::label('task_board.trash.trashed_title', ['%name%' => $trashed->name]),
                null,
                [],
                [new Crumb(TaskBoardPages::label('task_board.index.title'), $index)],
            ),
            null,
            cancelHref: $index,
            bundle: TaskBoardPages::BUNDLE,
            layout: $this->pages->layout($this->twig),
        );
        $response = new Response($this->twig->render($this->templates['board_trashed'], [
            'page'       => $page,
            'entry'      => $entry,
            'name'       => $trashed->name,
            'canRestore' => $trashed->canRestore,
            'purgeOn'    => $entry->purgeOn($this->trash->retentionDays($entry->getTenantKey())),
        ]), Response::HTTP_NOT_FOUND);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $event->allowCustomResponseCode();
        $event->setResponse($response);
    }
}
