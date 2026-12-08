# Plugin SoloDiscos para WooCommerce 1.5.1

Un solo ZIP contiene la sincronización de ventas atribuidas y el módulo opcional de Discogs/Spotify. El módulo de catálogo funciona únicamente con un token personal de Discogs y no requiere licencia de DWooSync ni conexión al portal de SoloDiscos. No hay cuotas comerciales. La respuesta de HTTP 429 del proveedor activa una pausa y los reintentos posteriores respetan sus límites técnicos.

La versión 1.5.1 inicia la interfaz integrada en español aunque el antiguo DWooSync hubiera guardado inglés, sin modificar plantillas ni credenciales. Esta elección inicial se aplica una vez; después puede elegirse inglés desde las opciones del módulo. El idioma del módulo prevalece sobre el idioma general de WordPress para los textos originales en español.

## Configuración y migración

1. Actualizar el servidor. La versión 1.5.1 del plugin no añade migraciones; el contador de peticiones requiere las migraciones de la integración ya existente.
2. Descargar `solodiscos-woocommerce.zip` desde el portal de tienda o desde `app/integrations/solodiscos-woocommerce.zip`.
3. En WordPress, actualizar el plugin SoloDiscos y desactivar el antiguo DWooSync antes de habilitar el módulo integrado. Se detectan también instalaciones activas en red para evitar clases duplicadas.
4. En WooCommerce → SoloDiscos → Discogs y Spotify, activar el interruptor y guardar el token personal de Discogs y las credenciales Spotify Client ID/Client Secret. Los valores guardados se muestran enmascarados; dejarlos sin modificar los conserva, reemplazarlos los actualiza y vaciar el campo y guardar los elimina. Desactivar el módulo no elimina productos, opciones ni credenciales y no desactiva las ventas.
5. En «Plantillas, categorías y opciones de importación» se conservan las opciones `dwoosync_options`. Abrir un producto WooCommerce, buscar el disco o release ID y seleccionar su edición. Se mantiene el producto existente, su precio y stock. No se soporta el editor de producto experimental por bloques sin los hooks clásicos de metaboxes.

Spotify utiliza su API mediante Client Credentials para buscar un álbum y mostrar el iframe oficial del shortcode `discogsync_spotify`. Un fallo de Spotify ofrece un enlace de búsqueda y no bloquea la importación. No se incluyen experimentos de reproductor demo ni credenciales incrustadas. El acceso efectivo de cada aplicación de Spotify depende de su modalidad y permisos; Client Credentials no equivale a controlar la reproducción de una cuenta personal.

## Descripción corta y larga

En «Plantillas, categorías y opciones de importación» cada editor tiene botones para insertar campos en la posición del cursor, tanto en la vista visual de WordPress como en la vista HTML. Se puede elegir y ordenar información distinta en cada descripción. Las plantillas existentes se conservan; el importador usa el mismo valor inicial que el editor al no existir una plantilla guardada.

Campos disponibles: artista, todos los artistas, álbum, formato, edición/presentación, cantidad de discos, año, fecha de publicación, país, sello, número de catálogo, código de barras, géneros, estilos, lista y cantidad de canciones, duración total, créditos, compañías, notas, identificadores, ID de edición, ID maestro, URL y enlace a Discogs. Se usan únicamente los datos del release ya consultado; no se hacen llamadas adicionales para completar estos campos ni se inventan valores ausentes. La duración solo se calcula si todas las pistas tienen duración informada.

Con el idioma español, Vinyl se muestra como Vinilo y Europe como Europa, entre otras traducciones conocidas. No se traduce ni reescribe el nombre del artista o del álbum.

Cada descripción tiene la casilla «Mostrar Spotify en esta descripción», independiente de la otra. Si se activa, el shortcode se mantiene en su posición o se añade al final una sola vez; si se desactiva, se elimina de esa salida aunque la plantilla antigua todavía lo contenga. Antes de guardar una elección explícita se respeta la presencia de Spotify en las plantillas anteriores. Se procesa también el shortcode en la descripción corta pública; en el editor de WordPress puede verse como texto. Los productos ya importados no se modifican automáticamente: guardar la configuración afecta las próximas importaciones.

## Spotify en cada producto

Desde Productos → Editar producto, el bloque «Spotify · SoloDiscos» muestra una vista previa del álbum. Los resultados muestran carátulas de 64 × 64 píxeles junto al álbum, artista y fecha, con un indicador si no hay imagen. Se puede buscar por artista y título, elegir un resultado o pegar el enlace de un álbum de `open.spotify.com`. Se aceptan también enlaces localizados, URI `spotify:album:…` y el identificador de álbum. No se aceptan enlaces de canciones, playlists ni otros dominios.

El selector permite respetar las plantillas generales, mostrar el reproductor en la descripción corta, larga o ambas, u ocultarlo únicamente en ese producto. Los ajustes se guardan al actualizar el producto, separados del texto en el metadato `_solodiscos_spotify`. No se sobrescriben al reimportar Discogs. «Usar coincidencia automática» elimina la elección manual al guardar y vuelve a buscar con el título del producto; no cambia la ubicación elegida. La vista previa sigue visible para revisión aunque se haya elegido ocultar el reproductor en la tienda.

Las búsquedas del editor requieren nonce y permiso para editar el producto. Usan las credenciales Spotify guardadas en el servidor y el mercado CL; no revelan tokens al navegador ni cuentan como peticiones a Discogs. Pegar un enlace de álbum no requiere consultar la API. La vista previa no guarda cambios, y una búsqueda fallida permite conservar la selección anterior. La selección manual se muestra mediante el iframe oficial y evita búsquedas automáticas en la página pública.

La interfaz conserva el editor clásico de WooCommerce. Las pruebas del paquete simulan las respuestas de Spotify y comprueban permisos, persistencia, ubicación, ocultación y reimportación; la disponibilidad y reproducción real del álbum dependen de Spotify.

## Medición del uso

Solo se incrementa al ejecutar una solicitud HTTP al API de Discogs; se incluyen los intentos fallidos y las respuestas de error. No se incrementa al usar una respuesta de caché, comprobar una pausa vigente, importar datos ya obtenidos o consultar Spotify. Una importación que necesita consultar Discogs sí cuenta esa petición. Las imágenes CDN no se incluyen en el contador de API.

El contador diario UTC se incrementa de forma atómica en WordPress, sin bloquear por cuotas. Se conserva una identidad de instalación UUID y se reporta al endpoint autenticado `POST /api/v1/woocommerce/discogs-usage` con solo `installation_id`, `day` y `total`. La tienda se deriva de su clave existente de SoloDiscos. No se envían búsquedas, releases, credenciales ni datos de compradores. La conexión de SoloDiscos sigue requiriendo la clave de tienda existente; no es requisito para usar Discogs.

El envío usa Action Scheduler en el grupo `solodiscos`, con alternativa WP-Cron. Sin clave, se acumula localmente; los errores de reporte no borran cantidades y se reintenta. Solo se eliminan contadores antiguos confirmados por el servidor. Cada contador de servidor conserva el mayor acumulado por tienda/instalación/día: reintentos o mensajes fuera de orden no duplican ni reducen cifras. Cambiar la identidad de instalación inicia otra serie. Las cantidades son reportadas por el plugin, no una auditoría independiente del proveedor.

Los totales aparecen en Administración → Ventas integradas y en Integración del portal de esa tienda, con el filtro de fechas. Las cifras son peticiones, no productos importados.

## Despliegue

```bash
cd ~/public_html/solodiscos.cl
git pull --ff-only origin main
cd app
php artisan migrate --force
php artisan route:clear
php artisan view:clear
php artisan config:clear
php artisan config:cache
```

Migración: `2026_12_08_010000_create_store_discogs_usage`. El ZIP ya está construido en el repositorio; no es necesario compilarlo en cPanel. Después hay que actualizar el plugin en WordPress: actualizar el servidor no cambia por sí solo las instalaciones de las tiendas.

La fuente original no se modifica ni se distribuyen respaldos con credenciales. El módulo reutilizado y sus adaptaciones están documentados en `app/integrations/solodiscos-woocommerce/discogs/README.md`.

## Validación

StoreDiscogsUsageTest prueba autenticación, aislamiento, acumulados idempotentes, fechas UTC y visualización. WooDiscogsModuleTest ejecuta un contrato WordPress aislado, sin red ni tiendas reales: arranque independiente, transporte directo, token en cabecera, caché, errores, pausa 429, conteo, reporte y reintentos, Spotify, permisos y la importación original sin alterar precio/stock. Se mantiene la regresión de StoreIntegrationTest. Las credenciales y la entrega real deben comprobarse en una tienda de prueba; aquí no se utilizan secretos ni llamadas reales autenticadas.
