<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\ClientApi;

use Nowo\TaskBoardBundle\Api\Hook\TaskApiUsersInterface;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskClientFileResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskClientFileUrlResolverInterface;
use Nowo\TaskBoardBundle\ClientApi\Contract\TaskClientRealtimeInterface;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientFileUrl;
use Nowo\TaskBoardBundle\ClientApi\Model\TaskClientRealtimeSubscription;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Response;

use function array_key_exists;
use function base64_decode;
use function count;
use function explode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function mb_substr;
use function parse_url;
use function preg_match;
use function preg_replace;
use function str_repeat;
use function strlen;
use function strtolower;
use function strtr;
use function trim;

/**
 * Since 3.10.0 (client API v1, Beacon Desktop BD-4, Beacon spec 267 blocks C and D): `GET realtime` and
 * `GET tasks/{id}/files/{fileId}`, over the host's {@see TaskClientRealtimeInterface} and
 * {@see TaskClientFileUrlResolverInterface}. The bundle never trusts what the host hands it blindly: a realtime token
 * must be a subscribe-only JWT for exactly the caller's topic and live at most 900 seconds, a file URL must be `https://`
 * and live at most 300 seconds; anything wider is a host error (`500 server_error`, logged, nothing given to the client).
 *
 * Stateless (worker mode): nothing of a request is kept on the service.
 */
final readonly class TaskClientLive
{
    /** The topic of a person: this prefix and the person's public id (`TaskApiUsersInterface::apiId()`). */
    public const TOPIC_PREFIX = '/nowo-task-board/users/';

    /** Longest lifetime of a realtime token (seconds). */
    public const MAX_TOKEN_LIFETIME = 900;

    /** Longest lifetime of a signed file URL (seconds). */
    public const MAX_FILE_URL_LIFETIME = 300;

    /** Clock skew accepted between the host's `exp` and the bundle's clock (seconds). */
    private const SKEW = 5;

    /** A public id that may stand in a topic. */
    private const PUBLIC_ID = '/^[A-Za-z0-9._:-]{1,128}$/D';

    /** A media type. */
    private const MIME = '#^[A-Za-z0-9!\#$&^_.+-]{1,63}/[A-Za-z0-9!\#$&^_.+-]{1,63}$#D';

    public function __construct(
        private TaskClientReader $reader,
        private TaskApiUsersInterface $users,
        private ?TaskClientRealtimeInterface $realtime = null,
        private ?TaskClientFileResolverInterface $files = null,
        private LoggerInterface $logger = new NullLogger(),
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /** Whether `GET realtime` can answer (`me.features.realtime`). */
    public function hasRealtime(): bool
    {
        return $this->realtime instanceof TaskClientRealtimeInterface;
    }

    /** Whether `GET tasks/{id}/files/{fileId}` can answer (`me.features.files`). */
    public function hasFiles(): bool
    {
        return $this->files instanceof TaskClientFileUrlResolverInterface;
    }

    /**
     * `GET realtime`: `{hubUrl, topic, token, expiresIn}`.
     *
     * @return array{hubUrl: string, topic: string, token: string, expiresIn: int}
     */
    public function realtime(TaskClientCall $call): array
    {
        if (!$this->realtime instanceof TaskClientRealtimeInterface) {
            throw TaskClientApiException::notFound();
        }
        $id = $this->users->apiId($call->principal->user);
        if (preg_match(self::PUBLIC_ID, $id) !== 1) {
            throw $this->hostError('TaskApiUsersInterface::apiId() must answer 1 to 128 characters [A-Za-z0-9._:-] to build a realtime topic.');
        }
        $topic        = self::TOPIC_PREFIX . $id;
        $subscription = $this->realtime->subscription($call->client, $topic);
        if (!$subscription instanceof TaskClientRealtimeSubscription) {
            throw TaskClientApiException::notFound();
        }
        if (!self::isHubUrl($subscription->hubUrl) || $subscription->expiresIn < 1 || $subscription->expiresIn > self::MAX_TOKEN_LIFETIME) {
            throw $this->hostError('TaskClientRealtimeInterface: the hub URL must be https:// and expiresIn 1 to 900 seconds.');
        }
        if (!$this->isSubscribeOnly($subscription->token, $topic)) {
            throw $this->hostError('TaskClientRealtimeInterface: the token must be a JWT that subscribes to exactly the given topic, with no publish claim, expiring within 900 seconds.');
        }

        return ['hubUrl' => $subscription->hubUrl, 'topic' => $topic, 'token' => $subscription->token, 'expiresIn' => $subscription->expiresIn];
    }

    /**
     * `GET tasks/{id}/files/{fileId}`: `{url, expiresAt, name, size, mime}`.
     *
     * @return array{url: string, expiresAt: string|null, name: string, size: int, mime: string}
     */
    public function file(TaskClientCall $call, string $taskId, string $fileId): array
    {
        // The task first, on this request and in this context (404 for anything out of reach).
        $task = $this->reader->taskOf($call, $taskId);
        if (!$this->files instanceof TaskClientFileUrlResolverInterface) {
            throw TaskClientApiException::notFound();
        }
        $file = $this->files->fileUrl($call->client, $task->getId(), $fileId);
        if (!$file instanceof TaskClientFileUrl) {
            throw TaskClientApiException::notFound();
        }
        $now  = $this->clock->now()->getTimestamp();
        $left = $file->expiresAt->getTimestamp() - $now;
        if (!self::isHttps($file->url) || $left <= 0 || $left > self::MAX_FILE_URL_LIFETIME || $file->size < 0) {
            throw $this->hostError('TaskClientFileUrlResolverInterface: the URL must be https://, expire within 300 seconds, and the size must not be negative.');
        }
        $name = mb_substr(trim((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $file->name)), 0, 255);

        return [
            'url'       => $file->url,
            'expiresAt' => TaskClientSerializer::date($file->expiresAt),
            'name'      => $name,
            'size'      => $file->size,
            'mime'      => preg_match(self::MIME, $file->mime) === 1 ? strtolower($file->mime) : 'application/octet-stream',
        ];
    }

    /** `https://` with a host; `http://` only for a local hub (development). */
    private static function isHubUrl(string $url): bool
    {
        if (self::isHttps($url)) {
            return true;
        }
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? null) === 'http' && in_array($parts['host'] ?? null, ['localhost', '127.0.0.1', '[::1]'], true);
    }

    private static function isHttps(string $url): bool
    {
        $parts = preg_match('/[\s\x00-\x1F\x7F]/', $url) === 1 ? false : parse_url($url);

        return is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== '';
    }

    /**
     * The token's claims (unverified: the host signed it, the hub verifies it): exactly `[$topic]` to subscribe to, no
     * publish right, an expiry in the next 900 seconds, and a signing algorithm.
     */
    private function isSubscribeOnly(string $token, string $topic): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return false;
        }
        $header = self::segment($parts[0]);
        $claims = self::segment($parts[1]);
        if ($header === null || $claims === null || !is_string($header['alg'] ?? null) || strtolower($header['alg']) === 'none' || $parts[2] === '') {
            return false;
        }
        $mercure = $claims['mercure'] ?? null;
        $exp     = $claims['exp'] ?? null;
        $now     = $this->clock->now()->getTimestamp();

        return is_array($mercure)
            && ($mercure['subscribe'] ?? null) === [$topic]
            && (!array_key_exists('publish', $mercure) || $mercure['publish'] === [])
            && is_int($exp) && $exp > $now && $exp <= $now + self::MAX_TOKEN_LIFETIME + self::SKEW;
    }

    /**
     * @return array<mixed>|null
     */
    private static function segment(string $part): ?array
    {
        if ($part === '' || strlen($part) > 8192 || preg_match('/^[A-Za-z0-9_-]+$/D', $part) !== 1) {
            return null;
        }
        $json = base64_decode(strtr($part, '-_', '+/') . str_repeat('=', (4 - strlen($part) % 4) % 4), true);
        $data = is_string($json) ? json_decode($json, true, 16) : null;

        return is_array($data) ? $data : null;
    }

    private function hostError(string $message): TaskClientApiException
    {
        $this->logger->error('TaskBoard client API: ' . $message, ['bundle' => 'nowo_task_board']);

        return new TaskClientApiException('server_error', Response::HTTP_INTERNAL_SERVER_ERROR);
    }
}
