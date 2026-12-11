<?php

declare(strict_types=1);

namespace Whatsapp\Resource;

use Whatsapp\Http\GraphClient;
use Whatsapp\Support\Validate;
use Whatsapp\Value\JsonObject;
use Whatsapp\Value\Template;

/** Repository for template lifecycle operations and complete, lazy pagination. */
final readonly class Templates
{
    /** Construct a repository bound to one WABA, with no network calls. */
    public function __construct(private GraphClient $graph, private string $accountId)
    {
    }

    /**
     * Fetch a single page, preserving cursors and Meta's full response.
     * @param array<string, mixed> $filters E.g. name, language, status, category, fields, limit, after.
     */
    public function list(array $filters = []): JsonObject
    {
        return new JsonObject($this->graph->request(
            'GET',
            $this->accountId . '/message_templates',
            $this->filters($filters)
        ));
    }

    /**
     * Fetch ALL templates across every page, preserving language variants and unknown fields.
     * @param array<string, mixed> $filters Meta filters and field projection.
     * @return \Generator<int, Template> Lazy iterator; network calls begin on iteration.
     */
    public function all(array $filters = []): \Generator
    {
        foreach ($this->graph->paginate($this->accountId . '/message_templates', $this->filters($filters)) as $data) {
            yield new Template($data);
        }
    }

    /**
     * Fetch one template by ID, optionally requesting additional Meta fields.
     * @param list<string> $fields Graph field names, including nested projections when needed.
     */
    public function get(string $id, array $fields = []): Template
    {
        $query = $fields === [] ? [] : ['fields' => implode(',', $fields)];
        return new Template($this->graph->request('GET', Validate::id($id), $query));
    }

    /** Resolve a name AND language, avoiding ambiguous results across translated templates. */
    public function find(string $name, string $language): ?Template
    {
        Validate::templateName($name);
        Validate::language($language);
        foreach ($this->all(['name' => $name, 'language' => $language]) as $template) {
            if ($template->name() === $name && $template->language() === $language) {
                return $template;
            }
        }
        return null;
    }

    /**
     * Submit a template; approval, category and account restrictions are enforced by Meta.
     * @param array<string, mixed> $definition name, language, category, components and optional Meta fields.
     */
    public function create(array $definition): JsonObject
    {
        Validate::templateName(is_string($definition['name'] ?? null) ? $definition['name'] : '');
        Validate::language(is_string($definition['language'] ?? null) ? $definition['language'] : '');
        if (
            !in_array($definition['category'] ?? null, ['UTILITY', 'MARKETING', 'AUTHENTICATION'], true)
            || !is_array($definition['components'] ?? null) || $definition['components'] === []
            || !array_is_list($definition['components'])
        ) {
            throw new \InvalidArgumentException('Template creation requires a category and nonempty components list.');
        }
        return new JsonObject($this->graph->request(
            'POST',
            $this->accountId . '/message_templates',
            body: $definition
        ));
    }

    /** @param array<string, mixed> $changes Fields supported by Meta's template edit endpoint. */
    public function update(string $id, array $changes): JsonObject
    {
        if ($changes === []) {
            throw new \InvalidArgumentException('Template changes cannot be empty.');
        }
        return new JsonObject($this->graph->request('POST', Validate::id($id), body: $changes));
    }

    /** Delete a name in all languages, or only the language variant identified by $id. */
    public function delete(string $name, ?string $id = null): JsonObject
    {
        $query = ['name' => Validate::templateName($name)];
        if ($id !== null) {
            $query['hsm_id'] = Validate::id($id);
        }
        return new JsonObject($this->graph->request('DELETE', $this->accountId . '/message_templates', $query));
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function filters(array $filters): array
    {
        return $filters + ['fields' => 'id,name,status,category,language,components', 'limit' => 100];
    }
}
