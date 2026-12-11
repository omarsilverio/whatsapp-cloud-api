<?php

declare(strict_types=1);

namespace Whatsapp\Http;

use GuzzleHttp\Psr7\MultipartStream;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Whatsapp\Config;
use Whatsapp\Exception\ApiException;
use Whatsapp\Exception\ProtocolException;
use Whatsapp\Exception\TransportException;
use Whatsapp\Support\Validate;

/** PSR-18 adapter for Graph requests, bounded responses and cursor-based pagination. */
final class GraphClient
{
    /**
     * @param ClientInterface $http Transport must verify TLS and must not follow redirects.
     * @param RequestFactoryInterface $requests PSR-17 request factory.
     * @param StreamFactoryInterface $streams PSR-17 stream factory.
     */
    public function __construct(
        private readonly Config $config,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    /**
     * Send to a relative Graph path on graph.facebook.com. No retries are performed.
     *
     * @param string $method GET, POST or DELETE.
     * @param string $path Relative object/edge path without version, query, or URL encoding.
     * @param array<string, mixed> $query Graph query parameters; nested values are JSON encoded.
     * @param array<string, mixed>|null $body JSON object for POST requests.
     * @return array<string, mixed> Decoded Graph response, including unknown fields.
     * @throws ApiException On a Graph error or non-success HTTP status.
     * @throws ProtocolException On malformed, oversized or non-object JSON responses.
     * @throws TransportException On network failure, without retaining credential-bearing exceptions.
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $request = $this->createRequest($method, $path, $query);
        if ($body !== null) {
            if (array_key_exists('access_token', $body) || array_key_exists('appsecret_proof', $body)) {
                throw new \InvalidArgumentException('Authentication parameters are managed by the client.');
            }
            if ($method !== 'POST') {
                throw new \InvalidArgumentException('JSON bodies are supported on POST requests only.');
            }
            $request = $request->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream(json_encode((object) $body, JSON_THROW_ON_ERROR)));
        }
        return $this->decode($this->send($request));
    }

    /**
     * Iterate every page lazily. Cursor loops and exhausted safety limits throw instead of truncating.
     *
     * @param array<string, mixed> $query Filters are kept on every page.
     * @return \Generator<int, array<string, mixed>> All objects in the data edge.
     */
    public function paginate(string $path, array $query = []): \Generator
    {
        $seen = [];
        if (isset($query['after']) && is_string($query['after'])) {
            $seen[$query['after']] = true;
        }
        for ($page = 0; $page < $this->config->maxPages; $page++) {
            $response = $this->request('GET', $path, $query);
            $data = $response['data'] ?? null;
            if (!is_array($data) || !array_is_list($data)) {
                throw new ProtocolException('A paginated response must contain a data list.');
            }
            foreach ($data as $item) {
                if (!is_array($item) || ($item !== [] && array_is_list($item))) {
                    throw new ProtocolException('A paginated item must be a JSON object.');
                }
                /** @var array<string, mixed> $item */
                yield $item;
            }
            $paging = $response['paging'] ?? [];
            if (!is_array($paging)) {
                throw new ProtocolException('Invalid paging object.');
            }
            if (empty($paging['next'])) {
                return;
            }
            $cursors = $paging['cursors'] ?? [];
            $after = is_array($cursors) ? ($cursors['after'] ?? null) : null;
            if (!is_string($after) || $after === '' || isset($seen[$after])) {
                throw new ProtocolException('Pagination cursor is missing or repeated.');
            }
            // Never follow paging.next: it may contain credentials or an untrusted origin.
            $seen[$after] = true;
            unset($query['before']);
            $query['after'] = $after;
        }
        throw new ProtocolException('Pagination safety limit reached before the final page.');
    }

    /**
     * Upload a local file as multipart/form-data with deterministic stream cleanup.
     *
     * @param array<string, string> $fields Additional multipart fields.
     * @return array<string, mixed> Graph response.
     */
    public function upload(
        string $path,
        string $file,
        string $mime,
        array $fields = [],
        int $maxBytes = 104857600
    ): array {
        $real = realpath($file);
        if (
            $real === false || !is_file($real) || !is_readable($real) || $maxBytes < 1
            || preg_match('/^[a-z0-9.+-]+\/[a-z0-9.+-]+$/iD', $mime) !== 1
            || preg_match('/[\x00-\x1f\x7f"\\\\]/', basename($real))
        ) {
            throw new \InvalidArgumentException('A readable local file and valid MIME type are required.');
        }
        $stream = $this->streams->createStreamFromFile($real, 'rb');
        try {
            $size = $stream->getSize();
            if ($size === null || $size < 1 || $size > $maxBytes) {
                throw new \InvalidArgumentException('Upload exceeds the configured file size limit or is empty.');
            }
            $parts = [];
            foreach ($fields as $name => $value) {
                if (preg_match('/^[a-z_]+$/D', $name) !== 1) {
                    throw new \InvalidArgumentException('Invalid multipart field name.');
                }
                $parts[] = ['name' => $name, 'contents' => $value];
            }
            $parts[] = ['name' => 'file', 'contents' => $stream, 'filename' => basename($real),
                'headers' => ['Content-Type' => $mime]];
            $multipart = new MultipartStream($parts);
            try {
                $request = $this->createRequest('POST', $path, [])
                    ->withHeader('Content-Type', 'multipart/form-data; boundary=' . $multipart->getBoundary())
                    ->withBody($multipart);
                return $this->decode($this->send($request));
            } finally {
                $multipart->close();
            }
        } finally {
            $stream->close();
        }
    }

    /**
     * Download a Meta-hosted attachment into an already opened writable stream.
     *
     * @param resource $destination Caller-owned writable resource; never closed by this method.
     * @param string|null $expectedSha256 Optional checksum from authenticated Meta metadata, in hex or base64.
     * @return int Number of bytes written. On failure the destination may contain a partial file.
     */
    public function download(string $url, $destination, int $maxBytes, ?string $expectedSha256 = null): int
    {
        Validate::httpsUrl($url);
        $parts = parse_url($url);
        if (
            !is_array($parts) || !in_array(strtolower($parts['host'] ?? ''), ['lookaside.fbsbx.com'], true)
            || (isset($parts['port']) && $parts['port'] !== 443) || isset($parts['fragment'])
        ) {
            throw new \InvalidArgumentException('Downloads require the Meta media origin lookaside.fbsbx.com.');
        }
        if (!is_resource($destination) || get_resource_type($destination) !== 'stream' || $maxBytes < 1) {
            throw new \InvalidArgumentException('A writable destination stream and positive size limit are required.');
        }
        $mode = stream_get_meta_data($destination)['mode'];
        if (strpbrk($mode, 'waxc+') === false) {
            throw new \InvalidArgumentException('Destination stream is not writable.');
        }
        $expectedHash = null;
        if ($expectedSha256 !== null) {
            $expectedHash = preg_match('/^[a-f0-9]{64}$/iD', $expectedSha256) === 1
                ? hex2bin($expectedSha256) : base64_decode($expectedSha256, true);
            if ($expectedHash === false || strlen($expectedHash) !== 32) {
                throw new ProtocolException('Media metadata contains an invalid SHA-256 checksum.');
            }
        }
        $request = $this->requests->createRequest('GET', $url)
            ->withHeader('Authorization', $this->config->authorization());
        $response = $this->send($request);
        try {
            $status = $response->getStatusCode();
            if ($status < 200 || $status >= 300) {
                throw new ApiException($status);
            }
            $length = $response->getHeaderLine('Content-Length');
            if ($length !== '' && (!ctype_digit($length) || (float) $length > $maxBytes)) {
                throw new ProtocolException('Media exceeds the configured size limit.');
            }
            $read = 0;
            $hash = hash_init('sha256');
            while (true) {
                $remaining = $maxBytes - $read;
                $chunk = $this->readChunk($response->getBody(), $remaining >= 8192 ? 8192 : $remaining + 1);
                if ($chunk === '') {
                    if (!$response->getBody()->eof()) {
                        throw new TransportException('Media stream stopped before EOF.');
                    }
                    break;
                }
                $read += strlen($chunk);
                if ($read > $maxBytes) {
                    throw new ProtocolException('Media exceeds the configured size limit.');
                }
                hash_update($hash, $chunk);
                while ($chunk !== '') {
                    $written = fwrite($destination, $chunk);
                    if ($written === false || $written === 0) {
                        throw new TransportException('Cannot write media to the destination stream.');
                    }
                    $chunk = substr($chunk, $written);
                }
            }
            if ($expectedHash !== null && !hash_equals($expectedHash, hash_final($hash, true))) {
                throw new ProtocolException('Downloaded media does not match its SHA-256 checksum.');
            }
            return $read;
        } finally {
            $response->getBody()->close();
        }
    }

    /** @return array<string, string> Safe diagnostic representation without transport internals. */
    public function __debugInfo(): array
    {
        return ['transport' => '[REDACTED]'];
    }

    /** @param array<string, mixed> $query */
    private function createRequest(string $method, string $path, array $query): RequestInterface
    {
        if (
            !in_array($method, ['GET', 'POST', 'DELETE'], true)
            || preg_match('/^[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*$/D', $path) !== 1
        ) {
            throw new \InvalidArgumentException('Unsupported method or invalid relative Graph path.');
        }
        if (array_key_exists('access_token', $query) || array_key_exists('appsecret_proof', $query)) {
            throw new \InvalidArgumentException('Authentication parameters are managed by the client.');
        }
        foreach ($query as &$value) {
            if (is_array($value)) {
                $value = json_encode($value, JSON_THROW_ON_ERROR);
            } elseif ($value !== null && !is_scalar($value)) {
                throw new \InvalidArgumentException('Graph query values must be scalars or arrays.');
            }
        }
        unset($value);
        $proof = $this->config->appSecretProof();
        if ($proof !== null) {
            $query['appsecret_proof'] = $proof;
        }
        $url = 'https://graph.facebook.com/' . $this->config->graphVersion . '/' . $path;
        $encoded = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return $this->requests->createRequest($method, $url . ($encoded === '' ? '' : '?' . $encoded))
            ->withHeader('Authorization', $this->config->authorization())
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', 'omarsilverio-whatsapp-cloud-api/1.0');
    }

    /** Translate transport exceptions without preserving request-bearing exception chains. */
    private function send(#[\SensitiveParameter] RequestInterface $request): ResponseInterface
    {
        try {
            return $this->http->sendRequest($request);
        } catch (ClientExceptionInterface) {
            throw new TransportException('HTTP transport failed; request details have been omitted.');
        }
    }

    /** @return array<string, mixed> */
    private function decode(ResponseInterface $response): array
    {
        try {
            $status = $response->getStatusCode();
            $body = $this->readBounded($response->getBody(), $this->config->maxResponseBytes);
            try {
                $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            } catch (JsonException) {
                if ($status < 200 || $status >= 300) {
                    throw new ApiException($status, retryAfter: $response->getHeaderLine('Retry-After') ?: null);
                }
                throw new ProtocolException('Graph returned invalid JSON.');
            }
            if (!is_array($data) || !str_starts_with(ltrim($body), '{')) {
                throw new ProtocolException('Graph response must be a JSON object.');
            }
            if ($status < 200 || $status >= 300 || array_key_exists('error', $data)) {
                $error = is_array($data['error'] ?? null) ? $data['error'] : [];
                throw new ApiException(
                    $status,
                    is_int($error['code'] ?? null) ? $error['code'] : 0,
                    is_int($error['error_subcode'] ?? null) ? $error['error_subcode'] : null,
                    is_string($error['fbtrace_id'] ?? null) ? $error['fbtrace_id'] : null,
                    ($error['is_transient'] ?? false) === true,
                    $response->getHeaderLine('Retry-After') ?: null,
                );
            }
            /** @var array<string, mixed> $data */
            return $data;
        } finally {
            $response->getBody()->close();
        }
    }

    /** Read incrementally rather than trusting Content-Length or loading an unbounded response. */
    private function readBounded(StreamInterface $stream, int $max): string
    {
        $body = '';
        try {
            while (true) {
                $remaining = $max - strlen($body);
                $chunk = $this->readChunk($stream, $remaining >= 8192 ? 8192 : $remaining + 1);
                if ($chunk === '') {
                    if ($stream->eof()) {
                        break;
                    }
                    throw new TransportException('Response stream stopped before EOF.');
                }
                $body .= $chunk;
                if (strlen($body) > $max) {
                    throw new ProtocolException('Graph response exceeds the configured size limit.');
                }
            }
        } catch (\RuntimeException $exception) {
            if ($exception instanceof ProtocolException || $exception instanceof TransportException) {
                throw $exception;
            }
            throw new TransportException('Cannot read the HTTP response stream.');
        }
        return $body;
    }

    /** Hide implementation-specific stream errors that may contain request or transport details. */
    private function readChunk(StreamInterface $stream, int $length): string
    {
        try {
            return $stream->read($length);
        } catch (\RuntimeException) {
            throw new TransportException('Cannot read the HTTP response stream.');
        }
    }
}
