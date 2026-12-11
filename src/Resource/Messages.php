<?php

declare(strict_types=1);

namespace Whatsapp\Resource;

use Whatsapp\Http\GraphClient;
use Whatsapp\Message\Message;
use Whatsapp\Support\Validate;
use Whatsapp\Value\JsonObject;
use Whatsapp\Value\MessageResponse;

/** Send messages and acknowledge incoming messages without unsafe automatic retries. */
final readonly class Messages
{
    /** Bind this service to a configured phone-number ID. */
    public function __construct(private GraphClient $graph, private string $phoneId)
    {
    }

    /** Send a message value object; delivery is reported asynchronously through webhooks. */
    public function send(Message $message): MessageResponse
    {
        return new MessageResponse($this->graph->request(
            'POST',
            $this->phoneId . '/messages',
            body: $message->jsonSerialize()
        ));
    }

    /** Convenience method for text. */
    public function text(string $to, string $body, bool $previewUrl = false): MessageResponse
    {
        return $this->send(Message::text($to, $body, $previewUrl));
    }

    /** @param list<array<string, mixed>> $components Template runtime parameters. */
    public function template(string $to, string $name, string $language, array $components = []): MessageResponse
    {
        return $this->send(Message::template($to, $name, $language, $components));
    }

    /** Mark an incoming message as read, optionally enabling Meta's text typing indicator. */
    public function markRead(string $messageId, bool $typingIndicator = false): JsonObject
    {
        $body = ['messaging_product' => 'whatsapp', 'status' => 'read',
            'message_id' => Validate::text($messageId, 'message_id')];
        if ($typingIndicator) {
            $body['typing_indicator'] = ['type' => 'text'];
        }
        return new JsonObject($this->graph->request('POST', $this->phoneId . '/messages', body: $body));
    }
}
