# Migración del prototipo

Esta es la primera API preparada para Composer. Sustituye la API del prototipo y necesita adaptar llamadas existentes. El namespace principal `Whatsapp` se conserva; los nombres de clases y directorios ahora respetan PSR-4 en sistemas sensibles a mayúsculas.

| Prototipo | API nueva |
| --- | --- |
| `Whatsapp::getInstancia(token, waba, phone)` | `new Client(new Config(token, waba, phone))` |
| `getTempletes()` | `templates()->all()`; convertir con `iterator_to_array` si necesitas un array |
| `obtenerPlantilla(nombre)` | `templates()->find(nombre, idioma)` |
| `Templete::getTempletes(...)` | `templates()->all(filtros)` |
| `enviarMensajeTextoWhatsapp(to, body, preview)` | `messages()->text(to, body, preview)` |
| `enviarMensajeDocumentoWhatsapp(to, filepath, caption)` | `media()->upload(filepath)`, después `messages()->send(Message::media(...))` |
| `enviarMensajeInteractivoWhatsapp(...)` | `messages()->send(Message::interactive(to, interactive))` |
| `receivePayload(array)` | HTTP: `Webhook::parse(rawBody, signature)`; datos ya confiables: `new Payload(array)` |
| `obtenerFileWhatsapp(...)` | `media()->get(id)` / `media()->downloadTo(id, stream, maxBytes)` |
| `getArrayTemplete()` / `getArrayResponse()` | `jsonSerialize()` o `json_encode(objeto, JSON_THROW_ON_ERROR)` |

No se incluye `getTokenAccesso()`: el SDK administra Authorization internamente. No se descargan plantillas ni medios en constructores. Los envíos devuelven `MessageResponse`; los métodos de recursos devuelven DTO `JsonObject` o `Template`, no mezclas de arrays y `null`. Los errores se atienden con excepciones.

Los webhooks pueden contener varias cuentas, cambios y mensajes. Recorre `events()`, `messages()` o `statuses()` y no presupongas índice cero. Un evento conserva su WABA, campo y contexto completo. Verifica el tenant, deduplica y guarda los datos necesarios antes de responder.
