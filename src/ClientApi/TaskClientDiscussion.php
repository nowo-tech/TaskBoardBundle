<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi;

use Nowo\TaskBoardBundle\Api\Operation\TaskApiQuestionOperations;
use Nowo\TaskBoardBundle\Api\Operation\TaskApiTaskOperations;
use Nowo\TaskBoardBundle\Api\TaskApiInput;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\TaskQuestionManager;
use Nowo\TaskBoardBundle\Service\TaskCommentPolicy;
use Symfony\Component\HttpFoundation\Response;

use function array_key_exists;
use function array_keys;
use function array_search;
use function is_int;
use function is_string;
use function preg_match;
use function trim;

/**
 * Since 3.10.0 (client API v1, Beacon Desktop BD-4, Beacon spec 267 "TaskBoard 3.9 client API" row): comment on a task,
 * ask a question on it and answer a question, through the Task API's operations (the guard: reach, context, plan, the
 * `Comment` capability; `TaskCommentManager` with mentions; `TaskQuestionManager` with the person's right, one
 * transaction and the version check; the audit `API_WRITE` with channel `app`). It adds no second copy of a rule.
 *
 * The task (or the question's task) is looked up in the request's context first: anything out of reach is `404`. Stateless.
 */
final readonly class TaskClientDiscussion
{
    /** The fields of `POST tasks/{id}/comments`. */
    public const COMMENT_FIELDS = ['text'];

    /** The fields of `POST tasks/{id}/questions`, with the Task API's names. */
    public const ASK_FIELDS = ['text' => 'text', 'recipients' => 'recipients', 'options' => 'options', 'choice' => 'choice', 'allowOther' => 'allow_other', 'context' => 'context', 'dueOn' => 'due_date'];

    /** The fields of `POST questions/{id}/answer`, with the Task API's names. */
    public const ANSWER_FIELDS = ['options' => 'options', 'otherText' => 'other_text', 'version' => 'version'];

    public function __construct(
        private TaskClientReader $reader,
        private TaskApiTaskOperations $tasks,
        private ?TaskApiQuestionOperations $questions = null,
        private ?TaskQuestionManager $questionManager = null,
        // Since 3.11.1: `user:<public id>` recipients (null: questions are off).
        private ?TaskClientQuestionPeople $people = null,
        private ?TaskClientSerializer $serializer = null,
    ) {
    }

    /**
     * Since 3.11.1: `GET tasks/{id}/questions/recipients` — `200 {recipients: [{subjectId, label, user?}]}`, the people the
     * caller may ask on the task (`subjectId` is `user:<public id>`, sent back as it is in `POST tasks/{id}/questions`).
     * `404` when questions are off or the task is out of reach; `403 forbidden` when the caller may not ask.
     *
     * @return array{recipients: list<array<string, mixed>>}
     */
    public function recipients(TaskClientCall $call, string $taskId): array
    {
        $people     = $this->people ?? throw TaskClientApiException::notFound();
        $serializer = $this->serializer ?? throw TaskClientApiException::notFound();
        $task       = $this->reader->taskOf($call, $taskId);
        $people->requireAsk($call, $task);

        return ['recipients' => $people->recipients($call, $task, $serializer)];
    }

    /**
     * `POST tasks/{id}/comments` `{text}`: `201 {comment}`.
     *
     * @param array<string, mixed> $body
     *
     * @return array{0: array<string, mixed>, 1: Task}
     */
    public function comment(TaskClientCall $call, string $taskId, array $body): array
    {
        TaskClientInput::only($body, self::COMMENT_FIELDS);
        $text = TaskClientInput::string($body, 'text');
        if (trim($text) === '') {
            throw TaskClientApiException::invalidField('text');
        }
        $task = $this->reader->taskOf($call, $taskId);
        try {
            // @igor-ignore - Call on a stateless readonly service (persists through Doctrine); no state kept in the worker.
            $comment = $this->tasks->addComment($call->principal, $task->getId(), new TaskApiInput(['comment_text' => $text]));
        } catch (TaskApiRefusal $refusal) {
            throw $refusal->status === Response::HTTP_BAD_REQUEST ? TaskClientApiException::invalidField('text') : $refusal;
        }

        return [['comment' => $this->reader->commentRow($call, $comment)], $task];
    }

    /**
     * Since 3.22.0: `PUT tasks/{id}/vote` (`$up`) and `DELETE tasks/{id}/vote`: `200 {ok: true, votes, voted}` through the Task
     * API's vote operation (reach, the right to vote = view + comment as {@see TaskCommentPolicy::canVote()},
     * the vote manager, the audit). Idempotent. Refusals: `404 not_found` (out of reach), `403 forbidden`, `409 votes_disabled`,
     * `409 task_archived`.
     *
     * @return array{0: array<string, mixed>, 1: Task}
     */
    public function vote(TaskClientCall $call, string $taskId, bool $up): array
    {
        // @igor-ignore - Call on a stateless readonly service (persists through Doctrine); no state kept in the worker.
        $result = $this->tasks->vote($call->principal, $taskId, $up);

        return [['ok' => true, 'votes' => $result['votes'], 'voted' => $result['voted']], $result['task']];
    }

    /**
     * `POST tasks/{id}/questions`: `201 {question}`.
     *
     * @param array<string, mixed> $body
     *
     * @return array{0: array<string, mixed>, 1: Task}
     */
    public function ask(TaskClientCall $call, string $taskId, array $body): array
    {
        $questions = $this->questions ?? throw TaskClientApiException::notFound();
        TaskClientInput::only($body, array_keys(self::ASK_FIELDS));
        $task = $this->reader->taskOf($call, $taskId);
        // Since 3.11.1: `user:<public id>` recipients in the resolver's ids (`422 invalid_recipient` before anything is stored).
        // Audit ZGS-L1: the right to ask first (`403 forbidden`), so a caller who may not ask learns nothing about who is a
        // candidate. An archived task skips both: the question rules answer `409 task_closed`, as before.
        if (!$task->isArchived() && $this->people instanceof TaskClientQuestionPeople) {
            $this->people->requireAsk($call, $task);
            $body = $this->people->canonical($call, $task, $body);
        }
        $question = $this->questionCall(fn (): TaskQuestion => $questions->ask($call->principal, $task->getId(), $this->input($body, self::ASK_FIELDS)), self::ASK_FIELDS);

        return [['question' => $this->reader->questionRow($call, $question)], $task];
    }

    /**
     * `POST questions/{id}/answer` `{options, otherText?, version}` (`version` required, audit ZGD-L1): `200 {question}`.
     *
     * @param array<string, mixed> $body
     *
     * @return array{0: array<string, mixed>, 1: Task}
     */
    public function answer(TaskClientCall $call, string $questionId, array $body): array
    {
        $questions = $this->questions ?? throw TaskClientApiException::notFound();
        TaskClientInput::only($body, array_keys(self::ANSWER_FIELDS));
        // Audit ZGD-L1: the version the client read is required, so an answer never silently replaces a newer one.
        if (!is_int($body['version'] ?? null)) {
            throw TaskClientApiException::invalidField('version');
        }
        // REQ-SEC-006: exactly this id (a folding collation may answer a look-alike); its task in the context, else 404.
        $found = $this->questionManager?->find($questionId);
        if (!$found instanceof TaskQuestion || $found->getId() !== $questionId) {
            throw TaskClientApiException::notFound();
        }
        $this->reader->taskOf($call, $found->getTask()->getId());
        $question = $this->questionCall(fn (): TaskQuestion => $questions->answer($call->principal, $questionId, $this->input($body, self::ANSWER_FIELDS)), self::ANSWER_FIELDS);

        return [['question' => $this->reader->questionRow($call, $question)], $question->getTask()];
    }

    /**
     * The client's body with the Task API's field names.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $names
     */
    private function input(array $body, array $names): TaskApiInput
    {
        $fields = [];
        foreach ($names as $client => $api) {
            if (array_key_exists($client, $body)) {
                $fields[$api] = $body[$client];
            }
        }

        return new TaskApiInput($fields);
    }

    /**
     * The question operations' refusals in the client API's words.
     *
     * @param callable(): TaskQuestion $write
     * @param array<string, string> $names
     */
    private function questionCall(callable $write, array $names): TaskQuestion
    {
        try {
            return $write();
        } catch (TaskApiRefusal $refusal) {
            // A typed field names itself in `extra`, a value of the wrong type in the message (`Invalid <field>`).
            $field = $refusal->extra['field'] ?? (preg_match('/^Invalid ([a-z_]+)$/D', $refusal->getMessage(), $match) === 1 ? $match[1] : null);
            $field = is_string($field) ? (array_search($field, $names, true) ?: $field) : null;

            throw match ($refusal->ecode) {
                TaskApiRefusal::CONFLICT_PARTIAL                                                       => new TaskClientApiException('conflict', Response::HTTP_CONFLICT, ['currentVersion' => $refusal->extra['current_version'] ?? null]),
                TaskApiQuestionOperations::WITHDRAWN                                                   => new TaskClientApiException('question_withdrawn', Response::HTTP_CONFLICT),
                TaskApiQuestionOperations::TASK_CLOSED                                                 => new TaskClientApiException('task_closed', Response::HTTP_CONFLICT),
                TaskApiQuestionOperations::FORBIDDEN                                                   => new TaskClientApiException('forbidden', Response::HTTP_FORBIDDEN),
                TaskApiQuestionOperations::INVALID_QUESTION, TaskApiQuestionOperations::INVALID_ANSWER => new TaskClientApiException('invalid_field', Response::HTTP_BAD_REQUEST, ['field' => $field]),
                default                                                                                => $refusal->status === Response::HTTP_BAD_REQUEST ? new TaskClientApiException('invalid_field', Response::HTTP_BAD_REQUEST, ['field' => $field]) : $refusal,
            };
        }
    }
}
