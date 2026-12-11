<?php

declare(strict_types=1);

namespace Whatsapp\Webhook;

use Whatsapp\Exception\WebhookException;
use Whatsapp\Value\JsonObject;

/** Validated webhook envelope. Iteration never discards batched entries, changes or event types. */
final class Payload extends JsonObject
{
    /**
     * Parse trusted, decoded input. For HTTP webhooks always use Webhook::parse() to verify signatures first.
     * @param array<string, mixed> $data Complete Meta webhook payload.
     */
    public function __construct(array $data)
    {
        if (
            ($data['object'] ?? null) !== 'whatsapp_business_account'
            || !is_array($data['entry'] ?? null) || !array_is_list($data['entry'])
        ) {
            throw new WebhookException('Invalid WhatsApp webhook envelope.');
        }
        foreach ($data['entry'] as $entry) {
            if (
                !is_array($entry) || !is_string($entry['id'] ?? null)
                || !is_array($entry['changes'] ?? null) || !array_is_list($entry['changes'])
            ) {
                throw new WebhookException('Invalid webhook entry.');
            }
            foreach ($entry['changes'] as $change) {
                if (!is_array($change) || !is_string($change['field'] ?? null) || !is_array($change['value'] ?? null)) {
                    throw new WebhookException('Invalid webhook change.');
                }
                foreach (['messages', 'statuses'] as $key) {
                    if (array_key_exists($key, $change['value'])) {
                        $events = $change['value'][$key];
                        if (!is_array($events) || !array_is_list($events)) {
                            throw new WebhookException('Webhook events must be lists.');
                        }
                        foreach ($events as $event) {
                            if (!is_array($event) || ($event !== [] && array_is_list($event))) {
                                throw new WebhookException('Webhook event must be an object.');
                            }
                        }
                    }
                }
            }
        }
        parent::__construct($data);
    }

    /** @return \Generator<int, Event> All messages, statuses and non-message changes, in wire order. */
    public function events(): \Generator
    {
        /** @var list<array{id: string, changes: list<array{field: string, value: array<string, mixed>}>}> $entries */
        $entries = $this->get('entry');
        foreach ($entries as $entry) {
            foreach ($entry['changes'] as $change) {
                $value = $change['value'];
                $found = false;
                foreach (['messages' => 'message', 'statuses' => 'status'] as $key => $kind) {
                    /** @var list<array<string, mixed>> $items */
                    $items = $value[$key] ?? [];
                    foreach ($items as $event) {
                        $found = true;
                        yield new Event($kind, $entry['id'], $change['field'], $event, $value);
                    }
                }
                if (!$found) {
                    yield new Event('change', $entry['id'], $change['field'], $value, $value);
                }
            }
        }
    }

    /** @return \Generator<int, Event> Every incoming message, including unknown types. */
    public function messages(): \Generator
    {
        foreach ($this->events() as $event) {
            if ($event->kind === 'message') {
                yield $event;
            }
        }
    }

    /** @return \Generator<int, Event> Every delivery/read/failure status, including new status values. */
    public function statuses(): \Generator
    {
        foreach ($this->events() as $event) {
            if ($event->kind === 'status') {
                yield $event;
            }
        }
    }
}
