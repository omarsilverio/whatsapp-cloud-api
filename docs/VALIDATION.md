# Validación de la implementación

Fecha: 11 de diciembre de 2026.

## Pruebas unitarias

Suite PHPUnit: **152 casos, 325 aserciones**, sin credenciales ni llamadas reales a Meta. Pasó con PHP 8.2.29, 8.3.35 y 8.4.5 del entorno local. Estos números identifican los intérpretes de prueba, no son una recomendación de versión de despliegue; utiliza las versiones parcheadas vigentes.

Se comprueban paginación completa y diferida, filtros, idiomas, cursores repetidos y límites; payloads y serialización; aislamiento de cuentas; errores de Graph y transporte; ausencia de reintentos de escrituras; protección de rutas, origen y autenticación; contratos HTTP de los servicios; subidas multipart y límites; descargas con SHA-256 hexadecimal/base64, redirecciones y tamaño; firma exacta y tamaño de webhooks, handshake, lotes y campos desconocidos.

PHP 8.5 se incluyó en GitHub Actions, junto con resolución de dependencias mínimas. Esa matriz necesita ejecutarse en GitHub antes de afirmar validación en 8.5. Las dependencias mínimas no se han probado localmente.

## Calidad y distribución

- `composer validate --strict`: correcto.
- `composer check`: correcto (PHPUnit, PHPStan nivel 8 y PSR-12).
- `composer audit`: sin avisos de vulnerabilidades conocidas en las dependencias del SDK al ejecutar la consulta.
- phpDocumentor: HTML generado desde el código, sin errores en el informe de documentación.
- `composer archive`: archivo ZIP generado e inspeccionado; no incluye vendor, tests, respaldo, cachés, `.env`, `.git` ni directorios de build.

La herramienta phpDocumentor se instaló por separado en una carpeta temporal y no forma parte de las dependencias del paquete. Su entorno tiene un aviso de severidad baja en Flysystem 1 por normalización de rutas con UTF-8 malformado; se utilizó únicamente con fuentes locales y rutas confiables, sin procesar entradas externas. El SDK no depende de Flysystem.

## Validación pendiente antes de una versión estable

No se ejecutaron envíos, cambios de plantillas ni descargas con una cuenta real de Meta: no se suministraron credenciales de una cuenta de pruebas. Es necesario confirmar permisos, aprobación de plantillas, entrega y callbacks mediante integración. No se afirma cobertura funcional integral de todos los productos de Meta; consulta la matriz de alcance en README y la referencia API.

La aprobación de plantillas, las políticas de mensajería, disponibilidad de funcionalidades restringidas, facturación, integración de partners y cifrado del endpoint de datos de Flows requieren validación específica fuera de la suite unitaria.
