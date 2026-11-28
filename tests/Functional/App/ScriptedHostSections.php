<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\App;

use Nowo\TaskBoardBundle\Section\TaskSection;
use Nowo\TaskBoardBundle\Section\TaskSectionPosition;
use Nowo\TaskBoardBundle\Section\TaskSectionProviderInterface;
use Nowo\TaskBoardBundle\Section\TaskSectionViewer;
use Nowo\TaskBoardBundle\Section\TaskTabVisibilityInterface;

use function in_array;

/**
 * Since 3.8.0: a host section provider and tab visibility check of the functional kernel (`__host_sections: true`): a
 * labelled section after the activity for the viewers in {@see self::$sectionUsers}, the tabs in {@see self::$visibleTabs}.
 */
final class ScriptedHostSections implements TaskSectionProviderInterface, TaskTabVisibilityInterface
{
    /** @var list<string> */
    public static array $sectionUsers = [];

    /** @var list<string> */
    public static array $visibleTabs = [];

    /** @var list<TaskSectionViewer> */
    public static array $viewers = [];

    public static function reset(): void
    {
        self::$sectionUsers = [];
        self::$visibleTabs  = [];
        self::$viewers      = [];
    }

    public function sections(TaskSectionViewer $viewer): iterable
    {
        self::$viewers[] = $viewer;
        if (in_array($viewer->userId, self::$sectionUsers, true)) {
            yield new TaskSection('crm', 'host_crm.html.twig', TaskSectionPosition::AfterActivity, label: 'Client', icon: 'users', variables: ['client' => 'Acme']);
        }
    }

    public function isTabVisible(string $tabKey, TaskSectionViewer $viewer): bool
    {
        return in_array($tabKey, self::$visibleTabs, true);
    }
}
