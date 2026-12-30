<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Exception;

/**
 * Since 3.35.1: an {@see ProviderErrorCode::InvalidResponse} that says which of three things happened — a status nobody
 * expects, an answer that cannot be read, or a readable answer with nothing of what was asked — and the shape of the
 * answer for the log: list or object, how many entries, and the top-level key names of a fixed list. Never an id, a value
 * or a part of the body.
 */
final class ProviderAnswerException extends ProviderException
{
    public const UNEXPECTED_STATUS = 'unexpected_status';

    public const UNREADABLE = 'unreadable_answer';

    public const NOTHING_ASKED_FOR = 'nothing_asked_for';

    /**
     * @param self::* $reason
     * @param array{type: string, entries?: int, bytes?: int, known_keys?: list<string>} $shape
     */
    public function __construct(
        public readonly string $reason,
        public readonly ?int $status = null,
        public readonly array $shape = ['type' => 'none'],
    ) {
        parent::__construct(ProviderErrorCode::InvalidResponse);
    }
}
