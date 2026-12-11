<?php

declare(strict_types=1);

namespace Whatsapp\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Whatsapp\Client;
use Whatsapp\Config;
use Whatsapp\Message\Message;

/** Assert actual serialized wire payloads and validate message invariants. */
final class MessageTest extends TestCase
{
    public function testTextWirePayloadAndAcknowledgement(): void
    {
        $http = new FakeHttpClient([FakeHttpClient::json(['messages' => [['id' => 'wamid.1'], ['id' => 'wamid.2']]])]);
        $response = (new Client(new Config('token', '1', '2'), $http))->messages()->text('+525512345678', 'Hola', true);
        self::assertSame(['wamid.1', 'wamid.2'], $response->messageIds());
        self::assertSame([
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => '525512345678',
            'type' => 'text', 'text' => ['body' => 'Hola', 'preview_url' => true],
        ], json_decode((string) $http->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR));
        self::assertSame('application/json', $http->requests[0]->getHeaderLine('Content-Type'));
    }

    public function testTemplateComponentsArePreserved(): void
    {
        $components = [['type' => 'body', 'parameters' => [['type' => 'text', 'parameter_name' => 'customer',
            'text' => 'Omar']]]];
        $payload = Message::template('525512345678', 'invoice_notice', 'es_MX', $components)->jsonSerialize();
        self::assertSame(['name' => 'invoice_notice', 'language' => ['code' => 'es_MX'], 'components'
            => $components], $payload['template']);
        self::assertArrayNotHasKey('components', Message::template('525512345678', 'hello_world', 'en_US')
            ->jsonSerialize()['template']);
    }

    public function testReplyReturnsNewImmutableMessageAndJsonSerialization(): void
    {
        $original = Message::text('525512345678', 'Hola');
        $reply = $original->replyTo('wamid.original');
        self::assertArrayNotHasKey('context', $original->jsonSerialize());
        self::assertSame(['message_id' => 'wamid.original'], $reply->jsonSerialize()['context']);
        self::assertSame($reply->jsonSerialize(), json_decode(json_encode($reply, JSON_THROW_ON_ERROR), true));
    }

    /** @return iterable<string, array{string}> */
    public static function mediaTypes(): iterable
    {
        foreach (['image', 'audio', 'video', 'document', 'sticker'] as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('mediaTypes')]
    public function testMediaPayloadsByIdAndLink(string $type): void
    {
        self::assertSame(['id' => '123'], Message::media('525512345678', $type, '123')->jsonSerialize()[$type]);
        self::assertSame(['link' => 'https://example.org/file'], Message::media(
            '525512345678',
            $type,
            'https://example.org/file',
            true
        )->jsonSerialize()[$type]);
    }

    public function testDocumentFilenameAndCaption(): void
    {
        self::assertSame(
            ['id' => '123', 'caption' => 'Factura', 'filename' => 'invoice.pdf'],
            Message::media('525512345678', 'document', '123', options: ['caption' => 'Factura', 'filename'
                => 'invoice.pdf'])->jsonSerialize()['document']
        );
    }

    public function testLocationReactionAndContacts(): void
    {
        self::assertSame(
            ['latitude' => 19.43, 'longitude' => -99.13, 'name' => 'CDMX'],
            Message::location('525512345678', 19.43, -99.13, 'CDMX')->jsonSerialize()['location']
        );
        self::assertSame(['message_id' => 'wamid.1', 'emoji' => ''], Message::reaction(
            '525512345678',
            'wamid.1',
            ''
        )->jsonSerialize()['reaction']);
        $contacts = [['name' => ['formatted_name' => 'Omar', 'first_name' => 'Omar']]];
        self::assertSame($contacts, Message::contacts('525512345678', $contacts)->jsonSerialize()['contacts']);
    }

    public function testInteractiveFlowAndUnknownExtensionFieldsArePreserved(): void
    {
        $interactive = ['type' => 'flow', 'body' => ['text' => 'Abrir'], 'action' => ['name' => 'flow',
            'parameters' => ['flow_id' => '123']]];
        self::assertSame($interactive, Message::interactive('525512345678', $interactive)
            ->jsonSerialize()['interactive']);
        $payload = ['messaging_product' => 'whatsapp', 'to' => '525512345678', 'type' => 'future', 'future'
            => ['new' => true], 'new_field' => 42];
        self::assertSame($payload, Message::fromArray($payload)->jsonSerialize());
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function invalidMessages(): iterable
    {
        yield 'empty text' => [static fn () => Message::text('525512345678', '')];
        yield 'long text' => [static fn () => Message::text('525512345678', str_repeat('a', 4097))];
        yield 'invalid utf8' => [static fn () => Message::text('525512345678', "\xFF")];
        yield 'local number' => [static fn () => Message::text('123', 'hi')];
        yield 'non-number' => [static fn () => Message::text('52 55 1234', 'hi')];
        yield 'bad name' => [static fn () => Message::template('525512345678', 'Invalid Name', 'es_MX')];
        yield 'bad locale' => [static fn () => Message::template('525512345678', 'test', '../es')];
        yield 'bad type' => [static fn () => Message::media('525512345678', 'zip', '123')];
        yield 'bad reference' => [static fn () => Message::media('525512345678', 'image', '../123')];
        yield 'insecure link' => [static fn () => Message::media(
            '525512345678',
            'image',
            'http://example.org/file',
            true
        )];
        yield 'reference override' => [static fn () => Message::media(
            '525512345678',
            'image',
            '123',
            options: ['id' => '456']
        )];
        yield 'audio caption' => [static fn () => Message::media(
            '525512345678',
            'audio',
            '123',
            options: ['caption' => 'bad']
        )];
        yield 'image filename' => [static fn () => Message::media(
            '525512345678',
            'image',
            '123',
            options: ['filename' => 'bad']
        )];
        yield 'invalid latitude' => [static fn () => Message::location('525512345678', 91, 0)];
        yield 'nan coordinate' => [static fn () => Message::location('525512345678', NAN, 0)];
        yield 'no contacts' => [static fn () => Message::contacts('525512345678', [])];
        yield 'no action' => [static fn () => Message::interactive('525512345678', ['type' => 'button'])];
        yield 'malformed raw' => [static fn () => Message::fromArray(['messaging_product' => 'whatsapp'])];
    }

    #[DataProvider('invalidMessages')]
    public function testInvalidMessagesFailBeforeNetwork(\Closure $build): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $build();
    }
}
