<?php

declare(strict_types=1);

namespace Whatsapp\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Whatsapp\Exception\WebhookException;
use Whatsapp\Webhook\Webhook;

/** Verify exact-byte authentication, batching, unknown types and handshake handling. */
final class WebhookTest extends TestCase
{
    /** @return array<string, mixed> Multiple entries, messages, statuses and template changes. */
    private static function envelope(): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [
            ['id' => '111', 'changes' => [
                ['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => '222'],
                    'contacts' => [['wa_id' => '525512345678']],
                    'messages' => [['id' => 'm1', 'type' => 'text', 'text' => ['body' => 'Hola']],
                        ['id' => 'm2', 'type' => 'future_type', 'future_type' => ['x' => 1]]],
                    'statuses' => [['id' => 'm0', 'status' => 'read'], ['id' => 'm3', 'status' => 'failed',
                        'errors' => [['code' => 1]]]]]],
                ['field' => 'message_template_status_update', 'value' => ['event' => 'APPROVED']],
            ]],
            ['id' => '333', 'changes' => [['field' => 'messages', 'value' => [
                'messages' => [['id' => 'm4', 'type' => 'image', 'image' => ['id' => '123']]],
            ]]]],
        ]];
    }

    public function testAllBatchedEventsAndUnknownFieldsArePreserved(): void
    {
        $body = json_encode(self::envelope(), JSON_THROW_ON_ERROR);
        $payload = (new Webhook('secret', 'verify'))->parse($body, self::sign($body));
        self::assertSame(self::envelope(), $payload->jsonSerialize());
        $events = iterator_to_array($payload->events());
        self::assertCount(6, $events);
        self::assertCount(3, iterator_to_array($payload->messages()));
        self::assertCount(2, iterator_to_array($payload->statuses()));
        self::assertSame('future_type', $events[1]->type());
        self::assertSame('read', $events[2]->type());
        self::assertSame('change', $events[4]->kind);
        self::assertSame('333', $events[5]->accountId);
        self::assertSame(['phone_number_id' => '222'], $events[0]->context['metadata']);
        self::assertSame('m1', $events[0]->id());
        self::assertSame('message', $events[0]->jsonSerialize()['kind']);
        self::assertSame(['x' => 1], $events[1]->get('future_type'));
    }

    public function testChallengeAcceptsDottedAndPhpNormalizedNames(): void
    {
        $webhook = new Webhook('secret', 'verify');
        self::assertSame('001234', $webhook->challenge(['hub.mode' => 'subscribe', 'hub.verify_token' => 'verify',
            'hub.challenge' => '001234']));
        self::assertSame('001234', $webhook->challenge(['hub_mode' => 'subscribe', 'hub_verify_token' => 'verify',
            'hub_challenge' => '001234']));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidChallenges(): iterable
    {
        yield 'missing' => [[]];
        yield 'wrong token' => [['hub.mode' => 'subscribe', 'hub.verify_token' => 'wrong', 'hub.challenge' => '1']];
        yield 'array token' => [['hub.mode' => 'subscribe', 'hub.verify_token' => ['verify'], 'hub.challenge' => '1']];
        yield 'wrong mode' => [['hub.mode' => 'unsubscribe', 'hub.verify_token' => 'verify', 'hub.challenge' => '1']];
        yield 'no challenge' => [['hub.mode' => 'subscribe', 'hub.verify_token' => 'verify']];
    }

    /** @param array<string, mixed> $query */
    #[DataProvider('invalidChallenges')]
    public function testInvalidHandshakeIsRejected(array $query): void
    {
        $this->expectException(WebhookException::class);
        (new Webhook('secret', 'verify'))->challenge($query);
    }

    /** @return iterable<string, array{string}> */
    public static function badSignatures(): iterable
    {
        yield 'missing' => [''];
        yield 'sha1' => ['sha1=' . str_repeat('a', 40)];
        yield 'wrong digest' => ['sha256=' . str_repeat('0', 64)];
        yield 'wrong length' => ['sha256=abc'];
    }

    #[DataProvider('badSignatures')]
    public function testSignatureIsRequiredBeforeParsing(string $signature): void
    {
        $this->expectExceptionMessage('signature verification failed');
        (new Webhook('secret', 'verify'))->parse('not JSON', $signature);
    }

    public function testWhitespaceChangeBreaksSignature(): void
    {
        $body = json_encode(self::envelope(), JSON_THROW_ON_ERROR);
        $this->expectException(WebhookException::class);
        (new Webhook('secret', 'verify'))->parse($body . ' ', self::sign($body));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidBodies(): iterable
    {
        yield 'malformed json' => ['{'];
        yield 'array' => ['[]'];
        yield 'missing envelope' => ['{}'];
        yield 'wrong object' => ['{"object":"page","entry":[]}'];
        yield 'bad entry' => ['{"object":"whatsapp_business_account","entry":[{}]}'];
        yield 'bad change' => ['{"object":"whatsapp_business_account","entry":[{"id":"1","changes":[{}]}]}'];
        yield 'bad events'
            => ['{"object":"whatsapp_business_account","entry":[{"id":"1","changes":['
                . '{"field":"messages","value":{"messages":[1]}}]}]}'];
    }

    #[DataProvider('invalidBodies')]
    public function testAuthenticatedMalformedBodiesAreRejected(string $body): void
    {
        $this->expectException(WebhookException::class);
        (new Webhook('secret', 'verify'))->parse($body, self::sign($body));
    }

    public function testPayloadSizeLimit(): void
    {
        $body = json_encode(self::envelope(), JSON_THROW_ON_ERROR);
        $this->expectExceptionMessage('size limit');
        (new Webhook('secret', 'verify', 10))->parse($body, self::sign($body));
    }

    public function testSecretsAreNotDumpedOrSerialized(): void
    {
        $webhook = new Webhook('secret-app-value', 'secret-verify-value');
        ob_start();
        var_dump($webhook);
        $dump = ob_get_clean();
        self::assertIsString($dump);
        self::assertStringNotContainsString('secret-app-value', $dump);
        self::assertStringNotContainsString('secret-verify-value', $dump);
        $this->expectException(\LogicException::class);
        serialize($webhook);
    }

    /** Generate test signatures from known, non-production credentials. */
    private static function sign(string $body): string
    {
        return 'sha256=' . hash_hmac('sha256', $body, 'secret');
    }
}
