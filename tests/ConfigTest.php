<?php

declare(strict_types=1);

namespace Whatsapp\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Whatsapp\Config;

/** Configuration validation and credential redaction. */
final class ConfigTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): Config}> */
    public static function invalidConfigs(): iterable
    {
        yield 'empty token' => [static fn () => new Config('', '1', '2')];
        yield 'header injection' => [static fn () => new Config("token\r\nEvil: 1", '1', '2')];
        yield 'invalid account' => [static fn () => new Config('token', '../1', '2')];
        yield 'invalid phone' => [static fn () => new Config('token', '1', 'phone')];
        yield 'version injection' => [static fn () => new Config('token', '1', '2', '../v27.0')];
        yield 'timeout' => [static fn () => new Config('token', '1', '2', timeout: 0)];
        yield 'infinite timeout' => [static fn () => new Config('token', '1', '2', timeout: INF)];
        yield 'connection timeout' => [static fn () => new Config('token', '1', '2', timeout: 1, connectTimeout: 2)];
        yield 'page limit' => [static fn () => new Config('token', '1', '2', maxPages: 0)];
        yield 'response limit' => [static fn () => new Config('token', '1', '2', maxResponseBytes: 0)];
        yield 'empty app secret' => [static fn () => new Config('token', '1', '2', appSecret: '')];
    }

    #[DataProvider('invalidConfigs')]
    public function testConfigurationInvariants(\Closure $create): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $create();
    }

    public function testConfigDumpAndJsonCannotLeakSecrets(): void
    {
        $config = new Config('unique-access-token', '123456789012345678901', '2', appSecret: 'unique-app-secret');
        self::assertSame('123456789012345678901', $config->businessAccountId);
        ob_start();
        var_dump($config);
        $dump = ob_get_clean();
        self::assertIsString($dump);
        self::assertStringNotContainsString('unique-access-token', $dump);
        self::assertStringNotContainsString('unique-app-secret', json_encode($config, JSON_THROW_ON_ERROR));
        $this->expectException(\LogicException::class);
        serialize($config);
    }
}
