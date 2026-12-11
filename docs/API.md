# Referencia de la API pública

Todos los ejemplos usan `Whatsapp\Client` construido con `Whatsapp\Config`. Los DTO implementan `JsonSerializable`; `get(campo)` devuelve el campo original o `null`, y `string(campo)` devuelve solo valores string. Se preservan arrays y propiedades nuevas de Meta. Los métodos de red pueden lanzar `ApiException`, `ProtocolException` o `TransportException`.

## Configuración

`Config(accessToken, businessAccountId, phoneNumberId, graphVersion = 'v27.0', appSecret = null, timeout = 30, connectTimeout = 10, maxPages = 10000, maxResponseBytes = 10485760)` es inmutable. Los IDs son strings para evitar desbordamiento y pérdida de precisión. `appSecret` agrega `appsecret_proof`; no sustituye el token. Los timeouts se aplican al adaptador por defecto.

`Client(config, http = null, requests = null, streams = null)` acepta un cliente PSR-18 y fábricas PSR-17. Todos sus servicios se construyen sin HTTP. Los objetos con secretos no deben persistirse ni inspeccionarse con herramientas que ignoren `__debugInfo`.

## Plantillas

| Método | Resultado y efecto |
| --- | --- |
| `list(filters = [])` | `JsonObject` con una página y paging original |
| `all(filters = [])` | `Generator<Template>` de todas las páginas |
| `get(id, fields = [])` | `Template`; admite proyección de campos |
| `find(name, language)` | Primera coincidencia exacta por nombre e idioma, o null |
| `create(definition)` | POST a WABA/message_templates |
| `update(id, changes)` | POST al ID de plantilla |
| `delete(name, id = null)` | DELETE por nombre; con ID limita la variante |

`filters` se envía a Meta. Por defecto se solicitan `id,name,status,category,language,components` y páginas de 100 elementos. `all()` no significa todos los campos posibles: solicita campos adicionales mediante `fields`. `Template` añade `id()`, `name()`, `language()`, `status()` y `category()`, todos opcionales cuando hay proyecciones parciales.

## Mensajes

`messages()->send(Message)` devuelve `MessageResponse`; `messageIds()` obtiene todos los IDs aceptados. Atajos: `text(to, body, previewUrl = false)` y `template(to, name, language, components = [])`. `markRead(messageId, typingIndicator = false)` crea un recibo de lectura.

Fábricas inmutables de `Message`: `text`, `template`, `media`, `location`, `reaction`, `contacts`, `interactive`, `fromArray`. `replyTo(id)` devuelve un objeto nuevo. `media` admite tipo, referencia y `isLink`; `options` admite campos compatibles, por ejemplo caption y filename. El acceso de extensión conserva campos nuevos y deja la validación específica a Meta.

## Medios, teléfonos, cuenta, Flows y QR

`media()->upload(file)` detecta MIME y devuelve el ID en `JsonObject`. `get(id)` obtiene metadatos; `downloadTo(id, resource, maxBytes)` copia bytes y devuelve el total, sin cerrar el destino y verifica SHA-256 cuando Meta lo proporciona; `delete(id)` elimina el medio.

`phoneNumbers()->all(query)` recorre todos los números. `get(fields)`, `register(pin)`, `deregister()`, `setPin(pin)`, `requestCode(method, language)`, `verifyCode(code)`, `profile(fields)`, `updateProfile(changes)`, `commerceSettings()` y `updateCommerceSettings(catalogVisible, cartEnabled)` gestionan el número configurado. PIN y código deben ser strings de seis dígitos, conservando ceros iniciales.

`account()->get(fields)` acepta proyecciones Graph, incluidas expresiones de analítica; `subscriptions()`, `subscribe(options)` y `unsubscribe()` operan sobre subscribed_apps. Configura también los campos de la suscripción en tu app Meta.

`flows()->all(query)`, `create(definition)`, `get(id, fields)`, `update(id, changes)`, `uploadJson(id, file)`, `assets(id)`, `publish(id)`, `deprecate(id)` y `delete(id)` cubren el ciclo de administración. `uploadJson` utiliza multipart con `asset_type=FLOW_JSON`. La validación del documento corresponde a Meta. No incluye cifrado RSA/AES del endpoint de intercambio de datos.

`qrCodes()->all()`, `create(message, format)`, `update(code, message)` y `delete(code)` operan en phone/message_qrdls. Los códigos son identificadores opacos; no se convierten a números.

## Extender endpoints

```php
$result = $client->request('GET', '123456789', ['fields' => 'id,name']);
foreach ($client->paginate('123456789/some_edge', ['limit' => 50]) as $item) {
    // Cada item es JsonObject; sustituye some_edge por un edge documentado y permitido.
}
```

`request(method, path, query, body)` acepta GET/POST/DELETE y rutas relativas sin query ni versión. Los arrays en query se codifican como JSON. Solo POST acepta un cuerpo JSON; el array vacío se transmite como objeto `{}`. Los parámetros de autenticación no se pueden reemplazar. `paginate` espera el formato Graph `data`/`paging.cursors.after`.

Esto permite acceder a endpoints adicionales, pero no supone que el SDK tenga modelos especializados, validación de esquemas ni pruebas de integración para todas las APIs de Meta. Funciones restringidas como grupos, llamadas, pagos, Direct Send y herramientas de partners requieren documentación y permisos específicos. Las transferencias binarias especializadas y APIs con otro origen necesitan una integración adicional; no se envía el token a hosts arbitrarios.

## Webhooks

`Webhook(appSecret, verifyToken, maxPayloadBytes = 1048576)` verifica `challenge(query)` y `parse(rawBody, signature)`. La firma debe tener el formato `sha256=...`. `Payload` preserva el sobre completo y expone generadores `events`, `messages` y `statuses`. `Event` contiene `kind`, `accountId`, `field`, `context`, `id()` y `type()`. Su JSON incluye el sobre contextual; `get()` lee campos del evento original.

## Fuentes verificadas

- [Plantillas y endpoints](https://developers.facebook.com/documentation/business-messaging/whatsapp/reference/whatsapp-business-account/message-template-api).
- [Medios: subidas, descargas y límites](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/media).
- [Perfil comercial](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-profiles).
- [Índice oficial de funcionalidades y referencias](https://developers.facebook.com/documentation/business-messaging/whatsapp/llms.txt).
- [Versiones Graph](https://developers.facebook.com/documentation/development/graph-api/changelog).

Consultadas el 11 de diciembre de 2026. Algunas referencias de Meta no fueron accesibles desde el entorno de consulta; los contratos de servicios especializados deben verificarse además mediante pruebas de integración de una cuenta de desarrollo antes de etiquetar una versión estable.
