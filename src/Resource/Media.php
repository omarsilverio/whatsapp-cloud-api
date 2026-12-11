<?php

declare(strict_types=1);

namespace Whatsapp\Resource;

use Whatsapp\Http\GraphClient;
use Whatsapp\Support\Validate;
use Whatsapp\Value\JsonObject;

/** Media lifecycle with local-file validation and restricted, bounded attachment downloads. */
final readonly class Media
{
    /** MIME allowlist and per-format maximum bytes. Meta may apply stricter limits. */
    private const LIMITS = [
        'image/jpeg' => 5242880, 'image/png' => 5242880, 'image/webp' => 512000,
        'audio/aac' => 16777216, 'audio/mp4' => 16777216, 'audio/mpeg' => 16777216,
        'audio/amr' => 16777216, 'audio/ogg' => 16777216,
        'video/mp4' => 16777216, 'video/3gpp' => 16777216,
        'text/plain' => 104857600, 'application/pdf' => 104857600,
        'application/msword' => 104857600, 'application/vnd.ms-excel' => 104857600,
        'application/vnd.ms-powerpoint' => 104857600,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 104857600,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 104857600,
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 104857600,
    ];

    /** Bind media operations to the sending phone ID. */
    public function __construct(private GraphClient $graph, private string $phoneId)
    {
    }

    /** Upload a readable LOCAL file, detecting MIME from its contents rather than its extension. */
    public function upload(string $file): JsonObject
    {
        $real = realpath($file);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new \InvalidArgumentException('A readable local media file is required.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($real);
        if (!is_string($mime) || !isset(self::LIMITS[$mime])) {
            throw new \InvalidArgumentException('Unsupported media type. XML, ZIP and executables are not supported.');
        }
        return new JsonObject($this->graph->upload(
            $this->phoneId . '/media',
            $real,
            $mime,
            ['messaging_product' => 'whatsapp', 'type' => $mime],
            self::LIMITS[$mime]
        ));
    }

    /** Retrieve temporary download metadata; call again when a Meta URL expires. */
    public function get(string $id): JsonObject
    {
        return new JsonObject($this->graph->request('GET', Validate::id($id), ['phone_number_id' => $this->phoneId]));
    }

    /** Delete uploaded media by Graph ID. */
    public function delete(string $id): JsonObject
    {
        return new JsonObject($this->graph->request(
            'DELETE',
            Validate::id($id),
            ['phone_number_id' => $this->phoneId]
        ));
    }

    /**
     * Resolve current media metadata and copy to a caller-owned stream. No implicit filesystem writes.
     * @param resource $destination Writable stream; caller closes it and removes partial files on failure.
     * @return int Bytes copied.
     */
    public function downloadTo(string $id, $destination, int $maxBytes = 104857600): int
    {
        $metadata = $this->get($id);
        $url = $metadata->string('url');
        if ($url === null) {
            throw new \Whatsapp\Exception\ProtocolException('Media metadata does not contain a download URL.');
        }
        return $this->graph->download($url, $destination, $maxBytes, $metadata->string('sha256'));
    }
}
