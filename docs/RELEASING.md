# Publicación en GitHub y Packagist

El paquete se llama `omarsilverio/whatsapp-cloud-api`. Composer instala paquetes; Packagist es el índice público habitual. Subir a GitHub no registra automáticamente un paquete nuevo en Packagist.

## Antes de una versión estable

1. Ejecutar `composer install`, `composer validate --strict`, `composer check` y `composer audit`.
2. Esperar que la matriz de GitHub Actions pase con PHP 8.2, 8.3, 8.4 y 8.5. Probar también las dependencias mínimas.
3. Probar en una cuenta Meta de desarrollo: listar una WABA con varias páginas de plantillas, enviar texto y una plantilla aprobada, subir/descargar un documento y recibir un webhook firmado. Guardar evidencia sin secretos. Verificar separadamente los servicios que vayan a utilizarse en producción.
4. Revisar diff, distribución `composer archive --format=zip --dir=build`, licencia, changelog y guía de migración. No incluir `.env`, archivos descargados, backup ni vendor.
5. Crear primero una etiqueta de prepublicación si falta validación de integración, por ejemplo `v1.0.0-rc.1`. No anunciar estabilidad por haber pasado solo mocks.

## Registrar una versión

1. Subir el código al repositorio GitHub `omarsilverio/whatsapp-cloud-api`.
2. Crear la etiqueta SemVer correspondiente al commit revisado y subirla. No añadir un campo `version` fijo a composer.json.
3. Iniciar sesión en [Packagist](https://packagist.org/) con la cuenta del mantenedor y enviar la URL del repositorio en Submit. El repositorio debe ser público para el índice público.
4. Configurar la integración de actualización automática de Packagist y verificar el paquete y la versión indexada.
5. En una carpeta vacía ejecutar `composer require omarsilverio/whatsapp-cloud-api:^1.0` después de publicar la versión estable; confirmar que autoload encuentra `Whatsapp\Client`.

La instalación desde VCS puede utilizarse antes de registrar Packagist, agregando la URL del repositorio en `repositories`. Los usuarios deben decidir explícitamente si aceptan una versión RC o dev. No se publica una versión estable ni se configura Packagist sin completar y registrar la validación anterior.
