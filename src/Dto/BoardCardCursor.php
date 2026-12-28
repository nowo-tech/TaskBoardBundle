<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Dto;

use DateTimeImmutable;
use JsonException;
use Nowo\TaskBoardBundle\View\BoardCardView;

use function base64_decode;
use function base64_encode;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function rtrim;
use function strlen;
use function strtr;

use const JSON_THROW_ON_ERROR;

/**
 * Since 3.34.0 (TB-BOARD-ALL-TASKS): where the next cards of a column start — the keyset `(position, createdAt, id)` of the
 * last card loaded, as an opaque base64url JSON token (`?after=`). Unique, so a batch never repeats nor skips a card of an
 * unchanged column (no OFFSET).
 */
final readonly class BoardCardCursor
{
    private const MAX_TOKEN = 512;

    public function __construct(
        public int $position,
        public DateTimeImmutable $createdAt,
        public string $id,
    ) {
    }

    public static function after(BoardCardView $card): self
    {
        return new self($card->position, $card->createdAt, $card->id);
    }

    public function toToken(): string
    {
        $json = json_encode(['p' => $this->position, 'c' => $this->createdAt->format('Y-m-d H:i:s.u'), 'i' => $this->id], JSON_THROW_ON_ERROR);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /** The cursor of a token; null when it does not decode (the endpoint answers 400). */
    public static function fromToken(string $token): ?self
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN) {
            return null;
        }
        $json = base64_decode(strtr($token, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($data) || !is_int($data['p'] ?? null) || !is_string($data['c'] ?? null) || !is_string($data['i'] ?? null) || $data['i'] === '') {
            return null;
        }
        $created = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $data['c']);

        return $created instanceof DateTimeImmutable ? new self($data['p'], $created, $data['i']) : null;
    }
}
