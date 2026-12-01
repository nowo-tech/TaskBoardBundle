<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Realtime;

/**
 * Since 3.10.0 (Beacon spec 267 FR-010 – FR-012, contract C-3, optional: `change_publisher`): where the bundle hands the
 * changes of a request, a console command or a Messenger message, **after** they are committed, so the host can tell
 * live clients (Beacon: a Mercure update on `/nowo-task-board/users/<publicId>` of each person who may read the task now).
 *
 * - **Ids only**: a {@see TaskBoardChange} carries a type, the task and board ids and a time; never a title, a text or a
 *   name. The host decides who receives it (the bundle knows nothing of the readers) and checks access when it publishes.
 * - **Batched**: one call per batch, deduplicated per type and task, at most {@see TaskBoardChangeCollector::BATCH_SIZE}
 *   changes per call (a larger batch is several calls). Called after the response was sent (`kernel.terminate`), at
 *   `console.terminate` and after each Messenger message.
 * - **Never blocks**: an exception is logged by class and dropped (clients fall back to `GET changes`); keep it cheap
 *   (dispatch a Messenger message, publish asynchronously).
 *
 * Worker mode: keep nothing of a batch on the service.
 */
interface TaskBoardChangePublisherInterface
{
    /**
     * @param non-empty-list<TaskBoardChange> $changes
     */
    public function publish(array $changes): void;
}
