<?php

declare(strict_types=1);

namespace Whatsapp\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Whatsapp\Client;
use Whatsapp\Config;
use Whatsapp\Exception\ProtocolException;
use Whatsapp\Exception\ApiException;

/** Wire contracts for resource operations and safe file handling. */
final class ResourcesTest extends TestCase
{
    /** @return iterable<string, array{\Closure(Client): mixed, string, string, array<string, mixed>|null}> */
    public static function operations(): iterable
    {
        yield 'create template' => [static fn (Client $c) => $c->templates()->create(['name' => 'invoice',
            'language' => 'es_MX', 'category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text'
            => 'Hello']]]), 'POST', '1/message_templates', null];
        yield 'update template' => [static fn (Client $c) => $c->templates()->update('3', ['category'
            => 'MARKETING']), 'POST', '3', ['category' => 'MARKETING']];
        yield 'get template' => [static fn (Client $c) => $c->templates()->get('3'), 'GET', '3', null];
        yield 'delete template' => [static fn (Client $c) => $c->templates()->delete('invoice', '3'), 'DELETE',
            '1/message_templates', null];
        yield 'read receipt' => [static fn (Client $c) => $c->messages()->markRead('wamid.1', true), 'POST',
            '2/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => 'wamid.1',
            'typing_indicator' => ['type' => 'text']]];
        yield 'media metadata' => [static fn (Client $c) => $c->media()->get('3'), 'GET', '3', null];
        yield 'delete media' => [static fn (Client $c) => $c->media()->delete('3'), 'DELETE', '3', null];
        yield 'phone' => [static fn (Client $c) => $c->phoneNumbers()->get(), 'GET', '2', null];
        yield 'register' => [static fn (Client $c) => $c->phoneNumbers()->register('123456'), 'POST', '2/register',
            ['messaging_product' => 'whatsapp', 'pin' => '123456']];
        yield 'deregister' => [static fn (Client $c) => $c->phoneNumbers()->deregister(), 'POST', '2/deregister', []];
        yield 'set pin' => [static fn (Client $c) => $c->phoneNumbers()->setPin('123456'), 'POST', '2', ['pin'
            => '123456']];
        yield 'request code' => [static fn (Client $c) => $c->phoneNumbers()->requestCode(), 'POST',
            '2/request_code', ['code_method' => 'SMS', 'language' => 'en_US']];
        yield 'verify code' => [static fn (Client $c) => $c->phoneNumbers()->verifyCode('123456'), 'POST',
            '2/verify_code', ['code' => '123456']];
        yield 'profile' => [static fn (Client $c) => $c->phoneNumbers()->profile(), 'GET',
            '2/whatsapp_business_profile', null];
        yield 'update profile' => [static fn (Client $c) => $c->phoneNumbers()->updateProfile(['about'
            => 'Support']), 'POST', '2/whatsapp_business_profile', ['messaging_product' => 'whatsapp', 'about'
            => 'Support']];
        yield 'commerce' => [static fn (Client $c) => $c->phoneNumbers()->commerceSettings(), 'GET',
            '2/whatsapp_commerce_settings', null];
        yield 'update commerce' => [static fn (Client $c) => $c->phoneNumbers()->updateCommerceSettings(
            true,
            false
        ), 'POST', '2/whatsapp_commerce_settings', ['is_catalog_visible' => true, 'is_cart_enabled' => false]];
        yield 'account' => [static fn (Client $c) => $c->account()->get(), 'GET', '1', null];
        yield 'subscriptions' => [static fn (Client $c) => $c->account()->subscriptions(), 'GET',
            '1/subscribed_apps', null];
        yield 'subscribe' => [static fn (Client $c) => $c->account()->subscribe(), 'POST', '1/subscribed_apps', []];
        yield 'unsubscribe' => [static fn (Client $c) => $c->account()->unsubscribe(), 'DELETE',
            '1/subscribed_apps', null];
        yield 'create flow' => [static fn (Client $c) => $c->flows()->create(['name' => 'Support', 'categories'
            => ['OTHER']]), 'POST', '1/flows', ['name' => 'Support', 'categories' => ['OTHER']]];
        yield 'get flow' => [static fn (Client $c) => $c->flows()->get('3'), 'GET', '3', null];
        yield 'update flow' => [static fn (Client $c) => $c->flows()->update('3', ['name' => 'New']), 'POST', '3',
            ['name' => 'New']];
        yield 'publish flow' => [static fn (Client $c) => $c->flows()->publish('3'), 'POST', '3/publish', []];
        yield 'deprecate flow' => [static fn (Client $c) => $c->flows()->deprecate('3'), 'POST', '3/deprecate', []];
        yield 'delete flow' => [static fn (Client $c) => $c->flows()->delete('3'), 'DELETE', '3', null];
        yield 'create qr' => [static fn (Client $c) => $c->qrCodes()->create('Hola'), 'POST', '2/message_qrdls',
            ['prefilled_message' => 'Hola', 'generate_qr_image' => 'PNG']];
        yield 'update qr' => [static fn (Client $c) => $c->qrCodes()->update('ABC123', 'Hola'), 'POST',
            '2/message_qrdls/ABC123', ['prefilled_message' => 'Hola']];
        yield 'delete qr' => [static fn (Client $c) => $c->qrCodes()->delete('ABC123'), 'DELETE',
            '2/message_qrdls/ABC123', null];
    }

    /** @param array<string, mixed>|null $body */
    #[DataProvider('operations')]
    public function testResourceWireContracts(\Closure $operation, string $method, string $path, ?array $body): void
    {
        $http = new FakeHttpClient();
        $operation(new Client(new Config('token', '1', '2'), $http));
        self::assertCount(1, $http->requests);
        self::assertSame($method, $http->requests[0]->getMethod());
        self::assertSame('/v27.0/' . $path, $http->requests[0]->getUri()->getPath());
        if ($body !== null) {
            self::assertSame($body, json_decode(
                (string) $http->requests[0]->getBody(),
                true,
                512,
                JSON_THROW_ON_ERROR
            ));
        }
    }

    public function testTemplateDeleteSelectsOneLanguageAndListRetainsPaging(): void
    {
        $http = new FakeHttpClient([FakeHttpClient::json(['data' => [], 'paging' => ['cursors' => ['after' => 'x']]])]);
        $client = new Client(new Config('token', '1', '2'), $http);
        self::assertSame(['cursors' => ['after' => 'x']], $client->templates()->list()->get('paging'));
        $client->templates()->delete('invoice', '123');
        parse_str($http->requests[1]->getUri()->getQuery(), $query);
        self::assertSame(['name' => 'invoice', 'hsm_id' => '123'], $query);
    }

    /** @return iterable<string, array{\Closure(Client): \Generator}> */
    public static function paginatedResources(): iterable
    {
        yield 'phones' => [static fn (Client $c) => $c->phoneNumbers()->all()];
        yield 'flows' => [static fn (Client $c) => $c->flows()->all()];
        yield 'assets' => [static fn (Client $c) => $c->flows()->assets('3')];
        yield 'qr' => [static fn (Client $c) => $c->qrCodes()->all()];
        yield 'custom edge' => [static fn (Client $c) => $c->paginate('1/custom')];
    }

    #[DataProvider('paginatedResources')]
    public function testAllResourcesUseSharedPagination(\Closure $operation): void
    {
        $http = new FakeHttpClient([FakeHttpClient::json(['data' => [['id' => '3']], 'paging' => ['next'
            => 'ignored', 'cursors' => ['after' => 'x']]]),
            FakeHttpClient::json(['data' => [['id' => '4']]])]);
        $items = iterator_to_array($operation(new Client(new Config('token', '1', '2'), $http)));
        self::assertCount(2, $items);
        self::assertSame('4', $items[1]->get('id'));
        self::assertCount(2, $http->requests);
    }

    public function testMultipartDetectsContentsAndDoesNotExposeLocalPath(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'whatsapp-test-');
        self::assertIsString($file);
        file_put_contents($file, "%PDF-1.7\nTest fixture\n%%EOF");
        try {
            $http = new FakeHttpClient([FakeHttpClient::json(['id' => '3'])]);
            $response = (new Client(new Config('token', '1', '2'), $http))->media()->upload($file);
            self::assertSame('3', $response->string('id'));
            self::assertStringStartsWith('multipart/form-data; boundary=', $http->requests[0]
                ->getHeaderLine('Content-Type'));
            self::assertStringContainsString('Content-Type: application/pdf', $http->bodies[0]);
            self::assertStringContainsString('name="messaging_product"', $http->bodies[0]);
            self::assertStringContainsString('%PDF-1.7', $http->bodies[0]);
            self::assertStringNotContainsString($file, $http->bodies[0]);
            self::assertSame('/v27.0/2/media', $http->requests[0]->getUri()->getPath());
        } finally {
            unlink($file);
        }
    }

    public function testDownloadUsesMetadataThenAuthenticatedAllowedOrigin(): void
    {
        $http = new FakeHttpClient([FakeHttpClient::json(['url'
            => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=3']), new Response(
                200,
                [],
                'PDF bytes'
            )]);
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        try {
            self::assertSame(9, (new Client(new Config('token', '1', '2'), $http))->media()->downloadTo(
                '3',
                $stream,
                100
            ));
            rewind($stream);
            self::assertSame('PDF bytes', stream_get_contents($stream));
            self::assertSame('Bearer token', $http->requests[1]->getHeaderLine('Authorization'));
            self::assertSame('stream', get_resource_type($stream));
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{Response, class-string<\Throwable>}> */
    public static function failedDownloads(): iterable
    {
        yield 'redirect not followed' => [new Response(302, ['Location' => 'https://evil.invalid']),
            ApiException::class];
        yield 'declared oversized' => [new Response(200, ['Content-Length' => '1000'], '12345'),
            ProtocolException::class];
        yield 'actual oversized' => [new Response(200, [], '12345678901'), ProtocolException::class];
    }

    /** @param class-string<\Throwable> $exception */
    #[DataProvider('failedDownloads')]
    public function testDownloadLimitsAndRedirects(Response $response, string $exception): void
    {
        $http = new FakeHttpClient([FakeHttpClient::json(['url' => 'https://lookaside.fbsbx.com/file']), $response]);
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        try {
            $this->expectException($exception);
            (new Client(new Config('token', '1', '2'), $http))->media()->downloadTo('3', $stream, 10);
        } finally {
            fclose($stream);
        }
    }

    public function testUnknownMimeAndRemoteFilePathsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Client(new Config('token', '1', '2'), new FakeHttpClient()))->media()
            ->upload('https://example.org/file.pdf');
    }

    public function testBadPinRejectedBeforeNetwork(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Client(new Config('token', '1', '2'), new FakeHttpClient()))->phoneNumbers()->register('123');
    }
}
