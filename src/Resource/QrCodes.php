<?php

declare(strict_types=1);

namespace Whatsapp\Resource;

use Whatsapp\Http\GraphClient;
use Whatsapp\Support\Validate;
use Whatsapp\Value\JsonObject;

/** QR message links bound to a phone number. */
final readonly class QrCodes
{
    /** Create a service without network I/O. */
    public function __construct(private GraphClient $graph, private string $phoneId)
    {
    }

    /** @return \Generator<int, JsonObject> All QR code message links. */
    public function all(): \Generator
    {
        foreach ($this->graph->paginate($this->phoneId . '/message_qrdls') as $item) {
            yield new JsonObject($item);
        }
    }

    /** Create a QR code whose image format is PNG or SVG. */
    public function create(string $message, string $format = 'PNG'): JsonObject
    {
        if (!in_array($format, ['PNG', 'SVG'], true)) {
            throw new \InvalidArgumentException('QR image format must be PNG or SVG.');
        }
        return new JsonObject($this->graph->request('POST', $this->phoneId . '/message_qrdls', body:
            ['prefilled_message' => Validate::text($message, 'prefilled_message'), 'generate_qr_image' => $format]));
    }

    /** Update a message link by its opaque QR code. */
    public function update(string $code, string $message): JsonObject
    {
        return new JsonObject($this->graph->request('POST', $this->path($code), body:
            ['prefilled_message' => Validate::text($message, 'prefilled_message')]));
    }

    /** Delete an existing QR code message link. */
    public function delete(string $code): JsonObject
    {
        return new JsonObject($this->graph->request('DELETE', $this->path($code)));
    }

    /** Validate opaque QR codes without treating them as numeric Graph IDs. */
    private function path(string $code): string
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $code) !== 1) {
            throw new \InvalidArgumentException('Invalid QR code.');
        }
        return $this->phoneId . '/message_qrdls/' . $code;
    }
}
