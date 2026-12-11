<?php

declare(strict_types=1);

namespace Whatsapp\Resource;

use Whatsapp\Http\GraphClient;
use Whatsapp\Value\JsonObject;

/** WABA metadata, analytics projections and webhook app subscriptions. */
final readonly class Account
{
    /** Bind to a single WhatsApp Business Account. */
    public function __construct(private GraphClient $graph, private string $accountId)
    {
    }

    /**
     * Read account fields or analytics expansions, using Meta's field-expression syntax.
     * @param list<string> $fields E.g. ['id', 'name'] or ['analytics.start(...).end(...).granularity(DAY)'].
     */
    public function get(array $fields = ['id', 'name']): JsonObject
    {
        return new JsonObject($this->graph->request('GET', $this->accountId, ['fields' => implode(',', $fields)]));
    }

    /** List apps subscribed to this WABA; app field subscriptions are configured separately in Meta. */
    public function subscriptions(): JsonObject
    {
        return new JsonObject($this->graph->request('GET', $this->accountId . '/subscribed_apps'));
    }

    /** @param array<string, mixed> $options Optional callback override fields accepted by Meta. */
    public function subscribe(array $options = []): JsonObject
    {
        return new JsonObject($this->graph->request('POST', $this->accountId . '/subscribed_apps', body: $options));
    }

    /** Remove the current app's subscription from this WABA. */
    public function unsubscribe(): JsonObject
    {
        return new JsonObject($this->graph->request('DELETE', $this->accountId . '/subscribed_apps'));
    }
}
