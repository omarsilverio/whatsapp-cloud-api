<?php

declare(strict_types=1);

namespace Whatsapp\Value;

use JsonSerializable;

/** Immutable Graph JSON object. Unknown fields are preserved for forward compatibility. */
class JsonObject implements JsonSerializable
{
    /** @param array<string, mixed> $data Decoded JSON object, never credentials or HTTP requests. */
    public function __construct(private readonly array $data)
    {
    }

    /** @return array<string, mixed> Original object fields, suitable for JSON serialization. */
    public function jsonSerialize(): array
    {
        return $this->data;
    }

    /** Read a field without manufacturing a default value for fields absent in Meta responses. */
    public function get(string $field): mixed
    {
        return $this->data[$field] ?? null;
    }

    /** Read an optional string field. */
    public function string(string $field): ?string
    {
        $value = $this->get($field);
        return is_string($value) ? $value : null;
    }
}
