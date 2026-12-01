<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi;

use Nowo\TaskBoardBundle\Api\Hook\TaskApiUsersInterface;
use Nowo\TaskBoardBundle\Api\TaskApiCapability;
use Nowo\TaskBoardBundle\Api\TaskApiRefusal;
use Nowo\TaskBoardBundle\Api\Value\TaskApiUser;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\TaskQuestionManager;
use Nowo\TaskBoardBundle\Question\TaskQuestionRecipientCandidate;
use Nowo\TaskBoardBundle\Security\TaskBoardResourceAccessChecker;
use Nowo\TaskBoardBundle\User\TaskBoardUserLocator;
use Nowo\TaskBoardBundle\ValueObject\UserRef;
use Symfony\Component\HttpFoundation\Response;

use function array_is_list;
use function array_key_exists;
use function in_array;
use function is_array;
use function is_string;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Since 3.11.1 (Beacon Desktop, CLIENTS question 2026-12-01): the client API speaks of question recipients as
 * `user:<public id>` only — the id the client API gives every person (`TaskApiUsersInterface::apiId()`), never the
 * host's internal id inside the subject the recipient resolver issues (the default: `user:<internal id>`).
 *
 * - In: each `user:<public id>` of `POST tasks/{id}/questions` is the person `TaskApiUsersInterface::find()` names (the
 *   exact id back, REQ-SEC-006), then the first of the resolver's candidates for the caller as asker that this person
 *   answers for (`subjectIdsOf()`, the board's tenant). An unknown id, or someone who is not a candidate, is
 *   `422 invalid_recipient` (`field: recipients`) and nothing is stored. External candidates (a signed link, no person)
 *   cannot be named by a public id. For 3.10 clients (no BC break), an entry that is not a person's public id but exactly
 *   the resolver's id of one of the caller's candidates is still accepted as it is.
 * - Out: a stored subject is shown as `user:<public id>` when it is `user:<x>`, `x` is a user the bundle can find
 *   (`TaskBoardUserLocator`) and that user answers for this subject; otherwise as `null` (never the internal id). The
 *   asker, answerer and withdrawer ids are their public ids, or `null`.
 *
 * The Task API, MCP and the services keep the resolver's subjects unchanged. Stateless (worker mode): any memo lives in
 * the arrays of one call.
 *
 * @internal
 */
final readonly class TaskClientQuestionPeople
{
    public const PREFIX = 'user:';

    /** The error code of a recipient the caller may not name. */
    public const INVALID_RECIPIENT = 'invalid_recipient';

    public function __construct(
        private TaskApiUsersInterface $users,
        private TaskQuestionManager $questions,
        private TaskBoardUserLocator $locator,
        private TaskBoardResourceAccessChecker $access,
    ) {
    }

    /**
     * `403 forbidden` unless the caller may ask a question on the task: the token's `Comment` level (the Task API's
     * rule for `POST tasks/{id}/questions`) and the person's right ({@see TaskBoardResourceAccessChecker::canAskQuestion()}).
     *
     * @throws TaskClientApiException
     */
    public function requireAsk(TaskClientCall $call, Task $task): void
    {
        if (!TaskApiCapability::Comment->allows($call->principal->level) || !$this->access->canAskQuestion($call->principal->user, $task)) {
            throw new TaskClientApiException('forbidden', Response::HTTP_FORBIDDEN);
        }
    }

    /**
     * `GET tasks/{id}/questions/recipients`: the candidates the caller may ask on the task that the client can name, in
     * the resolver's order, each once: `{subjectId: "user:<public id>", label, user?: Person}` (`user` absent when the
     * host gives no profile).
     *
     * @return list<array{subjectId: string, label: string, user?: array<string, mixed>|null}>
     */
    public function recipients(TaskClientCall $call, Task $task, TaskClientSerializer $serializer): array
    {
        $tenant = $task->getBoard()->getTenantKey();
        $found  = [];
        foreach ($this->questions->candidates($call->principal->user, $task) as $candidate) {
            $user = $candidate->external ? null : $this->userOf($candidate->id, $tenant);
            $id   = $user === null ? null : $this->apiId($user);
            if ($id !== null && !isset($found[$id])) {
                $found[$id] = [$user, $candidate];
            }
        }
        $profiles = [];
        $users    = [];
        foreach ($found as [$user]) {
            $users[] = $user;
        }
        if ($users !== []) {
            $profiles = $this->users->profiles($users, $call->principal);
        }
        $rows = [];
        foreach ($found as $id => [, $candidate]) {
            $row     = ['subjectId' => self::PREFIX . $id, 'label' => $candidate->label];
            $profile = $profiles[$id] ?? null;
            if ($profile instanceof TaskApiUser) {
                $row['user'] = $serializer->user($profile);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The body of `POST tasks/{id}/questions` with each `user:<public id>` of `recipients` replaced by the resolver's
     * subject. A `recipients` that is not a list of strings is left as it is (the question rules answer it).
     *
     * @param array<string, mixed> $body
     *
     * @throws TaskClientApiException `422 invalid_recipient` (`field: recipients`) for an unknown person or a non-candidate
     *
     * @return array<string, mixed>
     */
    public function canonical(TaskClientCall $call, Task $task, array $body): array
    {
        $wanted = $body['recipients'] ?? null;
        if (!is_array($wanted) || !array_is_list($wanted)) {
            return $body;
        }
        $tenant     = $task->getBoard()->getTenantKey();
        $candidates = $this->questions->candidates($call->principal->user, $task);
        $subjects   = [];
        foreach ($wanted as $entry) {
            if (!is_string($entry)) {
                return $body;
            }
            $subjects[] = $this->subjectFor($entry, $candidates, $tenant) ?? throw new TaskClientApiException(self::INVALID_RECIPIENT, Response::HTTP_UNPROCESSABLE_ENTITY, ['field' => 'recipients']);
        }
        $body['recipients'] = $subjects;

        return $body;
    }

    /**
     * A question row of the client API (the Task API's shape) with every person and subject id as the client sees them.
     *
     * @param array<string, mixed> $row
     * @param array<string, string|null> $memo subject => client subject, for the rows of one call
     *
     * @return array<string, mixed>
     */
    public function row(array $row, TaskQuestion $question, array &$memo): array
    {
        $tenant = $question->getTask()->getBoard()->getTenantKey();
        if (is_array($row['recipients'] ?? null)) {
            foreach ($row['recipients'] as $index => $recipient) {
                if (is_array($recipient) && is_string($recipient['id'] ?? null)) {
                    $row['recipients'][$index]['id'] = $this->clientSubject($recipient['id'], $tenant, $memo);
                }
            }
        }
        if (is_array($row['asked_by'] ?? null)) {
            $row['asked_by']['id'] = $this->apiIdOf($question->getAskedBy());
        }
        if (is_array($row['withdrawn']['by'] ?? null)) {
            $row['withdrawn']['by']['id'] = $this->apiIdOf($question->getWithdrawnBy());
        }
        $answers = [];
        foreach ($question->getAnswers() as $answer) {
            $answers[$answer->getId()] = $answer->getAnsweredBy();
        }
        if (is_array($row['answer'] ?? null)) {
            $row['answer'] = $this->answer($row['answer'], $answers, $tenant, $memo);
        }
        if (is_array($row['answers'] ?? null)) {
            foreach ($row['answers'] as $index => $shown) {
                $row['answers'][$index] = is_array($shown) ? $this->answer($shown, $answers, $tenant, $memo) : $shown;
            }
        }

        return $row;
    }

    /**
     * @param array<mixed> $shown an answer of the row
     * @param array<string, object|null> $answeredBy the question's answerers by answer id
     * @param array<string, string|null> $memo
     *
     * @return array<mixed>
     */
    private function answer(array $shown, array $answeredBy, ?string $tenant, array &$memo): array
    {
        $shown['subject_id'] = is_string($shown['subject_id'] ?? null) ? $this->clientSubject($shown['subject_id'], $tenant, $memo) : null;
        if (is_array($shown['answered_by'] ?? null)) {
            $id                         = $shown['id'] ?? null;
            $shown['answered_by']['id'] = is_string($id) ? $this->apiIdOf($answeredBy[$id] ?? null) : null;
        }

        return $shown;
    }

    /**
     * The candidate `$entry` names, read two ways: as `user:<public id>` (the person, then the candidate that person answers
     * for) and, for 3.10 clients, as the resolver's own id of a candidate. Since 3.11.1 (audit ZGS-L3): when both readings
     * name a candidate and they differ, the entry is ambiguous (`422 invalid_recipient`, `reason: ambiguous`); otherwise
     * the reading that names a candidate wins. A host whose public ids can equal the resolver's subject ids (numeric ids on
     * both sides) should not rely on the legacy reading: clients send the `subjectId` of the recipients route.
     *
     * @param list<TaskQuestionRecipientCandidate> $candidates
     *
     * @throws TaskClientApiException `422 invalid_recipient` (`reason: ambiguous`)
     */
    private function subjectFor(string $entry, array $candidates, ?string $tenant): ?string
    {
        $byPublicId = null;
        $apiId      = str_starts_with($entry, self::PREFIX) ? substr($entry, strlen(self::PREFIX)) : '';
        $user       = $apiId === '' ? null : $this->users->find($apiId);
        // REQ-SEC-006: exactly this person (a folding collation may answer a look-alike).
        if ($user !== null && $this->apiId($user) === $apiId) {
            $answersFor = $this->questions->subjectIdsOf($user, $tenant);
            foreach ($candidates as $candidate) {
                if (!$candidate->external && in_array($candidate->id, $answersFor, true)) {
                    $byPublicId = $candidate->id;

                    break;
                }
            }
        }
        // 3.10 clients (no BC break): the resolver's own id of a candidate, exactly as it is.
        $byResolverId = null;
        foreach ($candidates as $candidate) {
            if ($candidate->id === $entry) {
                $byResolverId = $candidate->id;

                break;
            }
        }
        if ($byPublicId !== null && $byResolverId !== null && $byPublicId !== $byResolverId) {
            throw new TaskClientApiException(self::INVALID_RECIPIENT, Response::HTTP_UNPROCESSABLE_ENTITY, ['field' => 'recipients', 'reason' => 'ambiguous']);
        }

        return $byPublicId ?? $byResolverId;
    }

    /**
     * @param array<string, string|null> $memo
     */
    private function clientSubject(string $subject, ?string $tenant, array &$memo): ?string
    {
        if (!array_key_exists($subject, $memo)) {
            $user           = $this->userOf($subject, $tenant);
            $id             = $user === null ? null : $this->apiId($user);
            $memo[$subject] = $id === null ? null : self::PREFIX . $id;
        }

        return $memo[$subject];
    }

    /** The user behind a `user:<x>` subject, when that user answers for exactly this subject. */
    private function userOf(string $subject, ?string $tenant): ?object
    {
        if (!str_starts_with($subject, self::PREFIX) || strlen($subject) === strlen(self::PREFIX)) {
            return null;
        }
        $user = $this->locator->find(UserRef::ofId(substr($subject, strlen(self::PREFIX))));

        return $user !== null && in_array($subject, $this->questions->subjectIdsOf($user, $tenant), true) ? $user : null;
    }

    private function apiIdOf(?object $user): ?string
    {
        return $user === null ? null : $this->apiId($user);
    }

    private function apiId(object $user): ?string
    {
        try {
            $id = $this->users->apiId($user);
        } catch (TaskApiRefusal) {
            return null;
        }

        return $id !== '' ? $id : null;
    }
}
