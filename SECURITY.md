# Seguridad

## Reportar un problema

No incluyas tokens, archivos personales, cuerpos completos de webhooks ni credenciales en issues públicos. Cuando el repositorio esté disponible, utiliza [GitHub Private Vulnerability Reporting](https://github.com/omarsilverio/whatsapp-cloud-api/security/advisories/new) si el propietario lo ha habilitado. Si no lo está, solicita un canal privado al mantenedor sin publicar detalles explotables.

## Protecciones de la librería

- Un cliente por cuenta; no existen singletons que reutilicen tokens de otra cuenta.
- Host Graph fijo, rutas relativas validadas y autenticación en Authorization. `appsecret_proof` opcional se calcula internamente.
- TLS verificado, redirecciones desactivadas, tiempos de conexión y de petición finitos.
- Respuestas JSON y descargas con límites de tamaño. El transporte por defecto usa streaming; un transporte inyectado puede bufferizar antes de devolver la respuesta.
- Paginación por cursor, detección de ciclos y error al superar el límite de páginas.
- Verificación HMAC SHA-256 de webhooks sobre bytes originales con comparación constante, antes de decodificar.
- Subidas locales con MIME obtenido por contenido, lista de tipos y límites de tamaño; no se descarga una ruta fuente remota.
- Descargas autenticadas con verificación SHA-256 cuando viene en los metadatos, restringidas al origen de medios permitido; sin escritura implícita en directorios públicos.
- No hay reintentos automáticos de envíos ni de operaciones con efectos secundarios.
- No se almacenan cuerpos de error remotos ni excepciones de transporte con peticiones que contengan tokens.

## Responsabilidades de la aplicación

Mantener PHP, Composer y dependencias actualizados; ejecutar `composer audit`. Dar al token solo los permisos de Meta necesarios. Guardar secretos fuera del repositorio y del directorio público. Redactar Authorization y appsecret_proof en proxies, APM y logs. Configurar `zend.exception_ignore_args=On`; herramientas como `print_r`/`var_export` o un depurador pueden inspeccionar propiedades privadas aunque `var_dump` esté redactado. No serializar clientes HTTP.

Leer cuerpos HTTP con límites antes de pasarlos al SDK. Usar HTTPS en el receptor de webhooks, deduplicar entregas y verificar que el account ID/phone ID del evento pertenece al tenant esperado antes de procesarlo. Una firma válida autentica a la app, no selecciona automáticamente un tenant. No asumir orden ni entrega única.

Autorizar las rutas de archivos subidos mediante una raíz de almacenamiento confiable. La detección MIME no elimina malware ni comprueba los códecs. Guardar descargas fuera del directorio público, usar nombres propios, permisos restrictivos y apertura exclusiva; eliminar archivos parciales. El SDK no ejecuta ni interpreta los archivos descargados.

Si se inyecta un adaptador PSR-18, debe validar TLS, aplicar timeouts y no seguir redirecciones, especialmente cuando se envía Authorization. Los límites se verifican al leer la respuesta; no pueden deshacer una descarga que un adaptador ya haya bufferizado.

No se garantiza ausencia absoluta de vulnerabilidades. Las pruebas unitarias no sustituyen una prueba de integración con una cuenta de pruebas ni una revisión independiente antes de una versión pública estable.
