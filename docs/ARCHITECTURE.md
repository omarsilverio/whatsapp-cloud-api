# Análisis y arquitectura

## Hallazgos del prototipo

El código recibido tenía 53 archivos PHP y aproximadamente 4.067 líneas. No incluía manifiesto Composer, autoload, pruebas, licencia, controles de CI ni documentación de instalación. La carpeta tampoco era un repositorio Git. Los namespaces con mayúsculas se encontraban en directorios en minúsculas, una incompatibilidad potencial de autoload en Linux.

`Whatsapp::getInstancia()` compartía un singleton entre cuentas y el constructor consultaba plantillas por red. Las clases dependían de `Utils\Peticiones\Cliente` y `Utils\Validator\Validator`, ausentes de este proyecto. `Templete` combinaba modelo, acceso HTTP y consultas estáticas; la consulta no recorría todos los cursores. `obtenerPlantilla()` invocaba un getter distinto al definido en la clase. El envío por plantilla estaba comentado y `preview_url` no se propagaba desde la fachada.

Muchos constructores atrapaban excepciones y hacían `echo`, dejando objetos parcialmente inicializados. Se tomaba solo el primer elemento de varios arrays de eventos. Las subidas efectuaban HTTP dentro del constructor y deducían MIME de la extensión. Las descargas escribían en directorios con permisos `0777`, elegían nombres implícitos y serializaban propiedades con `get_object_vars`, con riesgo de incluir detalles internos. No había verificación HMAC de webhooks en la librería.

## Estructura final

```text
Client (fachada por cuenta)
  ├── Templates / Messages / Media / PhoneNumbers / Account / Flows / QrCodes
  └── GraphClient (protocolo, errores, paginación, límites)
        ├── PSR-18 ClientInterface
        ├── PSR-17 RequestFactoryInterface
        └── PSR-17 StreamFactoryInterface
Message / Template / JsonObject / MessageResponse (valores serializables)
Webhook → Payload → Event (autenticación y procesamiento del lote completo)
```

Se emplean composición e inyección de dependencias para separar protocolo, recursos y valores. `Client` es una fachada que facilita el consumo; no es global. Los servicios mantienen el alcance de una sola cuenta. `Templates` funciona como repositorio de recursos remotos; la paginación es un generador con lectura diferida. Las fábricas de `Message` crean valores inmutables sin efectos de red. `GraphClient` es un adaptador de interfaces PSR; los errores se traducen a excepciones propias.

No se introduce una interfaz por cada clase ni una jerarquía de estrategias para payloads que solo cambian datos. Esos patrones añadirían indirección sin variación de comportamiento. El transporte sí necesita una interfaz porque se sustituye en pruebas y en aplicaciones. Los formatos extensibles de Meta se conservan como arrays documentados en PHPDoc.

## Decisiones y límites

- PHP 8.2 define el mínimo de sintaxis; no se utilizan construcciones exclusivas de 8.3 o posteriores. Composer acepta la rama 8.x desde 8.2. La matriz publicada debe pasar antes de etiquetar una versión estable.
- La versión Graph se configura por cliente. El valor inicial se verificó contra el changelog oficial, pero no se actualiza automáticamente.
- Los datos remotos conservan campos nuevos. Los DTO exponen getters opcionales para proyecciones parciales y `JsonSerializable` explícito, sin serializar credenciales.
- Los fallos HTTP son excepciones, nunca `null` ni texto impreso. Las entradas inválidas fallan antes de enviar una petición.
- No se implementan reintentos automáticos ni un supuesto mecanismo de idempotencia para mensajes. Una respuesta perdida puede corresponder a un mensaje que Meta sí aceptó.
- La librería no implementa servidor HTTP, cola, base de datos, caché, gestión de tenants, OAuth de alta ni políticas comerciales. Estas responsabilidades pertenecen a la aplicación.
- Las pruebas son contratos de HTTP simulado y regresiones de seguridad. No prueban aprobación de plantillas, permisos reales, entrega, facturación ni capacidades restringidas de una cuenta Meta.

El código original se conserva localmente en `.legacy-backup/src`, excluido de Git y de la distribución. La migración es explícita; no se reutilizan sus clases inseguras como adaptadores ocultos.
