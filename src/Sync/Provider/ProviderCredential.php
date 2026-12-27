<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider;

use LogicException;
use Nowo\TaskBoardBundle\Port\Internal\ProviderCredentialResolverInterface;
use Nowo\TaskBoardBundle\Sync\Diagnostics\ResponseCaptureInterface;
use SensitiveParameter;

use function array_key_exists;
use function is_string;
use function mb_substr;

/**
 * Since 1.23: a provider token for one run, built by the host ({@see ProviderCredentialResolverInterface}).
 * The bundle never stores, serializes, logs or dispatches it: {@see self::reveal()} is the only way to read the
 * secret, debug output is redacted and serialization throws (so it cannot reach a Messenger message, a cache or a
 * session).
 */
final readonly class ProviderCredential
{
    /**
     * @param string $connectionRef the host's opaque id of the stored connection (at most 191 characters)
     *                              Since 3.12.0 (audit ZGV-I3): `$options` is a public property — any code that holds the credential reads it, and
     *                              only `__debugInfo()` redacts `email`. Put nothing secret there (the secret is the first argument only).
     * @param array<string, scalar> $options non-secret options; since 3.1.0 `scheme` is {@see CredentialScheme}
     *                                       (`personal` when missing, `oauth`; since 3.12.0 `basic` with `site` and
     *                                       `email`; since 3.19.0 `key_token` with `api_key`)
     */
    public function __construct(
        #[SensitiveParameter]
        private string $secret,
        public string $connectionRef,
        public array $options = [],
        /**
         * Since 3.28.0 (ClickUp P0): set only for a diagnostic run ({@see self::withCapture()}); an adapter hands it each
         * decoded answer. Never set by a host.
         */
        public ?ResponseCaptureInterface $capture = null,
    ) {
    }

    /** Since 3.28.0 (ClickUp P0): the same credential, whose answers go to `$capture` too (one diagnostic run). */
    public function withCapture(ResponseCaptureInterface $capture): self
    {
        return new self($this->secret, $this->connectionRef, $this->options, $capture);
    }

    /** The secret, for the provider adapter's Authorization header only. */
    public function reveal(): string
    {
        return $this->secret;
    }

    /**
     * Since 3.1.0: how the adapter sends the secret: {@see CredentialScheme::Personal} when `options['scheme']` is
     * missing, null when it holds a value no adapter knows (the adapter refuses the credential).
     */
    public function scheme(): ?CredentialScheme
    {
        $scheme = $this->options[CredentialScheme::OPTION] ?? CredentialScheme::Personal->value;

        return is_string($scheme) ? CredentialScheme::tryFrom($scheme) : null;
    }

    /** The last four characters, for the UI ("…a1b2"). */
    public function lastFour(): string
    {
        return mb_substr($this->secret, -4);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        // Since 3.12.0: the account e-mail of a Basic credential is personal data: redacted like the secret.
        $options = $this->options;
        // Since 3.19.0: so is the API key of a Key / token (Trello) credential.
        foreach ([CredentialScheme::OPTION_EMAIL, CredentialScheme::OPTION_API_KEY] as $redacted) {
            if (array_key_exists($redacted, $options)) {
                $options[$redacted] = '[redacted]';
            }
        }

        return ['connectionRef' => $this->connectionRef, 'secret' => '[redacted]', 'options' => $options, 'capture' => $this->capture instanceof ResponseCaptureInterface];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('A provider credential cannot be serialized.');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new LogicException('A provider credential cannot be unserialized.');
    }
}
