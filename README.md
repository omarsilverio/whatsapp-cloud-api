# WhatsApp Cloud API para PHP

SDK independiente de frameworks para consumir la API oficial de Meta. PHP **8.2+** dentro de la rama 8.x, autoload **PSR-4**, transporte **PSR-18**, fábricas **PSR-17**, valores inmutables serializables y documentación **PHPDoc**.

Este proyecto no está afiliado a Meta. La aceptación de una petición no garantiza entrega: consulta los estados mediante webhooks. Las políticas, permisos, disponibilidad por país y capacidades de la cuenta los determina Meta.

## Estado e instalación

Nombre del paquete: `omarsilverio/whatsapp-cloud-api`. El código ya está disponible en [GitHub](https://github.com/omarsilverio/whatsapp-cloud-api). La publicación en GitHub y el registro en Packagist son pasos distintos; consulta [Publicación](docs/RELEASING.md). Hasta que exista una versión estable registrada en Packagist, no se debe asumir que `composer require` puede resolverla desde el índice público.

Para instalar ahora desde GitHub, ejecuta en tu aplicación:

```bash
composer config repositories.whatsapp-cloud-api vcs https://github.com/omarsilverio/whatsapp-cloud-api
composer require omarsilverio/whatsapp-cloud-api:dev-main
```

`dev-main` sigue la rama de desarrollo; aún no es una versión estable publicada. La [matriz de CI verificada](https://github.com/omarsilverio/whatsapp-cloud-api/actions/runs/49318220549) pasó sus ocho trabajos para PHP 8.2–8.5 y dependencias fijadas/mínimas. Consulta el alcance de estas pruebas en [VALIDATION.md](docs/VALIDATION.md).

Para desarrollo local:

```bash
composer install
composer check
```

Para usar una copia local desde otra aplicación, añade en su `composer.json`:

```json
{
    "repositories": [{"type": "path", "url": "../whatsapp-cloud-api"}],
    "require": {"omarsilverio/whatsapp-cloud-api": "@dev"}
}
```

Una vez publicada una versión estable en Packagist:

```bash
composer require omarsilverio/whatsapp-cloud-api:^1.0
```

Se requieren las extensiones `fileinfo`, `json` y `mbstring`. Las pruebas utilizan PHPUnit 10 para ejecutar la misma suite desde PHP 8.2. El flujo de CI incluye PHP 8.2, 8.3, 8.4 y 8.5, que figura como la rama más reciente en la [tabla oficial consultada](https://www.php.net/supported-versions.php). No se garantiza compatibilidad con versiones futuras sin ejecutar CI.

## Configurar el cliente

```php
use Whatsapp\Client;
use Whatsapp\Config;

require __DIR__ . '/vendor/autoload.php';

$client = new Client(new Config(
    accessToken: getenv('WHATSAPP_ACCESS_TOKEN') ?: throw new RuntimeException('Falta el token'),
    businessAccountId: getenv('WHATSAPP_BUSINESS_ACCOUNT_ID') ?: throw new RuntimeException('Falta WABA ID'),
    phoneNumberId: getenv('WHATSAPP_PHONE_NUMBER_ID') ?: throw new RuntimeException('Falta phone ID'),
    graphVersion: 'v27.0',
    appSecret: getenv('META_APP_SECRET') ?: null,
));
```

Cada cliente mantiene su propia cuenta y token. Su construcción no consulta Meta. No hay singleton, estado global, logs ni lecturas implícitas de variables de entorno dentro del SDK. `v27.0` es el valor inicial según el [changelog de Graph consultado el 11 de diciembre de 2026](https://developers.facebook.com/documentation/development/graph-api/changelog); puedes configurar otra versión vigente.

## Obtener todas las plantillas

```php
foreach ($client->templates()->all() as $template) {
    printf("%s [%s]: %s\n", $template->name(), $template->language(), $template->status());
    $components = $template->get('components');
}

$template = $client->templates()->find('aviso_factura', 'es_MX');
$byId = $client->templates()->get('123456789', ['id', 'name', 'quality_score', 'components']);
$firstPage = $client->templates()->list(['status' => 'APPROVED', 'limit' => 25]);
$asJson = json_encode($byId, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
```

`all()` recorre todas las páginas de forma diferida. Conserva los filtros y usa cursores; no sigue URLs `paging.next`. Si hay un cursor repetido o se alcanza `maxPages`, lanza una excepción en vez de entregar una lista incompleta silenciosamente. Para conservar todos los resultados, termina de recorrer el generador. Los nombres pueden repetirse en diferentes idiomas; `find()` exige nombre e idioma.

## Crear, editar y eliminar plantillas

```php
$created = $client->templates()->create([
    'name' => 'aviso_factura',
    'language' => 'es_MX',
    'category' => 'UTILITY',
    'components' => [['type' => 'BODY', 'text' => 'Tu factura está disponible.']],
]);

// Estas operaciones modifican recursos reales cuando se ejecutan con credenciales válidas.
$client->templates()->update('123456789', ['components' => [
    ['type' => 'BODY', 'text' => 'Tu comprobante está disponible.'],
]]);
$client->templates()->delete('aviso_factura', '123456789'); // una variante
// delete('aviso_factura') elimina las variantes de todos los idiomas.
```

Meta valida la categoría, las reglas de componentes y las restricciones de edición y aprobación. El SDK conserva campos nuevos y permite solicitarlos con `fields`. Consulta la [referencia oficial de plantillas](https://developers.facebook.com/documentation/business-messaging/whatsapp/reference/whatsapp-business-account/message-template-api).

## Enviar mensajes

```php
use Whatsapp\Message\Message;

$response = $client->messages()->text('525512345678', 'Hola', previewUrl: true);
$ids = $response->messageIds();

$client->messages()->template('525512345678', 'aviso_factura', 'es_MX');
$client->messages()->send(Message::text('525512345678', 'Gracias')->replyTo('wamid.original'));
$client->messages()->send(Message::media('525512345678', 'document', '123456789', options: [
    'caption' => 'Factura', 'filename' => 'factura.pdf',
]));
$client->messages()->send(Message::location('525512345678', 19.43, -99.13, 'Ciudad de México'));
$client->messages()->send(Message::reaction('525512345678', 'wamid.original', '👍'));
$client->messages()->markRead('wamid.original', typingIndicator: true);
```

También se admiten imagen, audio, video, sticker, contactos e interacciones de botón, lista, URL, producto y Flow. Para los componentes de plantillas e interacciones se utiliza el esquema de Meta, evitando limitar variantes de autenticación, carrusel o parámetros con nombre. Ejemplo:

```php
$client->messages()->send(Message::interactive('525512345678', [
    'type' => 'button',
    'body' => ['text' => '¿Necesitas ayuda?'],
    'action' => ['buttons' => [
        ['type' => 'reply', 'reply' => ['id' => 'support', 'title' => 'Soporte']],
    ]],
]));
```

`Message::fromArray()` permite campos y tipos nuevos con el sobre estándar `to`/`type`; usa `Client::request()` cuando un endpoint requiera otro esquema de destinatario. La validación local comprueba invariantes básicos, no pretende reproducir todas las reglas dinámicas de Meta.

## Archivos multimedia

```php
$uploaded = $client->media()->upload('/ruta/confiable/factura.pdf');
$metadata = $client->media()->get($uploaded->string('id') ?? throw new RuntimeException('Falta media ID'));

// El destino lo decide la aplicación; utiliza un directorio privado y no sobreescribas archivos existentes.
$destination = fopen('/ruta/privada/archivo.pdf', 'xb');
if ($destination === false) {
    throw new RuntimeException('No se pudo abrir el destino');
}
try {
    $client->media()->downloadTo('123456789', $destination, maxBytes: 10 * 1024 * 1024);
} finally {
    fclose($destination);
}
```

Las subidas detectan MIME con `fileinfo`, aplican límites y cierran sus streams. Los archivos fuente deben ser rutas locales autorizadas por tu aplicación. Las descargas obtienen una URL vigente de Meta, solo aceptan `https://lookaside.fbsbx.com`, rechazan redirecciones, limitan los bytes copiados y verifican SHA-256 cuando Meta lo incluye en los metadatos. Una excepción puede dejar un archivo parcial; la aplicación debe descartarlo. XML y ZIP no se presentan como documentos admitidos. La detección MIME no sustituye un antivirus ni valida los códecs internos. Consulta [medios y límites oficiales](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media).

## Webhooks autenticados

```php
use Whatsapp\Webhook\Webhook;

$webhook = new Webhook(
    appSecret: getenv('META_APP_SECRET') ?: throw new RuntimeException('Falta app secret'),
    verifyToken: getenv('WHATSAPP_VERIFY_TOKEN') ?: throw new RuntimeException('Falta verify token'),
);

// GET: devuelve el challenge como texto sin modificarlo.
$challenge = $webhook->challenge($_GET);

// POST: verifica la firma de los bytes originales antes de interpretar JSON.
$payload = $webhook->parse($rawHttpBody, $signatureHeader);
foreach ($payload->events() as $event) {
    // kind: message, status o change; context incluye metadata y contactos.
    $data = $event->get('text');
}
```

El ejemplo HTTP completo está en [examples/webhook.php](examples/webhook.php). Se procesan todas las entradas, cambios, mensajes y estados; los tipos desconocidos se conservan. La firma no impide repeticiones: tu aplicación debe deduplicar, persistir y encolar antes de responder 200. El SDK no crea un servidor ni gestiona almacenamiento. `Payload` acepta datos ya confiables; en una petición HTTP usa siempre `Webhook::parse()`.

## Otros recursos y extensibilidad

| Servicio | Operaciones |
| --- | --- |
| `templates()` | Listar una página o todas, buscar por idioma, obtener, crear, editar, eliminar |
| `messages()` | Enviar mensajes y plantillas, marcar leído, indicar escritura |
| `media()` | Subir, obtener metadatos, descargar a stream, eliminar |
| `phoneNumbers()` | Listar números, consultar, registrar, desregistrar, PIN, verificar código, perfil, comercio |
| `account()` | Campos de WABA, proyecciones de analítica, suscribir y desuscribir app |
| `flows()` | Listar, crear, consultar, editar, subir JSON, activos, publicar, deprecar, eliminar |
| `qrCodes()` | Listar, crear, actualizar, eliminar enlaces QR |
| `request()` / `paginate()` | Endpoints Graph adicionales y nuevas funcionalidades |

Las llamadas, grupos, pagos, Direct Send, registro de partners, inventario de catálogos y cifrado de intercambio de datos de Flows no tienen servicios especializados en esta versión. Los endpoints Graph compatibles con GET/POST/DELETE pueden consumirse con `request()`, sujetos a sus permisos y esquema. Esto no equivale a una implementación ni a una validación integral de cada producto de Meta. Consulta [alcance y referencia](docs/API.md).

## Errores y seguridad

```php
use Whatsapp\Exception\ApiException;
use Whatsapp\Exception\TransportException;

try {
    $client->messages()->text('525512345678', 'Hola');
} catch (ApiException $error) {
    // httpStatus, graphCode, errorSubcode, traceId, transient, retryAfter
    // Registra solo los metadatos necesarios para soporte, nunca el token ni cuerpos con datos personales.
} catch (TransportException $error) {
    // El resultado de un envío puede ser incierto; no repetirlo ciegamente.
}
```

No hay reintentos automáticos de escrituras. `isRetryable()` es una señal para una política de tu aplicación, no una garantía de idempotencia. `ProtocolException` identifica JSON o paginación inválidos y límites excedidos; `WebhookException` indica problemas de autenticación o estructura del webhook. Los errores de entrada generan `InvalidArgumentException`. No se usan `assert()` para validar producción ni se ocultan errores con `echo`.

El transporte por defecto verifica TLS, tiene timeouts y desactiva redirecciones. Puedes inyectar un cliente PSR-18 y fábricas PSR-17; es tu responsabilidad conservar esas protecciones y los límites del transporte. Tokens y secretos se redactan en `var_dump`, se marcan con `SensitiveParameter` y no se serializan con PHP. No utilices `print_r`, `var_export`, depuradores, trazas con argumentos ni logs HTTP sobre objetos internos: estas herramientas pueden inspeccionar propiedades privadas. Configura `zend.exception_ignore_args=On`. Lee [SECURITY.md](SECURITY.md).

## Desarrollo y documentación

```bash
composer test           # PHPUnit, sin llamadas a Meta
composer analyse        # PHPStan nivel 8
composer cs             # PSR-12
composer validate --strict
composer audit
```

Las clases públicas incluyen PHPDoc, tipos nativos, contratos de arrays, excepciones y comentarios sobre efectos de red. [docs/API.md](docs/API.md) explica cada servicio y [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) recoge el análisis del código original y las decisiones de diseño. Para generar HTML con una instalación oficial de phpDocumentor 3: `phpdoc run -d "$PWD/src" -t "$PWD/.phpdoc/html" --cache-folder "$PWD/.phpdoc/cache"`. La API inicial sustituye clases y métodos del prototipo; consulta [migración](docs/MIGRATION.md).

Licencia [MIT](LICENSE).
