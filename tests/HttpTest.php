<?php

declare(strict_types=1);

namespace Whatsapp\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Whatsapp\Client;
use Whatsapp\Config;
use Whatsapp\Exception\ApiException;
use Whatsapp\Exception\ProtocolException;
use Whatsapp\Exception\TransportException;
use Whatsapp\Http\GraphClient;

/** Transport security, protocol failures and pagination regression tests. */
final class HttpTest extends TestCase
{
    public function testEveryPagePreservesFiltersAndUsesCursorWithoutFollowingNextUrl(): void
    {
        $http = new FakeHttpClient([
            FakeHttpClient::json(['data' => [['id' => '1', 'name' => 'invoice', 'language' => 'es_MX']],
                'paging' => ['next' => 'https://attacker.invalid/?access_token=secret', 'cursors' => ['after'
                    => 'cursor+/=']]]),
            FakeHttpClient::json(['data' => [['id' => '2', 'name' => 'invoice', 'language' => 'en_US']]]),
        ]);
        $client = new Client(new Config('test-token', '111', '222', 'v27.0'), $http);
        self::assertCount(0, $http->requests);
        $iterator = $client->templates()->all(['name' => 'invoice']);
        self::assertCount(0, $http->requests);
        $templates = iterator_to_array($iterator);
        self::assertSame(['1', '2'], array_map(static fn ($t) => $t->id(), $templates));
        self::assertCount(2, $http->requests);
        parse_str($http->requests[1]->getUri()->getQuery(), $query);
        self::assertSame('cursor+/=', $query['after']);
        self::assertSame('invoice', $query['name']);
        self::assertSame('graph.facebook.com', $http->requests[1]->getUri()->getHost());
        self::assertStringNotContainsString('access_token', (string) $http->requests[1]->getUri());
        self::assertSame('Bearer test-token', $http->requests[1]->getHeaderLine('Authorization'));
    }

    public function testFindUsesBothNameAndLanguage(): void
    {
        $http = new FakeHttpClient([FakeHttpClient::json(['data' => [
            ['id' => '1', 'name' => 'invoice', 'language' => 'en_US'],
            ['id' => '2', 'name' => 'invoice', 'language' => 'es_MX'],
        ]])]);
        self::assertSame('2', (new Client(new Config('token', '1', '2'), $http))->templates()->find(
            'invoice',
            'es_MX'
        )?->id());
    }

    public function testMissingTemplateReturnsNull(): void
    {
        self::assertNull((new Client(new Config('token', '1', '2'), new FakeHttpClient([
            FakeHttpClient::json(['data' => []]),
        ])))->templates()->find('missing', 'es_MX'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidPages(): iterable
    {
        yield 'missing data' => [[]];
        yield 'data object' => [['data' => ['id' => '1']]];
        yield 'non-object item' => [['data' => ['bad']]];
        yield 'list item' => [['data' => [['bad']]]];
        yield 'missing cursor' => [['data' => [], 'paging' => ['next' => 'https://example.invalid']]];
        yield 'bad paging' => [['data' => [], 'paging' => 'bad']];
    }

    /** @param array<string, mixed> $page */
    #[DataProvider('invalidPages')]
    public function testInvalidPaginationFailsExplicitly(array $page): void
    {
        $client = new Client(new Config('token', '1', '2'), new FakeHttpClient([FakeHttpClient::json($page)]));
        $this->expectException(ProtocolException::class);
        iterator_to_array($client->templates()->all());
    }

    public function testRepeatedCursorThrowsInsteadOfLooping(): void
    {
        $page = FakeHttpClient::json(['data' => [], 'paging' => ['next' => 'ignored', 'cursors' => ['after'
            => 'same']]]);
        $http = new FakeHttpClient([$page, FakeHttpClient::json(['data' => [], 'paging' => ['next' => 'ignored',
            'cursors' => ['after' => 'same']]])]);
        $client = new Client(new Config('token', '1', '2'), $http);
        try {
            iterator_to_array($client->templates()->all());
            self::fail('Expected cursor loop to throw.');
        } catch (ProtocolException) {
            self::assertCount(2, $http->requests);
        }
    }

    public function testMaxPagesThrowsRatherThanReturningIncompleteResults(): void
    {
        $client = new Client(new Config('token', '1', '2', maxPages: 1), new FakeHttpClient([
            FakeHttpClient::json(['data' => [], 'paging' => ['next' => 'ignored', 'cursors' => ['after' => 'a']]]),
        ]));
        $this->expectException(ProtocolException::class);
        iterator_to_array($client->templates()->all());
    }

    public function testSeparateClientsCannotShareCredentials(): void
    {
        $http = new FakeHttpClient();
        (new Client(new Config('first', '1', '2'), $http))->messages()->text('525512345678', 'one');
        (new Client(new Config('second', '3', '4'), $http))->messages()->text('525512345678', 'two');
        self::assertSame('Bearer first', $http->requests[0]->getHeaderLine('Authorization'));
        self::assertSame('Bearer second', $http->requests[1]->getHeaderLine('Authorization'));
        self::assertSame('/v27.0/4/messages', $http->requests[1]->getUri()->getPath());
    }

    public function testGraphErrorMetadataAndNoUnsafeRetryOrRawSecret(): void
    {
        $http = new FakeHttpClient([FakeHttpClient::json(['error' => ['message' => 'secret-token', 'code' => 131000,
            'error_subcode' => 7, 'is_transient' => true, 'fbtrace_id' => 'trace-123']], 429, ['Retry-After'
                => '30'])]);
        try {
            (new Client(new Config('secret-token', '1', '2'), $http))->messages()->text('525512345678', 'hello');
            self::fail('Expected API failure.');
        } catch (ApiException $error) {
            self::assertSame(429, $error->httpStatus);
            self::assertSame(131000, $error->graphCode);
            self::assertSame(7, $error->errorSubcode);
            self::assertSame('trace-123', $error->traceId);
            self::assertSame('30', $error->retryAfter);
            self::assertTrue($error->isRetryable());
            self::assertStringNotContainsString('secret-token', $error->getMessage());
            self::assertCount(1, $http->requests);
        }
    }

    /** @return iterable<string, array{Response, class-string<\Throwable>}> */
    public static function badResponses(): iterable
    {
        yield 'html success' => [new Response(200, [], '<html>bad</html>'), ProtocolException::class];
        yield 'json array' => [new Response(200, [], '[]'), ProtocolException::class];
        yield 'json scalar' => [new Response(200, [], 'true'), ProtocolException::class];
        yield 'redirect' => [new Response(302, ['Location' => 'https://evil.invalid'], ''), ApiException::class];
        yield 'server html' => [new Response(503, [], 'maintenance'), ApiException::class];
        yield 'error on 200' => [FakeHttpClient::json(['error' => ['code' => 190]]), ApiException::class];
    }

    /** @param class-string<\Throwable> $exception */
    #[DataProvider('badResponses')]
    public function testProtocolAndHttpFailures(Response $response, string $exception): void
    {
        $this->expectException($exception);
        (new Client(new Config('token', '1', '2'), new FakeHttpClient([$response])))->account()->get();
    }

    public function testResponseBoundIsEnforcedWithoutContentLength(): void
    {
        $this->expectException(ProtocolException::class);
        (new Client(new Config('token', '1', '2', maxResponseBytes: 5), new FakeHttpClient([
            new Response(200, [], '{"long":"body"}'),
        ])))->account()->get();
    }

    public function testTransportFailureDropsRequestAndExceptionChain(): void
    {
        $http = new FakeHttpClient([new ConnectException('secret-token', new Request(
            'GET',
            'https://example.invalid'
        ))]);
        try {
            (new Client(new Config('secret-token', '1', '2'), $http))->account()->get();
            self::fail('Expected transport failure.');
        } catch (TransportException $error) {
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString('secret-token', $error->getMessage());
        }
    }

    public function testAppSecretProofAndNestedQuerySerialization(): void
    {
        $http = new FakeHttpClient();
        (new Client(new Config('token', '1', '2', appSecret: 'app-secret'), $http))->request('GET', '1', ['filter'
            => ['x' => 1]]);
        parse_str($http->requests[0]->getUri()->getQuery(), $query);
        self::assertSame(hash_hmac('sha256', 'token', 'app-secret'), $query['appsecret_proof']);
        self::assertSame('{"x":1}', $query['filter']);
        self::assertStringNotContainsString('app-secret', (string) $http->requests[0]->getUri());
    }

    /** @return iterable<string, array{string}> */
    public static function unsafePaths(): iterable
    {
        foreach (
            ['https://evil.invalid/1', '../1', '/1', '1?access_token=evil', '1%2f2', '1#fragment',
            '1//edge'] as $path
        ) {
            yield $path => [$path];
        }
    }

    #[DataProvider('unsafePaths')]
    public function testPathCannotEscapeGraphOrigin(string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Client(new Config('token', '1', '2'), new FakeHttpClient()))->request('GET', $path);
    }

    public function testCannotOverrideAuthentication(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Client(new Config('token', '1', '2'), new FakeHttpClient()))->request('GET', '1', ['access_token'
            => 'evil']);
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeMediaUrls(): iterable
    {
        foreach (
            ['http://lookaside.fbsbx.com/file', 'https://127.0.0.1/file',
                'https://lookaside.fbsbx.com.evil.invalid/file',
            'https://user:pass@lookaside.fbsbx.com/file', 'https://lookaside.fbsbx.com:444/file',
            'https://lookaside.fbsbx.com/file#x', 'file:///etc/passwd'] as $url
        ) {
            yield $url => [$url];
        }
    }

    #[DataProvider('unsafeMediaUrls')]
    public function testMediaOriginRestrictions(string $url): void
    {
        $factory = new HttpFactory();
        $graph = new GraphClient(new Config('token', '1', '2'), new FakeHttpClient(), $factory, $factory);
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        try {
            $this->expectException(\InvalidArgumentException::class);
            $graph->download($url, $stream, 100);
        } finally {
            fclose($stream);
        }
    }
}
