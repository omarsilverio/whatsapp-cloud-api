<?php

declare(strict_types=1);

namespace Whatsapp\Message;

use Whatsapp\Support\Validate;

/** Immutable, serializable outbound message value object. Factories never perform I/O. */
final readonly class Message implements \JsonSerializable
{
    /** @param array<string, mixed> $payload Complete Meta /messages request object. */
    private function __construct(private array $payload)
    {
    }

    /** Create text, optionally requesting a link preview. */
    public static function text(string $to, string $text, bool $previewUrl = false): self
    {
        return self::make($to, 'text', ['body' => Validate::text($text, 'text', 4096), 'preview_url' => $previewUrl]);
    }

    /**
     * Send an approved template. Components support positional/named parameters and all Meta variants.
     * @param list<array<string, mixed>> $components Runtime HEADER, BODY and BUTTON parameters.
     */
    public static function template(string $to, string $name, string $language, array $components = []): self
    {
        $template = ['name' => Validate::templateName($name), 'language' => ['code' => Validate::language($language)]];
        if ($components !== []) {
            if (!array_is_list($components)) {
                throw new \InvalidArgumentException('Template components must be a list.');
            }
            $template['components'] = $components;
        }
        return self::make($to, 'template', $template);
    }

    /**
     * Create image, audio, video, document or sticker by uploaded ID or HTTPS link.
     * @param array<string, mixed> $options Optional caption, filename or format-specific Meta fields.
     */
    public static function media(
        string $to,
        string $type,
        string $reference,
        bool $isLink = false,
        array $options = []
    ): self {
        if (!in_array($type, ['image', 'audio', 'video', 'document', 'sticker'], true)) {
            throw new \InvalidArgumentException('Unsupported media message type.');
        }
        if (array_key_exists('id', $options) || array_key_exists('link', $options)) {
            throw new \InvalidArgumentException('Media options cannot replace the media reference.');
        }
        if (isset($options['caption'])) {
            if (!in_array($type, ['image', 'video', 'document'], true) || !is_string($options['caption'])) {
                throw new \InvalidArgumentException('Caption is supported only for images, video and documents.');
            }
            Validate::text($options['caption'], 'caption', 1024);
        }
        if (isset($options['filename']) && ($type !== 'document' || !is_string($options['filename']))) {
            throw new \InvalidArgumentException('Filename is supported only for document messages.');
        }
        $content = [$isLink ? 'link' : 'id' => $isLink ? Validate::httpsUrl($reference) : Validate::id($reference)];
        return self::make($to, $type, $content + $options);
    }

    /** Create a location message after validating finite geographic coordinates. */
    public static function location(
        string $to,
        float $latitude,
        float $longitude,
        ?string $name = null,
        ?string $address = null
    ): self {
        if (!is_finite($latitude) || !is_finite($longitude) || abs($latitude) > 90 || abs($longitude) > 180) {
            throw new \InvalidArgumentException('Invalid latitude or longitude.');
        }
        $data = ['latitude' => $latitude, 'longitude' => $longitude];
        if ($name !== null) {
            $data['name'] = Validate::text($name, 'name');
        }
        if ($address !== null) {
            $data['address'] = Validate::text($address, 'address');
        }
        return self::make($to, 'location', $data);
    }

    /** React to a message; an empty emoji removes the reaction. */
    public static function reaction(string $to, string $messageId, string $emoji): self
    {
        Validate::text($messageId, 'message_id');
        if ($emoji !== '' && !mb_check_encoding($emoji, 'UTF-8')) {
            throw new \InvalidArgumentException('Reaction must contain valid UTF-8.');
        }
        return self::make($to, 'reaction', ['message_id' => $messageId, 'emoji' => $emoji]);
    }

    /** @param list<array<string, mixed>> $contacts Meta contact cards with name and optional phones/emails. */
    public static function contacts(string $to, array $contacts): self
    {
        if ($contacts === [] || !array_is_list($contacts)) {
            throw new \InvalidArgumentException('Contacts must be a nonempty list.');
        }
        return self::make($to, 'contacts', $contacts);
    }

    /**
     * Create list, button, cta_url, flow, product, product_list or other Meta interactive variants.
     * @param array<string, mixed> $interactive Full interactive object, including type, action and body if required.
     */
    public static function interactive(string $to, array $interactive): self
    {
        if (
            !is_string($interactive['type'] ?? null) || $interactive['type'] === ''
            || !is_array($interactive['action'] ?? null) || $interactive['action'] === []
        ) {
            throw new \InvalidArgumentException('Interactive messages require type and action.');
        }
        return self::make($to, 'interactive', $interactive);
    }

    /**
     * Extension point for new Meta message fields/types, including gated features.
     * @param array<string, mixed> $payload Valid Meta schema; server-side policy validation still applies.
     */
    public static function fromArray(array $payload): self
    {
        if (
            ($payload['messaging_product'] ?? null) !== 'whatsapp'
            || !is_string($payload['to'] ?? null) || !is_string($payload['type'] ?? null)
            || $payload['type'] === '' || !isset($payload[$payload['type']])
            || !is_array($payload[$payload['type']])
        ) {
            throw new \InvalidArgumentException('Message requires messaging_product, to, type and matching content.');
        }
        $payload['to'] = self::recipient($payload['to']);
        return new self($payload);
    }

    /** Return a NEW message replying to an existing WhatsApp message ID. */
    public function replyTo(string $messageId): self
    {
        $payload = $this->payload;
        $payload['context'] = ['message_id' => Validate::text($messageId, 'message_id')];
        return new self($payload);
    }

    /** @return array<string, mixed> Explicit payload fields; no credentials or implementation internals. */
    public function jsonSerialize(): array
    {
        return $this->payload;
    }

    /** @param array<array-key, mixed> $content */
    private static function make(string $to, string $type, array $content): self
    {
        return new self(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual',
            'to' => self::recipient($to), 'type' => $type, $type => $content]);
    }

    /** Normalize an international number. Use fromArray for future alternate recipient schemas. */
    private static function recipient(string $to): string
    {
        $normalized = str_starts_with($to, '+') ? substr($to, 1) : $to;
        if (preg_match('/^[1-9][0-9]{5,14}$/D', $normalized) !== 1) {
            throw new \InvalidArgumentException('Recipient must be an international phone number with 6 to 15 digits.');
        }
        return $normalized;
    }
}
