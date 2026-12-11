<?php

declare(strict_types=1);

namespace Whatsapp\Webhook;

use Whatsapp\Value\JsonObject;

/** One message, status or account change with its parent account, field and metadata context. */
final class Event extends JsonObject
{
    /**
     * @param string $kind message, status or change.
     * @param string $accountId Parent entry ID (WABA).
     * @param string $field Webhook subscription field.
     * @param array<string, mixed> $data Full event fields, including unknown message types.
     * @param array<string, mixed> $context Full parent value, including contacts and phone metadata.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $accountId,
        public readonly string $field,
        array $data,
        public readonly array $context,
    ) {
        parent::__construct($data);
    }

    /** Return the message ID, usable for application-level deduplication. */
    public function id(): ?string
    {
        return $this->string('id');
    }
    /** Return the incoming type or delivery status, preserving new Meta values. */
    public function type(): ?string
    {
        return $this->string($this->kind === 'status' ? 'status' : 'type');
    }

    /** @return array<string, mixed> JSON envelope preserves both event and parent context. */
    public function jsonSerialize(): array
    {
        return ['kind' => $this->kind, 'account_id' => $this->accountId, 'field' => $this->field,
            'data' => parent::jsonSerialize(), 'context' => $this->context];
    }
}
