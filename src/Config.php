<?php

declare(strict_types=1);

namespace Whatsapp;

use LogicException;
use SensitiveParameter;
use Whatsapp\Support\Validate;

/** Immutable account configuration. Constructing configuration performs no network I/O. */
final readonly class Config
{
    /**
     * @param string $accessToken System-user or user access token with the required Meta permissions.
     * @param string $businessAccountId WhatsApp Business Account ID (WABA), not a business portfolio ID.
     * @param string $phoneNumberId Graph phone-number ID, not the display phone number.
     * @param string $graphVersion Explicit Graph API version; update after checking Meta's changelog.
     * @param string|null $appSecret Optional Meta app secret used to compute appsecret_proof.
     * @param float $timeout Total request timeout in seconds for the default HTTP transport.
     * @param float $connectTimeout Connection timeout in seconds for the default HTTP transport.
     * @param int $maxPages Safety limit for automatic pagination; exceeding it throws, never truncates.
     * @param int $maxResponseBytes Maximum JSON response size processed by the SDK.
     */
    public function __construct(
        #[SensitiveParameter] private string $accessToken,
        public string $businessAccountId,
        public string $phoneNumberId,
        public string $graphVersion = 'v27.0',
        #[SensitiveParameter] private ?string $appSecret = null,
        public float $timeout = 30.0,
        public float $connectTimeout = 10.0,
        public int $maxPages = 10000,
        public int $maxResponseBytes = 10485760,
    ) {
        Validate::id($businessAccountId);
        Validate::id($phoneNumberId);
        if (
            $accessToken === '' || preg_match('/[\x00-\x20\x7f]/', $accessToken)
            || ($appSecret !== null && $appSecret === '')
            || preg_match('/^v[1-9][0-9]*\.0$/D', $graphVersion) !== 1
            || !is_finite($timeout) || !is_finite($connectTimeout)
            || $timeout <= 0 || $connectTimeout <= 0 || $connectTimeout > $timeout
            || $maxPages < 1 || $maxResponseBytes < 1
        ) {
            throw new \InvalidArgumentException('Invalid credentials, Graph version or transport limits.');
        }
    }

    /** @internal Build an Authorization header. Never log this return value. */
    public function authorization(): string
    {
        return 'Bearer ' . $this->accessToken;
    }

    /** @internal Compute proof without exposing the app secret. */
    public function appSecretProof(): ?string
    {
        return $this->appSecret === null ? null : hash_hmac('sha256', $this->accessToken, $this->appSecret);
    }

    /** @return array<string, mixed> Safe diagnostic fields; credentials are deliberately omitted. */
    public function __debugInfo(): array
    {
        return ['businessAccountId' => $this->businessAccountId, 'phoneNumberId' => $this->phoneNumberId,
            'graphVersion' => $this->graphVersion, 'credentials' => '[REDACTED]'];
    }

    /** @return never Prevent accidental persistence of credentials through PHP serialization. */
    public function __serialize(): array
    {
        throw new LogicException('Configuration containing credentials cannot be serialized.');
    }
}
