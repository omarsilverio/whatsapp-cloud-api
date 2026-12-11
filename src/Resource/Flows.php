<?php

declare(strict_types=1);

namespace Whatsapp\Resource;

use Whatsapp\Http\GraphClient;
use Whatsapp\Support\Validate;
use Whatsapp\Value\JsonObject;

/** Flow management API. Data-exchange endpoint encryption is a separate application responsibility. */
final readonly class Flows
{
    /** Bind Flow creation and listing to the account. */
    public function __construct(private GraphClient $graph, private string $accountId)
    {
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, JsonObject> All Flow pages.
     */
    public function all(array $query = []): \Generator
    {
        foreach ($this->graph->paginate($this->accountId . '/flows', $query) as $flow) {
            yield new JsonObject($flow);
        }
    }

    /** @param array<string, mixed> $definition Name, categories and optional clone/configuration fields. */
    public function create(array $definition): JsonObject
    {
        Validate::text(is_string($definition['name'] ?? null) ? $definition['name'] : '', 'name');
        if (!is_array($definition['categories'] ?? null) || $definition['categories'] === []) {
            throw new \InvalidArgumentException('A Flow requires categories.');
        }
        return new JsonObject($this->graph->request('POST', $this->accountId . '/flows', body: $definition));
    }

    /** @param list<string> $fields Meta Flow field projection. */
    public function get(string $id, array $fields = []): JsonObject
    {
        return new JsonObject($this->graph->request('GET', Validate::id($id), $fields === [] ? [] : ['fields'
            => implode(',', $fields)]));
    }

    /** @param array<string, mixed> $changes Mutable Flow metadata supported by Meta. */
    public function update(string $id, array $changes): JsonObject
    {
        return new JsonObject($this->graph->request('POST', Validate::id($id), body: $changes));
    }

    /** Upload a local Flow JSON asset; Meta validates its schema and reports validation_errors. */
    public function uploadJson(string $id, string $file): JsonObject
    {
        return new JsonObject($this->graph->upload(
            Validate::id($id) . '/assets',
            $file,
            'application/json',
            ['name' => 'flow.json', 'asset_type' => 'FLOW_JSON'],
            10485760
        ));
    }

    /** @return \Generator<int, JsonObject> All assets of a Flow. */
    public function assets(string $id): \Generator
    {
        foreach ($this->graph->paginate(Validate::id($id) . '/assets') as $asset) {
            yield new JsonObject($asset);
        }
    }

    /** Publish a validated draft. Publishing changes the live Flow lifecycle. */
    public function publish(string $id): JsonObject
    {
        return new JsonObject($this->graph->request('POST', Validate::id($id) . '/publish', body: []));
    }

    /** Deprecate a published Flow. */
    public function deprecate(string $id): JsonObject
    {
        return new JsonObject($this->graph->request('POST', Validate::id($id) . '/deprecate', body: []));
    }

    /** Delete a draft Flow subject to Meta lifecycle restrictions. */
    public function delete(string $id): JsonObject
    {
        return new JsonObject($this->graph->request('DELETE', Validate::id($id)));
    }
}
