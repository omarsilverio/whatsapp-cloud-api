<?php

declare(strict_types=1);

namespace Whatsapp\Tests;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Deterministic PSR-18 test double; no tests make live requests or use credentials. */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> Recorded requests for wire-contract assertions. */
    public array $requests = [];

    /** @var list<string> Capture wire bytes before request-owned upload streams are closed. */
    public array $bodies = [];

    /** @param list<ResponseInterface|\Throwable> $queue Responses or transport failures in wire order. */
    public function __construct(private array $queue = [])
    {
    }

    /** Record a request and return the next queued response. */
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $this->bodies[] = (string) $request->getBody();
        $next = array_shift($this->queue);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next ?? self::json(['success' => true]);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public static function json(array $data, int $status = 200, array $headers = []): Response
    {
        return new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode(
            (object) $data,
            JSON_THROW_ON_ERROR
        ));
    }
}
