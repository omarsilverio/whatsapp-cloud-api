<?php

declare(strict_types=1);

namespace Whatsapp\Exception;

/** Structured Graph failure. Remote messages and raw response bodies are not retained. */
final class ApiException extends \RuntimeException
{
    /**
     * @param int $httpStatus HTTP response status.
     * @param int $graphCode Graph error code, or zero when unavailable.
     * @param int|null $errorSubcode Graph-specific detail code.
     * @param string|null $traceId Meta support correlation ID.
     * @param bool $transient Whether Meta explicitly marked this error transient.
     * @param string|null $retryAfter Retry-After header; the application chooses retry policy.
     */
    public function __construct(
        public readonly int $httpStatus,
        public readonly int $graphCode = 0,
        public readonly ?int $errorSubcode = null,
        public readonly ?string $traceId = null,
        public readonly bool $transient = false,
        public readonly ?string $retryAfter = null,
    ) {
        parent::__construct(
            'Meta Graph API request failed (HTTP ' . $httpStatus . ', code ' . $graphCode . ').',
            $graphCode
        );
    }

    /** Report a potential retry signal; never automatically retry message sends or other writes. */
    public function isRetryable(): bool
    {
        return $this->transient || $this->httpStatus === 429 || $this->httpStatus >= 500;
    }
}
