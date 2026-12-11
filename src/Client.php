<?php

declare(strict_types=1);

namespace Whatsapp;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Whatsapp\Http\GraphClient;
use Whatsapp\Resource\Account;
use Whatsapp\Resource\Flows;
use Whatsapp\Resource\Media;
use Whatsapp\Resource\Messages;
use Whatsapp\Resource\PhoneNumbers;
use Whatsapp\Resource\QrCodes;
use Whatsapp\Resource\Templates;
use Whatsapp\Value\JsonObject;

/** SDK facade with account-scoped services, dependency injection and no global singleton. */
final class Client
{
    private readonly GraphClient $graph;
    private readonly Templates $templates;
    private readonly Messages $messages;
    private readonly Media $media;
    private readonly PhoneNumbers $phoneNumbers;
    private readonly Account $account;
    private readonly Flows $flows;
    private readonly QrCodes $qrCodes;

    /**
     * Construct without making network requests.
     * @param ClientInterface|null $http Optional PSR-18 adapter; must enforce TLS and disable redirects.
     * @param RequestFactoryInterface|null $requests Optional PSR-17 request factory.
     * @param StreamFactoryInterface|null $streams Optional PSR-17 stream factory.
     */
    public function __construct(
        Config $config,
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requests = null,
        ?StreamFactoryInterface $streams = null
    ) {
        $factory = new HttpFactory();
        $this->graph = new GraphClient($config, $http ?? new GuzzleClient([
            'timeout' => $config->timeout, 'connect_timeout' => $config->connectTimeout,
            'verify' => true, 'allow_redirects' => false, 'http_errors' => false, 'stream' => true,
        ]), $requests ?? $factory, $streams ?? $factory);
        $this->templates = new Templates($this->graph, $config->businessAccountId);
        $this->messages = new Messages($this->graph, $config->phoneNumberId);
        $this->media = new Media($this->graph, $config->phoneNumberId);
        $this->phoneNumbers = new PhoneNumbers($this->graph, $config->businessAccountId, $config->phoneNumberId);
        $this->account = new Account($this->graph, $config->businessAccountId);
        $this->flows = new Flows($this->graph, $config->businessAccountId);
        $this->qrCodes = new QrCodes($this->graph, $config->phoneNumberId);
    }

    /** Template repository; all() fetches every page. */
    public function templates(): Templates
    {
        return $this->templates;
    }
    /** Message sending and read receipts. */
    public function messages(): Messages
    {
        return $this->messages;
    }
    /** Media upload, metadata, download and deletion. */
    public function media(): Media
    {
        return $this->media;
    }
    /** Phone, registration, verification and business profile management. */
    public function phoneNumbers(): PhoneNumbers
    {
        return $this->phoneNumbers;
    }
    /** Account metadata, analytics and app subscriptions. */
    public function account(): Account
    {
        return $this->account;
    }
    /** Flow lifecycle and JSON assets. */
    public function flows(): Flows
    {
        return $this->flows;
    }
    /** QR message links. */
    public function qrCodes(): QrCodes
    {
        return $this->qrCodes;
    }

    /**
     * Call additional Graph endpoints (e.g. calling, groups, blocklists or newly introduced APIs).
     * The path is relative and constrained to graph.facebook.com. Meta validates feature availability.
     * @param array<string, mixed> $query Graph query parameters.
     * @param array<string, mixed>|null $body POST JSON object.
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): JsonObject
    {
        return new JsonObject($this->graph->request($method, $path, $query, $body));
    }

    /**
     * @param array<string, mixed> $query
     * @return \Generator<int, JsonObject> Every page of a custom Graph edge.
     */
    public function paginate(string $path, array $query = []): \Generator
    {
        foreach ($this->graph->paginate($path, $query) as $item) {
            yield new JsonObject($item);
        }
    }

    /** @return array<string, string> Safe diagnostic information. */
    public function __debugInfo(): array
    {
        return ['sdk' => 'omarsilverio/whatsapp-cloud-api', 'credentials' => '[REDACTED]'];
    }
}
