<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider;

use function array_keys;
use function array_map;
use function in_array;

/**
 * Since 1.27.0 (audit GW-L6): the reply requests a run may still spend, shared with the adapter for one task's comments.
 */
final class ReplyBudget
{
    public int $used = 0;

    /** Threads left unread because the budget ran out. */
    public int $skipped = 0;

    /**
     * Since 3.31.0 (audit ZQU-v-L1): threads left unread because the task's own cap (`max_comments_per_task`, a total
     * per task) was reached; never deferred (a later read hits the same cap).
     */
    public int $capped = 0;

    /**
     * Since 3.31.0 (ClickUp P1): where the comments of the task are read from (an adapter's cursor of older comments,
     * given back by {@see self::$next} on an earlier read); null = the newest.
     */
    public ?string $from = null;

    /**
     * Since 3.31.0 (ClickUp P1): set by an adapter that stopped at its per-read cap with older comments left: the cursor
     * to read them from. The sync writes it to the backlog (`comments`), so the cap is a budget, not a total.
     */
    public ?string $next = null;

    /** Since 1.28.0: {@see self::wants()} found a thread longer than what is kept. */
    private bool $grown = false;

    /** Since 3.35.1: the thread {@see self::wants()} was last asked about, and the threads read with this budget. */
    private ?string $asked = null;

    /** @var array<string, true> */
    private array $taken = [];

    /**
     * @param array<string, int> $storedReplies comment id => replies kept here
     * @param list<string> $readThreads since 3.35.1: threads of this version an earlier read finished
     */
    public function __construct(private readonly int $limit, private readonly bool $alreadyRead = false, private readonly array $storedReplies = [], private readonly array $readThreads = [])
    {
    }

    /** Since 1.27.0: this version of the task's threads was read: no request, nothing to report. */
    public static function alreadyRead(): self
    {
        return new self(0, true);
    }

    /**
     * Since 1.28.0: nobody has confirmed that a new reply moves ClickUp's `date_updated`. With the version already read, a
     * comment whose `reply_count` is above what is kept here is still read, within the run's limit.
     *
     * @param array<string, int> $storedReplies comment id => replies kept here
     */
    public static function alreadyReadExcept(array $storedReplies, int $limit): self
    {
        return new self($limit, true, $storedReplies);
    }

    /** Whether this thread needs a request at all. An adapter that never asks keeps the 1.27 rule: no request. */
    public function wants(string $commentId, int $replyCount): bool
    {
        // @igor-ignore - Built per sync run, not a shared service.
        $this->asked = $commentId;
        if (!$this->alreadyRead) {
            return !$this->isRead($commentId);
        }
        // @igor-ignore - Built per sync run, not a shared service.
        $this->grown = $this->misses($commentId, $replyCount);

        return $this->grown;
    }

    /** Since 3.35.1: whether an earlier read of this version of the task already read the thread. */
    public function isRead(string $commentId): bool
    {
        return in_array($commentId, $this->readThreads, true);
    }

    /** Since 3.35.1: whether the thread has replies not kept here yet: an adapter spends the budget on these first. */
    public function misses(string $commentId, int $replyCount): bool
    {
        return $replyCount > ($this->storedReplies[$commentId] ?? 0);
    }

    /**
     * Since 3.35.1: the threads read with this budget, of an adapter that asks {@see self::wants()} for each one.
     *
     * @return list<string>
     */
    public function threadsRead(): array
    {
        return array_map(strval(...), array_keys($this->taken));
    }

    /** True when one more request may be made (and counts it). */
    public function take(): bool
    {
        if ($this->alreadyRead && !$this->grown) {
            return false;
        }
        // @igor-ignore - Built per sync run, not a shared service.
        $this->grown = false;
        if ($this->used >= $this->limit) {
            // @igor-ignore - Built per sync run, not a shared service.
            $this->skipped += $this->alreadyRead ? 0 : 1;

            return false;
        }
        // @igor-ignore - Built per sync run, not a shared service.
        ++$this->used;
        if ($this->asked !== null) {
            // @igor-ignore - Built per sync run, not a shared service.
            $this->taken[$this->asked] = true;
            // @igor-ignore - Built per sync run, not a shared service.
            $this->asked = null;
        }

        return true;
    }
}
