<?php

declare(strict_types=1);

namespace Whatsapp\Value;

/** A send acknowledgement; acceptance does not imply delivery. Observe status webhooks. */
final class MessageResponse extends JsonObject
{
    /** @return list<string> All message IDs acknowledged in this response. */
    public function messageIds(): array
    {
        $ids = [];
        $messages = $this->get('messages');
        if (is_array($messages)) {
            foreach ($messages as $message) {
                if (is_array($message) && isset($message['id']) && is_string($message['id'])) {
                    $ids[] = $message['id'];
                }
            }
        }
        return $ids;
    }
}
