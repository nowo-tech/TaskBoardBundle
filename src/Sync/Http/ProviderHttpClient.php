<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Http;

use InvalidArgumentException;
use Nowo\TaskBoardBundle\Exception\ImportLimitExceededException;
use Nowo\TaskBoardBundle\Import\Support\JsonImportGuard;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderAnswerException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderBadRequestException;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderErrorCode;
use Nowo\TaskBoardBundle\Sync\Exception\ProviderException;
use Nowo\TaskBoardBundle\Sync\Exception\RateLimitedException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

use function ctype_digit;
use function is_array;
use function is_string;
use function max;
use function min;
use function preg_match;
use function random_int;
use function strlen;
use function substr;
use function trim;

/**
 * Since 1.23: the GET-JSON client of provider adapters. Every call: fixed base URI (the adapter's constant), no
 * redirects, idle timeout and total duration, a response size cap (Content-Length and while streaming), JSON depth
 * 64, and:
 *
 * - 429: waits `Retry-After` (else `X-RateLimit-Reset` − now, else 60 s) when that is at most `maxInlineWait`, at most
 *   5 times per call; otherwise {@see RateLimitedException}. `X-RateLimit-Remaining: 0` waits for the reset first;
 * - 5xx and transport errors: 3 retries after 1, 2 and 4 s (plus jitter);
 * - 401 / 403 / 404 / 3xx / other: {@see ProviderException} with a fixed message, never retried (since 3.31.0 a 400 is a
 *   {@see ProviderBadRequestException}, still `invalid_response`, carrying the body's bounded `ECODE` only).
 *
 * Since 3.2.0 a call that names a budget key (the adapter's connection reference) first takes a request of the token's
 * shared {@see ProviderRateBudget}: an empty budget waits for the next window when that is at most `maxInlineWait`,
 * else {@see RateLimitedException}; the `X-RateLimit-Limit` of each answer sizes the budget.
 *
 * Exceptions never carry the request (headers, credential) nor the body.
 */
final readonly class ProviderHttpClient
{
    private const MAX_RATE_RETRIES = 5;

    private const MAX_SERVER_RETRIES = 3;

    /** Since 3.31.0 (audit ZQU-M1): the most bytes of a 400 body read for its error code. */
    private const ERROR_BODY_BYTES = 4096;

    public function __construct(
        private HttpClientInterface $client,
        private SleeperInterface $sleeper = new SystemSleeper(),
        private ClockInterface $clock = new NativeClock(),
        private float $timeout = 10.0,
        private float $maxDuration = 30.0,
        private int $maxResponseBytes = 8_388_608,
        private int $maxInlineWait = 30,
        // Audit EG-I8: a response is weighed (the import budget) before json_decode().
        private JsonImportGuard $guard = new JsonImportGuard(),
        // Since 3.2.0 (CU-2): the per-token request budget shared by every process (`sync.rate_limit`).
        private ?ProviderRateBudget $budget = null,
    ) {
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, string> $headers
     * @param string|null $budgetKey since 3.2.0: the token's budget key (never the token); null = no shared budget
     *
     * @throws ProviderException
     *
     * @return array<mixed>
     */
    public function getJson(string $url, array $query, array $headers, ?string $budgetKey = null): array
    {
        [$response, $responseHeaders, $status] = $this->send($url, $query, $headers, $budgetKey, false);

        $limit = $responseHeaders['x-ratelimit-limit'][0] ?? '';
        if ($budgetKey !== null && ctype_digit($limit)) {
            $this->budget?->observeLimit($budgetKey, (int) $limit);
        }
        $data = $this->decode($this->body($response, $responseHeaders), $status);
        $this->waitWhenExhausted($responseHeaders);

        return $data;
    }

    /**
     * Since 3.12.0 (Jira attachments): the `Location` of a redirect answer to a GET, never followed — the short-lived
     * download address a provider hands out once the caller is authenticated. A 2xx answer (the content itself) or a
     * redirect without a `Location` is null; the body is never read. Budget, 429, 5xx and error codes as {@see self::getJson()}.
     *
     * @param array<string, scalar> $query
     * @param array<string, string> $headers
     *
     * @throws ProviderException
     */
    public function redirectLocation(string $url, array $query, array $headers, ?string $budgetKey = null): ?string
    {
        [$response, $responseHeaders, $status] = $this->send($url, $query, $headers, $budgetKey, true);
        $response->cancel();
        $this->waitWhenExhausted($responseHeaders);
        $location = $responseHeaders['location'][0] ?? null;

        return $status >= 300 && is_string($location) && trim($location) !== '' ? trim($location) : null;
    }

    /**
     * One GET with the retries: the answer once it is a success (or, with `$redirects`, a redirect).
     *
     * @param array<string, scalar> $query
     * @param array<string, string> $headers
     *
     * @throws ProviderException
     *
     * @return array{0: ResponseInterface, 1: array<string, list<string>>, 2: int}
     */
    private function send(string $url, array $query, array $headers, ?string $budgetKey, bool $redirects): array
    {
        $rateRetries   = 0;
        $serverRetries = 0;
        while (true) {
            $this->takeBudget($budgetKey);
            try {
                $response = $this->client->request('GET', $url, [
                    'query'         => $query,
                    'headers'       => $headers + ['Accept' => 'application/json'],
                    'max_redirects' => 0,
                    'timeout'       => $this->timeout,
                    'max_duration'  => $this->maxDuration,
                ]);
                $status          = $response->getStatusCode();
                $responseHeaders = $response->getHeaders(false);
            } catch (Throwable $exception) {
                $code = $exception instanceof TimeoutExceptionInterface ? ProviderErrorCode::Timeout : ProviderErrorCode::Transport;
                if ($serverRetries++ < self::MAX_SERVER_RETRIES) {
                    $this->backOff($serverRetries);
                    continue;
                }

                throw new ProviderException($code);
            }

            if ($status === 429) {
                $response->cancel();
                $wait = $this->retryAfter($responseHeaders);
                if ($wait > $this->maxInlineWait || $rateRetries++ >= self::MAX_RATE_RETRIES) {
                    throw new RateLimitedException($wait);
                }
                $this->sleeper->sleep($wait);
                continue;
            }
            if ($status >= 500) {
                $response->cancel();
                if ($serverRetries++ < self::MAX_SERVER_RETRIES) {
                    $this->backOff($serverRetries);
                    continue;
                }

                throw new ProviderException(ProviderErrorCode::ServerError);
            }
            if (($status < 200 || $status >= 300) && !($redirects && $status >= 300 && $status < 400)) {
                // Since 3.31.0: a 400 is its own class (still `invalid_response`), so a v3 "feature off" can be told apart.
                if ($status === 400) {
                    throw new ProviderBadRequestException($this->errorCodeOf($response));
                }
                $response->cancel();

                throw match ($status) {
                    401      => new ProviderException(ProviderErrorCode::AuthFailed),
                    403      => new ProviderException(ProviderErrorCode::Forbidden),
                    404, 410 => new ProviderException(ProviderErrorCode::NotFound),
                    // Since 3.35.1: with the status, so a caller can say what the provider answered.
                    default => new ProviderAnswerException(ProviderAnswerException::UNEXPECTED_STATUS, $status),
                };
            }

            return [$response, $responseHeaders, $status];
        }
    }

    /**
     * Since 3.31.0 (audit ZQU-M1): the provider's error code of a 400 (`"ECODE": "…"`), read from the first
     * {@see self::ERROR_BODY_BYTES} bytes only; null when there is none. The body is dropped.
     */
    private function errorCodeOf(ResponseInterface $response): ?string
    {
        $head = '';
        try {
            foreach ($this->client->stream($response) as $chunk) {
                $head .= $chunk->getContent();
                if (strlen($head) >= self::ERROR_BODY_BYTES) {
                    break;
                }
            }
        } catch (Throwable) {
            // No code: the caller decides without it.
        }
        $response->cancel();

        return preg_match('/"ECODE"\s*:\s*"([A-Za-z0-9_]{1,64})"/', substr($head, 0, self::ERROR_BODY_BYTES), $match) === 1 ? $match[1] : null;
    }

    /**
     * `X-RateLimit-Remaining: 0` waits for the reset (at most `maxInlineWait`).
     *
     * @param array<string, list<string>> $headers
     */
    private function waitWhenExhausted(array $headers): void
    {
        if (($headers['x-ratelimit-remaining'][0] ?? null) === '0') {
            $wait = $this->secondsUntilReset($headers);
            if ($wait !== null && $wait > 0) {
                $this->sleeper->sleep(min($wait, $this->maxInlineWait));
            }
        }
    }

    /**
     * Since 3.2.0: one request of the shared budget, waiting inline for the next window when that is short enough.
     *
     * @throws RateLimitedException
     */
    private function takeBudget(?string $budgetKey): void
    {
        if ($budgetKey === null || !$this->budget instanceof ProviderRateBudget) {
            return;
        }
        for ($tries = 0; ($wait = $this->budget->reserve($budgetKey)) > 0; ++$tries) {
            if ($wait > $this->maxInlineWait || $tries >= self::MAX_RATE_RETRIES) {
                throw new RateLimitedException($wait);
            }
            $this->sleeper->sleep($wait);
        }
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private function body(ResponseInterface $response, array $headers): string
    {
        $length = $headers['content-length'][0] ?? null;
        if (is_string($length) && ctype_digit($length) && (int) $length > $this->maxResponseBytes) {
            $response->cancel();

            throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
        }
        $body = '';
        try {
            foreach ($this->client->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > $this->maxResponseBytes) {
                    $response->cancel();

                    throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
                }
            }
        } catch (ProviderException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ProviderException($exception instanceof TimeoutExceptionInterface ? ProviderErrorCode::Timeout : ProviderErrorCode::Transport);
        }

        return $body;
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $body, int $status): array
    {
        try {
            $data = $this->guard->decode($body, '');
        } catch (ImportLimitExceededException) {
            throw new ProviderException(ProviderErrorCode::ResponseTooLarge);
        } catch (InvalidArgumentException) {
            throw new ProviderAnswerException(ProviderAnswerException::UNREADABLE, $status, ['type' => 'not_json', 'bytes' => strlen($body)]);
        }
        if (!is_array($data)) {
            throw new ProviderAnswerException(ProviderAnswerException::UNREADABLE, $status, ['type' => 'scalar', 'bytes' => strlen($body)]);
        }

        return $data;
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private function retryAfter(array $headers): int
    {
        $retryAfter = trim((string) ($headers['retry-after'][0] ?? ''));
        if ($retryAfter !== '' && ctype_digit($retryAfter)) {
            return max(1, (int) $retryAfter);
        }

        return $this->secondsUntilReset($headers) ?? 60;
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private function secondsUntilReset(array $headers): ?int
    {
        $reset = trim((string) ($headers['x-ratelimit-reset'][0] ?? ''));
        if ($reset === '' || !ctype_digit($reset)) {
            return null;
        }

        return max(1, (int) $reset - $this->clock->now()->getTimestamp());
    }

    private function backOff(int $attempt): void
    {
        $this->sleeper->sleep((1 << ($attempt - 1)) + random_int(0, 1));
    }
}
