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

    /** Since 3.34.0 (audit ZRO-L1): the range of the `position` column (a 32-bit integer on every platform). */
    private const POSITION_MIN = -2147483648;

    private const POSITION_MAX = 2147483647;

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
        // Audit ZRO-L1: a forged position outside the column's range or a year PostgreSQL / MySQL cannot compare (below
        // 1000) would reach the database as an error (500); both are refused like any other bad token.
        if ($data['p'] < self::POSITION_MIN || $data['p'] > self::POSITION_MAX) {
            return null;
        }
        $created = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $data['c']);
        if (!$created instanceof DateTimeImmutable || (int) $created->format('Y') < 1000 || (int) $created->format('Y') > 9999) {
            return null;
        }

        return new self($data['p'], $created, $data['i']);
    }
}
