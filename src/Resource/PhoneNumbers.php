<?php

declare(strict_types=1);

namespace Whatsapp\Resource;

use Whatsapp\Http\GraphClient;
use Whatsapp\Support\Validate;
use Whatsapp\Value\JsonObject;

/** Phone number management, registration, verification, business profile and commerce settings. */
final readonly class PhoneNumbers
{
    /** Bind account listing and single-phone operations to the configured account. */
    public function __construct(private GraphClient $graph, private string $accountId, private string $phoneId)
    {
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, JsonObject> Every phone in this WABA.
     */
    public function all(array $query = []): \Generator
    {
        foreach ($this->graph->paginate($this->accountId . '/phone_numbers', $query) as $item) {
            yield new JsonObject($item);
        }
    }

    /** @param list<string> $fields Optional Graph field projection. */
    public function get(array $fields = []): JsonObject
    {
        return new JsonObject($this->graph->request('GET', $this->phoneId, $fields === [] ? [] : ['fields'
            => implode(',', $fields)]));
    }

    /** Register the phone with a six-digit two-step verification PIN. */
    public function register(#[\SensitiveParameter] string $pin): JsonObject
    {
        return $this->post('register', ['messaging_product' => 'whatsapp', 'pin' => $this->pin($pin)]);
    }

    /** Deregister this phone. This explicitly requested call affects the live Meta account. */
    public function deregister(): JsonObject
    {
        return $this->post('deregister', []);
    }

    /** Set or change two-step verification PIN. */
    public function setPin(#[\SensitiveParameter] string $pin): JsonObject
    {
        return new JsonObject($this->graph->request('POST', $this->phoneId, body: ['pin' => $this->pin($pin)]));
    }

    /** Request an SMS or VOICE phone ownership verification code. */
    public function requestCode(string $method = 'SMS', string $language = 'en_US'): JsonObject
    {
        if (!in_array($method, ['SMS', 'VOICE'], true)) {
            throw new \InvalidArgumentException('Verification method must be SMS or VOICE.');
        }
        return $this->post('request_code', ['code_method' => $method, 'language' => Validate::language($language)]);
    }

    /** Verify a phone ownership code obtained through the requested delivery channel. */
    public function verifyCode(#[\SensitiveParameter] string $code): JsonObject
    {
        return $this->post('verify_code', ['code' => $this->pin($code)]);
    }

    /** @param list<string> $fields Business profile fields supported by Meta. */
    public function profile(array $fields = []): JsonObject
    {
        $fields = $fields ?: ['about', 'address', 'description', 'email', 'profile_picture_url', 'websites',
            'vertical'];
        return new JsonObject($this->graph->request(
            'GET',
            $this->phoneId . '/whatsapp_business_profile',
            ['fields' => implode(',', $fields)]
        ));
    }

    /** @param array<string, mixed> $changes Profile fields; messaging_product cannot be overridden. */
    public function updateProfile(array $changes): JsonObject
    {
        return $this->post('whatsapp_business_profile', ['messaging_product' => 'whatsapp'] + $changes);
    }

    /** Retrieve visibility settings for the phone's commerce catalog. */
    public function commerceSettings(): JsonObject
    {
        return new JsonObject($this->graph->request('GET', $this->phoneId . '/whatsapp_commerce_settings'));
    }

    /** Update commerce visibility. Inventory is managed through Meta's separate Catalog API. */
    public function updateCommerceSettings(bool $catalogVisible, bool $cartEnabled): JsonObject
    {
        return $this->post('whatsapp_commerce_settings', ['is_catalog_visible' => $catalogVisible,
            'is_cart_enabled' => $cartEnabled]);
    }

    /** @param array<string, mixed> $body */
    private function post(string $edge, array $body): JsonObject
    {
        return new JsonObject($this->graph->request('POST', $this->phoneId . '/' . $edge, body: $body));
    }

    /** Validate a PIN without including it in errors. */
    private function pin(#[\SensitiveParameter] string $pin): string
    {
        if (preg_match('/^[0-9]{6}$/D', $pin) !== 1) {
            throw new \InvalidArgumentException('A six-digit verification code or PIN is required.');
        }
        return $pin;
    }
}
