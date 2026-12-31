<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use Nowo\TaskBoardBundle\Security\TaskBoardAccessVerdicts;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use WeakReference;

/**
 * Since 3.35.0 (TB-VIEWS-ALL-TASKS): the board access verdicts of one request ({@see TaskBoardAccessVerdicts}), kept in
 * that request's attributes — never in a service — and only for the security token it was built under. A new request, a
 * new token or a Doctrine flush starts from an empty memo.
 */
final class BoardAccessVerdictMemo
{
    /** @var array<string, array{0: bool, 1: bool}> key => [viewable, read-only] */
    private array $verdicts = [];

    /** @var WeakReference<TokenInterface>|null */
    private readonly ?WeakReference $token;

    public function __construct(?TokenInterface $token)
    {
        $this->token = $token instanceof TokenInterface ? WeakReference::create($token) : null;
    }

    /** Whether the memo was built under `$token` (the same object, still alive; none for none). */
    public function isFor(?TokenInterface $token): bool
    {
        return $this->token instanceof WeakReference ? $token instanceof TokenInterface && $this->token->get() === $token : !$token instanceof TokenInterface;
    }

    /** @return array{0: bool, 1: bool}|null */
    public function get(string $key): ?array
    {
        return $this->verdicts[$key] ?? null;
    }

    /**
     * @param array{0: bool, 1: bool} $verdict
     *
     * @return array{0: bool, 1: bool}
     */
    public function set(string $key, array $verdict): array
    {
        // @igor-ignore - a per-request value object kept in the Request's attributes, never in a shared service.
        $this->verdicts[$key] = $verdict;

        return $verdict;
    }
}
