<?php

declare(strict_types=1);

namespace Whatsapp\Webhook;

use Whatsapp\Exception\WebhookException;

/** HTTP-independent webhook verifier. Authenticate exact raw bytes before decoding JSON. */
final readonly class Webhook
{
    /**
     * @param string $appSecret Meta app secret, NOT the Graph access token.
     * @param string $verifyToken Application-chosen token configured in Meta's webhook settings.
     * @param int $maxPayloadBytes Maximum accepted raw request body length.
     */
    public function __construct(
        #[\SensitiveParameter] private string $appSecret,
        #[\SensitiveParameter] private string $verifyToken,
        private int $maxPayloadBytes = 1048576,
    ) {
        if ($appSecret === '' || $verifyToken === '' || $maxPayloadBytes < 1) {
            throw new \InvalidArgumentException('Webhook secrets must be nonempty and the body limit positive.');
        }
    }

    /**
     * Validate the GET verification handshake and return the challenge verbatim.
     * @param array<string, mixed> $query Accepts dotted Meta names or PHP-normalized underscore names.
     * @throws WebhookException On invalid mode, challenge or verify token.
     */
    public function challenge(#[\SensitiveParameter] array $query): string
    {
        $mode = $query['hub.mode'] ?? $query['hub_mode'] ?? null;
        $token = $query['hub.verify_token'] ?? $query['hub_verify_token'] ?? null;
        $challenge = $query['hub.challenge'] ?? $query['hub_challenge'] ?? null;
        if (
            $mode !== 'subscribe' || !is_string($token) || !hash_equals($this->verifyToken, $token)
            || !is_string($challenge) || $challenge === '' || strlen($challenge) > 4096
        ) {
            throw new WebhookException('Webhook challenge verification failed.');
        }
        return $challenge;
    }

    /**
     * Verify X-Hub-Signature-256 and parse every event in an authenticated POST body.
     * @param string $rawBody Exact HTTP bytes; do not decode/re-encode before signature verification.
     * @param string $signature X-Hub-Signature-256 header including sha256= prefix.
     * @throws WebhookException On missing/invalid signature, oversized input or malformed payload.
     */
    public function parse(string $rawBody, #[\SensitiveParameter] string $signature): Payload
    {
        if (strlen($rawBody) > $this->maxPayloadBytes) {
            throw new WebhookException('Webhook body exceeds the configured size limit.');
        }
        if (
            preg_match('/^sha256=[a-f0-9]{64}$/D', $signature) !== 1
            || !hash_equals('sha256=' . hash_hmac('sha256', $rawBody, $this->appSecret), $signature)
        ) {
            throw new WebhookException('Webhook signature verification failed.');
        }
        try {
            $data = json_decode($rawBody, true, 128, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new WebhookException('Webhook body is not valid JSON.');
        }
        if (!is_array($data) || !str_starts_with(ltrim($rawBody), '{')) {
            throw new WebhookException('Webhook body must be a JSON object.');
        }
        /** @var array<string, mixed> $data */
        return new Payload($data);
    }

    /** @return array<string, string> Redact secrets in diagnostic dumps. */
    public function __debugInfo(): array
    {
        return ['secrets' => '[REDACTED]'];
    }

    /** @return never Refuse serialization of webhook secrets. */
    public function __serialize(): array
    {
        throw new \LogicException('Webhook secrets cannot be serialized.');
    }
}
