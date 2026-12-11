<?php

declare(strict_types=1);

namespace Whatsapp\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Whatsapp\Client;
use Whatsapp\Config;
use Whatsapp\Exception\ProtocolException;
use Whatsapp\Http\GraphClient;

/** Download integrity, resource cleanup and upload limit regression tests. */
final class MediaSecurityTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function validChecksums(): iterable
    {
        yield 'hex' => [hash('sha256', 'trusted bytes')];
        yield 'base64' => [base64_encode(hash('sha256', 'trusted bytes', true))];
    }

    #[DataProvider('validChecksums')]
    public function testDownloadVerifiesChecksum(string $checksum): void
    {
        $http = new FakeHttpClient([
            FakeHttpClient::json(['url' => 'https://lookaside.fbsbx.com/file', 'sha256' => $checksum]),
            new Response(200, [], 'trusted bytes'),
        ]);
        $destination = fopen('php://temp', 'w+b');
        self::assertIsResource($destination);
        try {
            self::assertSame(13, (new Client(new Config('token', '1', '2'), $http))
                ->media()->downloadTo('3', $destination));
        } finally {
            fclose($destination);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function badChecksums(): iterable
    {
        yield 'mismatch' => [hash('sha256', 'different content')];
        yield 'invalid base64' => ['not-a-checksum'];
        yield 'wrong size' => [base64_encode('short')];
    }

    #[DataProvider('badChecksums')]
    public function testDownloadRejectsCorruptionOrInvalidMetadata(string $checksum): void
    {
        $http = new FakeHttpClient([
            FakeHttpClient::json(['url' => 'https://lookaside.fbsbx.com/file', 'sha256' => $checksum]),
            new Response(200, [], 'trusted bytes'),
        ]);
        $destination = fopen('php://temp', 'w+b');
        self::assertIsResource($destination);
        try {
            $this->expectException(ProtocolException::class);
            (new Client(new Config('token', '1', '2'), $http))->media()->downloadTo('3', $destination);
        } finally {
            fclose($destination);
        }
    }

    public function testMetadataWithoutUrlIsRejected(): void
    {
        $destination = fopen('php://temp', 'w+b');
        self::assertIsResource($destination);
        try {
            $this->expectException(ProtocolException::class);
            (new Client(new Config('token', '1', '2'), new FakeHttpClient()))
                ->media()->downloadTo('3', $destination);
        } finally {
            fclose($destination);
        }
    }

    public function testUploadLimitIsCheckedBeforeSendingAndFileCanBeReopened(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'whatsapp-limit-');
        self::assertIsString($file);
        file_put_contents($file, 'more than five bytes');
        $http = new FakeHttpClient();
        $factory = new HttpFactory();
        $graph = new GraphClient(new Config('token', '1', '2'), $http, $factory, $factory);
        try {
            try {
                $graph->upload('2/media', $file, 'text/plain', maxBytes: 5);
                self::fail('Oversized upload must throw.');
            } catch (\InvalidArgumentException) {
                self::assertCount(0, $http->requests);
                self::assertSame('more than five bytes', file_get_contents($file));
            }
        } finally {
            unlink($file);
        }
    }

    public function testFlowAssetMultipartSchema(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'whatsapp-flow-');
        self::assertIsString($file);
        file_put_contents($file, '{"version":"7.0","screens":[]}');
        $http = new FakeHttpClient();
        try {
            (new Client(new Config('token', '1', '2'), $http))->flows()->uploadJson('3', $file);
            self::assertSame('/v27.0/3/assets', $http->requests[0]->getUri()->getPath());
            self::assertStringContainsString('FLOW_JSON', $http->bodies[0]);
            self::assertStringContainsString('flow.json', $http->bodies[0]);
            self::assertStringContainsString('Content-Type: application/json', $http->bodies[0]);
        } finally {
            unlink($file);
        }
    }

    public function testCannotInjectMultipartMimeHeaders(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'whatsapp-mime-');
        self::assertIsString($file);
        file_put_contents($file, 'fixture');
        $factory = new HttpFactory();
        $graph = new GraphClient(new Config('token', '1', '2'), new FakeHttpClient(), $factory, $factory);
        try {
            $this->expectException(\InvalidArgumentException::class);
            $graph->upload('2/media', $file, "text/plain\r\nX-Evil: yes");
        } finally {
            unlink($file);
        }
    }

    public function testBodyCannotOverrideAuthentication(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Client(new Config('token', '1', '2'), new FakeHttpClient()))
            ->request('POST', '1', body: ['access_token' => 'other']);
    }
}
