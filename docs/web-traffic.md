# Visitas y búsquedas web

El administrador puede consultarlas en **Estadísticas → Visitas diarias y búsquedas del sitio web**. Comienzan a medirse al desplegar y migrar esta versión; no se reconstruyen visitas históricas.

- Visita: un navegador al día, con cambio de día en America/Santiago. Una cookie propia HttpOnly, SameSite=Lax, cifrada por Laravel, caduca al terminar el día. Una sesión distinta antes de recibir la primera cookie, otro dispositivo, incógnito o borrar cookies puede contarse nuevamente. La suma del período representa navegadores-día, no personas únicas del período.
- El primer acceso público válido añade un contador. Una huella HMAC de sesión y día en la caché evita duplicados de primeras solicitudes con sesión compartida; caduca al terminar el día más una hora. Tras recibir la cookie no se consulta ni se escribe almacenamiento de medición en las navegaciones normales restantes del día.
- Búsqueda: petición HTML exitosa de primera página con `q` no vacío, hasta 150 caracteres, en catálogo, descuentos, directorio de artistas/tiendas y sus catálogos. Se normalizan espacios y mayúsculas, conservando errores ortográficos y consultas sin resultados. Se almacena una fila por día, término, origen, tienda, artista, formato y condición, incrementando su contador con un UPSERT atómico. No hay filas por visitante ni por cada página abierta.
- Se filtra repetir inmediatamente la misma búsqueda y filtros durante 30 segundos en la sesión. Ordenar los mismos resultados o recargarlos dentro de ese plazo no añade otra búsqueda. Se cuentan consultas nuevas aunque no encuentren discos. No se mide cada tecla del autocompletado ni la paginación.
- Quedan fuera APIs, asistente virtual, app, archivos estáticos, redirecciones, errores, prefetch y bots conocidos. No se mide navegación con sesión de administrador o cuenta del portal. La detección de bots por agente no garantiza excluir toda automatización.
- El informe de visitas usa solo fechas y corresponde al sitio completo. Las búsquedas también admiten tienda y formato; las consultas globales no se atribuyen automáticamente a una tienda. Los filtros de movimientos no afectan este bloque. Top 30 de términos más usados y detalle paginado de todos los agregados, sin cargar todos los textos en memoria.
- Los contadores no conservan IP, usuario, agente ni identificadores de navegador. Los textos de búsqueda no se vinculan a personas. La política de privacidad describe el registro y pide no escribir datos personales. El informe solo es accesible a administración.
- Una búsqueda añade como máximo dos UPSERT pequeños: agregado del término y total diario. Se aprovecha la cantidad de resultados ya calculada, sin volver a ejecutar la búsqueda. No hay peticiones adicionales del navegador, colas ni proveedor externo de analítica.
- Si falla el almacenamiento de medición, la navegación continúa. En una interrupción o despliegue parcial pueden faltar mediciones; no son una auditoría de facturación. Los totales de fichas y clics existentes conservan su significado y su deduplicación.

## Despliegue

```sh
cd ~/public_html/solodiscos.cl
git pull --ff-only origin main
cd app
php artisan migrate --force
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
```

La migración `2026_12_02_000000_create_web_traffic_counters` crea `web_traffic_days` y `web_search_days`. No modifica datos existentes ni `.env`.

La comprobación debe hacerse desde otro navegador sin sesión de administración; consultar la página privada no incrementará los totales.
