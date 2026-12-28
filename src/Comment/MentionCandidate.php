<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Comment;

use Nowo\TaskBoardBundle\Event\TaskMentionEvent;

use function is_string;
use function method_exists;
use function str_contains;
use function trim;

/**
 * Since 1.16: a person who may be @mentioned on a task — the id stored with the comment, the name typed after "@"
 * and the user object handed to {@see TaskMentionEvent}.
 */
final readonly class MentionCandidate
{
    public function __construct(
        public string $id,
        public string $label,
        public object $user,
    ) {
    }

    /**
     * Since 3.34.0: whether `$text` mentions this person: "@" and the label, or "@" and the person's e-mail (as API
     * clients and comments written before 3.34.0 did; the e-mail is matched, never shown: the label is the name).
     */
    public function isWrittenIn(string $text): bool
    {
        if (str_contains($text, '@' . $this->label)) {
            return true;
        }
        $email = method_exists($this->user, 'getEmail') ? $this->user->getEmail() : ($this->user->email ?? null);

        return is_string($email) && trim($email) !== '' && str_contains($text, '@' . trim($email));
    }
}
