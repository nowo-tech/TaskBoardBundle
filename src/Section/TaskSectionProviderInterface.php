<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Section;

/**
 * Since 3.8.0: host sections of the task page and the task panel. A host or another bundle implements it; with
 * `autoconfigure` the service is tagged `nowo_task_board.task_section_provider` (or tag it by hand). Several providers
 * may exist.
 *
 * Bundle-owned value objects only (REQ-ARCH-001 rule 3). The bundle asks a provider only for a viewer who may view the
 * task (and, with tenancy, only for a task of the request's tenant); the provider then applies its own check and returns
 * only the sections this viewer may see. A provider that fails is left out and logged; the page still renders. A key
 * already returned (by `templates.task_sections` or an earlier provider) is left out.
 *
 * Called once per task page or panel render. Resolve everything per call: no viewer, task or result in a property
 * (FrankenPHP worker mode with the kernel kept between requests, REQ-RUNTIME-002).
 */
interface TaskSectionProviderInterface
{
    /**
     * @return iterable<TaskSection>
     */
    public function sections(TaskSectionViewer $viewer): iterable;
}
