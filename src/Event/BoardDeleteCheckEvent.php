<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Event;

use DateTimeImmutable;
use Nowo\TaskBoardBundle\Support\ActorId;
use Symfony\Contracts\EventDispatcher\Event;

use function trim;

/**
 * Since 3.11.0 (Beacon 2026-12-01): {@see TaskBoardEvents::BOARD_DELETE_CHECK} — the *Delete board* dialog is about to be
 * shown, or its confirmation posted, by someone who may manage the board. A listener adds warning lines the dialog shows
 * ("3 automations use this board; they will stop") or refuses the deletion with a reason (the dialog shows it instead of
 * the confirmation, and a posted confirmation deletes nothing). Plain text (escaped). Access stays the board's manage
 * decision (`BoardAccessCheckEvent::ACTION_MANAGE`): deny there to hide the action; refuse here to explain why a board
 * the person manages cannot go.
 */
final class BoardDeleteCheckEvent extends Event
{
    public readonly DateTimeImmutable $occurredAt;

    /** @var list<string> */
    private array $warnings = [];

    private ?string $refusal = null;

    public function __construct(
        public readonly string $boardId,
        public readonly ?string $tenantKey,
        /** The tasks the deletion erases (their tracked time is kept, detached). */
        public readonly int $taskCount,
        private readonly object $user,
    ) {
        $this->occurredAt = new DateTimeImmutable();
    }

    /** The id of the person deleting the board (`getId()` as a string; null without a usable id). */
    public function getUserId(): ?string
    {
        return ActorId::of($this->user);
    }

    /** Adds a warning line; a blank text is ignored. */
    public function addWarning(string $message): void
    {
        $message = trim($message);
        if ($message !== '') {
            // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
            $this->warnings[] = $message;
        }
    }

    /** @return list<string> */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * Refuses the deletion with the reason shown to the person; a blank reason refuses with the bundle's own text. A
     * refusal sticks: the first reason given is kept.
     */
    public function refuse(string $reason = ''): void
    {
        if ($this->refusal === null || $this->refusal === '') {
            // @igor-ignore - Request-scoped Event DTO; not a shared worker service.
            $this->refusal = trim($reason);
        }
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }

    /** The reason of a refusal ('' = none given), null when not refused. */
    public function getRefusal(): ?string
    {
        return $this->refusal;
    }
}
