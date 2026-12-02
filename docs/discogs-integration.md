# Discogs: identificación automática del catálogo

## Alcance

Administración → **Integraciones** (`/admin/integraciones`) permite configurar Discogs, probar la conexión, iniciar la revisión de todo el catálogo con objetivo de 30 días o seleccionar hasta 100 publicaciones. La identificación es automática: los casos ambiguos no requieren aprobación para que el recorrido continúe. No se fuerza una asociación para completar una cuota.

El token se guarda cifrado con la clave Laravel del servidor, no se devuelve en HTML/JSON ni se incluye en Git o en la app. Esta implementación **no modifica `.env`**. Se entrega desactivada, sin token y sin llamadas reales a Discogs. No se han identificado productos reales del catálogo durante el desarrollo.

## Configuración

### Publicaciones → Revisión Discogs

La configuración de credenciales sigue en **Integraciones**. El trabajo diario está en `/admin/publicaciones/revision-discogs`, con **Uno por uno**, **Analizar por artista**, **Pendientes manuales** y **Registro de ejecuciones**. Dentro de Publicaciones aparecen los accesos **Listado de publicaciones** y **Revisión Discogs**. La ficha individual conserva la búsqueda, selección y comparación visual, y añade acceso al siguiente pendiente.

**Analizar por artista** recibe un nombre y un criterio visual: solo parecido alto, o incluir parecido bajo para revisión manual. Crea una instantánea SQL de los productos cuyo título o artista contenga literalmente ese texto, en todas las tiendas, con formato CD/vinilo y sin una identificación ya confirmada o revertida. Los `%`, `_` y `!` se tratan como caracteres de la búsqueda, no como comodines del administrador. Puede volver a intentar resultados ambiguos, sin coincidencias o con error cuando el administrador inicia expresamente otro lote. No reabre confirmaciones anteriores.

El lote avanza desde el navegador sin cron; mantener la página abierta, o guardar su enlace para continuar después. Se puede pausar, continuar o finalizar. El cron no toma estos lotes de navegador. Se admite un lote de artista activo o pausado a la vez; las selecciones generales y los productos nuevos mantienen su propio recorrido. Se respetan el bloqueo compartido, las pausas de Discogs y hasta cinco reintentos por errores temporales.

Por producto se buscan hasta cinco candidatos con el formato de la tienda, se compara la portada por etapas y solo se consultan los detalles que alcancen el criterio elegido. Un parecido bajo nunca se confirma automáticamente, aunque se incluya en la revisión. El artista indicado ayuda a buscar y a recuperar una separación errónea entre artista/álbum cuando el título completo coincide; no permite sustituir un intérprete distinto por el nombre escrito. Se exige una única coincidencia suficiente de artista, título, formato y parecido visual alto, sin contradicciones explícitas de edición. Cero o varias coincidencias, falta de imagen, cambios de origen y errores quedan en revisión manual.

La referencia elegida se guarda con sus datos. Solo se confirma una edición exacta si la búsqueda tiene un resultado único, hay identificador coincidente y no hay conflictos de edición. Si se identifica el álbum pero la versión exacta queda pendiente, se marca `manual_review_required` y continúa visible en **Pendientes manuales**; la selección individual posterior resuelve esa marca. La clasificación manual de la tienda se conserva.

**Registro de ejecuciones** incluye lotes por artista, nuevas importaciones, recorridos generales y selecciones individuales. Cada producto conserva una copia del resultado de esa ejecución, motivo, referencia y puntuación visual; una revisión posterior no reescribe el resultado histórico. Las ejecuciones anteriores a esta actualización no disponen de esa copia detallada.

### Productos nuevos de las tiendas

Después de configurar el token, las nuevas publicaciones CD/vinilo que crea `CatalogImporter` entran en un lote `incoming`, por página importada. La extracción no consulta Discogs ni descarga portadas para este análisis. Las actualizaciones repetidas del mismo producto no duplican la tarea. Si se interrumpe una página después de guardar algunos productos, se intenta conservar también su encolado. Los productos sin formato se pueden revisar al clasificarlos; no se adivina CD/vinilo.

El trabajador existente `discogs:work --seconds=45`, ejecutado por `schedule:run` cada minuto, da prioridad a los productos nuevos y utiliza la misma identificación visual. El criterio de nuevos lotes se actualiza al iniciar un análisis por artista; el valor inicial exige parecido alto. El cron debe estar activo y la integración habilitada para procesarlos. Guardar el token o ejecutar una migración no realiza llamadas externas ni inicia una revisión de todo el catálogo.

1. Actualizar código y ejecutar las migraciones antes de abrir Integraciones.
2. Obtener un token personal en [Discogs → Settings → Developers](https://www.discogs.com/settings/developers) e introducirlo únicamente en el formulario privado.
3. Verificar con Discogs las condiciones/autorización aplicables a SoloDiscos. Sus términos incluyen restricciones comerciales, de tráfico hacia terceros, almacenamiento, actualización y atribución. La casilla administrativa registra la confirmación del responsable; no obtiene una licencia ni determina que el uso está autorizado. No activar hasta resolverlo.
4. Guardar y pulsar **Probar conexión**. Solo la prueba usa `/oauth/identity`; no guarda datos del usuario Discogs.
5. Comenzar con una selección pequeña para revisar las decisiones y, después, iniciar el catálogo completo.

Fuentes oficiales: [API](https://www.discogs.com/developers/), [condiciones de la API](https://support.discogs.com/hc/en-us/articles/360009334593-API-Terms-of-Use), [Master Release](https://support.discogs.com/hc/en-us/articles/360005055493-Database-Guidelines-16-Master-Release).

## Ejecución y pausas

```sh
cd ~/public_html/solodiscos.cl
git pull --ff-only origin main
cd app
php artisan migrate --force
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan queue:restart
```

### Análisis directo sin cron

En el listado, seleccionar hasta 100 publicaciones pendientes y pulsar **Procesar selección ahora**. Ese lote utiliza la identificación automática desde el navegador, sin Terminal ni cron, aunque el recorrido general esté pausado.

En la ficha individual, **Analizar este disco ahora** busca hasta cinco candidatos y los muestra dentro de **Resultado automático**, sin crear un recorrido ni asociar la publicación automáticamente. Primero utiliza el código de barras válido; si falta, utiliza artista y título. Si no encuentra candidatos, prueba el texto completo de la publicación sin imponer la división entre artista/álbum. Como última variante, permite quitar un sufijo romano final de cuatro o más letras (`MCMLXXII`, por ejemplo); no modifica el título guardado ni elimina números de volúmenes como `II` o `III`. Las variantes se deduplican y se limitan a cuatro búsquedas, una por petición, con las pausas habituales. Cada búsqueda añade el formato de la tienda (`CD` o `Vinyl`); una publicación sin formato debe clasificarse antes de usar esta revisión manual. Los SKU internos y referencias de catálogo no sustituyen al código de barras en esta búsqueda. El recorrido automático comparte estas variantes, conservando los criterios estrictos de confirmación: una búsqueda general no basta para corregir una identidad dudosa.

La portada de cada candidato y la imagen de origen en **Datos de la tienda** pueden ampliarse en un modal. Las tarjetas muestran formato, género, estilo y códigos de barras válidos disponibles en el resumen de Discogs. No muestran sellos ni referencias de catálogo como si fueran códigos de barras. Si falta un dato, se indica expresamente; no se realizan cinco llamadas de detalle para rellenar las tarjetas. Los sellos y referencias siguen guardándose para contrastar la edición.

**Seleccionar este disco** consulta el detalle de ese candidato, vuelve a comprobar el formato y guarda la asociación elegida con el administrador y fecha. No acepta IDs ajenos a los cinco candidatos ni una publicación cuya identidad haya cambiado desde la búsqueda. Una búsqueda no modifica resultados anteriores. La asociación se puede revertir; precio, stock, formato y portada de la tienda se conservan. La elección de una referencia no demuestra por sí sola la edición exacta: esta sigue sin confirmar cuando falta evidencia de identificadores y exclusividad.

### Clasificación visual conservadora

La ficha individual compara automáticamente la portada de la tienda con los candidatos recibidos al buscar. **Comparar y filtrar portadas** se puede desactivar. El filtro inicial muestra solo **Parecido alto**; se puede incluir **Parecido bajo · revisar**, o activar **Mostrar también los descartados** para ver **Sin coincidencia visual**. Los fallos se indican como **Sin comparación disponible** y se mantienen visibles, sin calificarlos como coincidencia ni como rechazo. Cambiar el criterio no vuelve a consultar Discogs ni a descargar imágenes. Solo se evalúan los cinco candidatos recibidos, sin buscar otras páginas para reemplazar los ocultos.

El algoritmo `discogs-phash-color-v2` combina la distancia pHash existente con la intersección de un histograma RGB de 64 bins, obtenido sobre una muestra de 32 × 32 píxeles. Parecido alto requiere distancia ≤ 8 e intersección ≥ 0,75. Parecido bajo requiere distancia ≤ 18 e intersección ≥ 0,55, o distancia ≤ 26 e intersección ≥ 0,85; el resto se etiqueta sin coincidencia. Son bandas heurísticas conservadoras probadas con imágenes controladas, no probabilidades calibradas sobre todo el catálogo. Las diferencias de recorte, fundas o etiquetas pueden requerir revisión humana. Ninguna etiqueta confirma por sí sola un álbum o una edición.

Se elimina la fórmula anterior `100 × (1 − distancia / 64)` de la respuesta y de la interfaz, porque una imagen distinta podía aparecer con valores cercanos al 50%. Las huellas y comparaciones anteriores se invalidan por versión; los porcentajes históricos se conservan en su registro técnico, pero no se muestran como categorías actuales. La preferencia numérica antigua del navegador se ignora. Para clientes antiguos se sigue aceptando `cover_min` como compatibilidad (≥80: alto; menor: incluir bajo), sin autorizar asociaciones automáticas de parecido bajo. Los nuevos formularios envían `cover_level`.

Cada petición de comparación obtiene como máximo una imagen, con límite de 5 MB, 15 segundos, conexión de 5 segundos y validación de dimensiones/GD. Se bloquean direcciones privadas, se fija la resolución DNS y no se siguen redirecciones. Las huellas se guardan en caché seis horas, los fallos quince minutos; no se escriben imágenes en disco. La selección sigue siendo explícita mediante el botón de cada candidato.

Mantener la pantalla abierta mientras avanza. Cada petición ejecuta una etapa corta y guarda el progreso; se respetan el ritmo global de Discogs y las esperas por errores. Se puede **Pausar** y **Continuar esta selección**. Si se recarga la pantalla, no se reanuda sin pulsar Continuar. El enlace con `#discogs-direct-ID` permite volver a la selección guardada. Cerrar la pantalla detiene nuevas consultas; una petición ya iniciada puede terminar. Los resultados procesados quedan excluidos de nuevas selecciones.

El análisis directo comparte el bloqueo con el trabajador programado: no ejecuta ambos a la vez ni vacía el recorrido general. El cron no procesa selecciones creadas para el navegador. Esta opción requiere JavaScript y la integración activa. No requiere migraciones adicionales a las de la integración inicial.

### Recorrido automático del catálogo

El recorrido general requiere cron cada minuto, como el scheduler de Laravel existente. En cPanel, programar cada minuto **una sola** tarea con el siguiente comando, si no existe ya:

```sh
cd /home/k0s9ax2wijab/public_html/solodiscos.cl/app && /usr/local/bin/php artisan schedule:run >> storage/logs/scheduler.log 2>&1
```

El scheduler ejecuta `discogs:work --seconds=45`. También se puede ejecutar manualmente un ciclo:

```sh
cd ~/public_html/solodiscos.cl/app
/usr/local/bin/php artisan discogs:work --seconds=45
```

Es un proceso independiente de `queue:drain`: no espera detrás de extracciones de tiendas. El bloqueo del sistema operativo evita dos procesos Discogs simultáneos. El presupuesto se comprueba entre etapas: una solicitud HTTP activa puede terminar después de los 45 segundos. Cada llamada tiene límite de conexión de 8 segundos y de respuesta de 20.

El inicio crea una instantánea de los IDs aptos mediante INSERT SELECT, sin cargar 110.000 modelos en memoria. La cuota de publicaciones se reparte a lo largo de los 30 días; las selecciones manuales no tienen esa espera, pero sí el límite global de llamadas. Se guarda el resultado de cada búsqueda y detalle antes de continuar, por lo que una interrupción no reinicia el recorrido. Las pausas manuales desplazan la planificación al reanudar.

Se incluyen publicaciones de CD, vinilo y formato pendiente que no estén excluidas como productos no musicales. Un formato pendiente sigue pendiente aunque se identifique el álbum: no se sustituye por el formato de Discogs.

El objetivo de 30 días no es un plazo garantizado: una publicación puede requerir una búsqueda y hasta cinco consultas de detalle. Influyen la reutilización de identificaciones, las pausas de la API, los errores y el cron. **Seleccionar 100 publicaciones no hace 100 peticiones simultáneas.**

## Criterios de identificación

- Primero se reutiliza una identificación local confirmada cuando coinciden identificadores válidos, artista, álbum y formato. Se equivalen UPC/EAN mediante GTIN normalizado, sin tratar cualquier SKU como identificador mundial.
- Se busca por código de barras válido o artista/título, filtrando por el formato de la tienda cuando se conoce. Si no hay resultados por código, se intenta artista y álbum con el mismo formato. Los SKU internos como `SHOP-123` no se envían como códigos de barras. La referencia de catálogo se conserva para contrastar el detalle.
- Se contrastan artista y título; números de volúmenes/partes diferentes no se consideran la misma obra. La similitud es una regla de texto, no una probabilidad estadística.
- Un código de barras compartido por varios países/prensados no confirma la edición exacta. Si los candidatos contrastados corresponden a una misma obra/master, se puede confirmar artista/álbum y dejar la edición pendiente.
- Una edición exacta requiere un candidato único, un identificador coincidente y ausencia de contradicciones de formato o datos explícitos de edición. Los datos ausentes no se inventan. Referencias, sello, año y país solo se comparan cuando están identificados explícitamente como datos de la edición.
- Si hay más de cinco candidatos, se registra como ambiguo y el recorrido sigue. Se guardan hasta cinco resúmenes de la búsqueda con título, formato, año, país, sello y referencia disponibles, junto con el total encontrado. Se muestran como resultados sin contrastar, no como ediciones confirmadas. No se gastan llamadas adicionales en consultar cada detalle. Para resultados antiguos que no guardaron candidatos, **Mostrar candidatos encontrados** permite recuperarlos con una búsqueda desde la ficha, sin cron, respetando la pausa global y conservando la identidad anterior. No reabre el recorrido ni vuelve a procesar otros discos.
- Los casos sin coincidencia conservan la identidad local obtenida por la normalización existente. No se crean artistas/álbumes atribuidos a Discogs sin evidencia suficiente.

## Datos y protección de origen

Se crean artistas centrales con ID de Discogs y alias, álbumes/obras, artistas participantes, ediciones y sus referencias. Se guardan género, estilo, formato de referencia, cantidad de discos, año de edición, país, sellos, códigos y características cuando la fuente los proporciona. El año original del álbum queda vacío si no se ha confirmado; no se deduce del año de una reedición.

**El formato de la tienda siempre prevalece.** Discogs no cambia precio, stock, condición, título original, descripción, URL ni portadas de origen. Cantidad de discos significa los soportes de un producto (2 LP, 2 CD), no sus unidades de stock. Las discrepancias quedan en la evidencia. Cuando la identidad es fiable se reasigna la publicación a un álbum público normalizado; las clasificaciones manuales protegidas no se sobrescriben.

Las extracciones posteriores conservan la asociación. Si cambia título, formato o identificadores de origen, se marca `changed`, sin una nueva consulta externa automática ni una asociación antigua impuesta. Las URL antiguas de álbumes reasignados redirigen solamente cuando hay un destino confirmado, no ambiguo y actualmente público. No se borran los álbumes anteriores ni los historiales.

La ficha administrativa permite ver el resultado y revertir la asociación. La reversión no borra el historial ni provoca un reprocesamiento automático. Los registros completados, ambiguos, sin coincidencia, revertidos o con error final quedan fuera de nuevos recorridos. Los errores temporales permiten cinco intentos con espera creciente, hasta una hora. Un 429/5xx pausa el proceso; un 401/403 desactiva la integración.

## Recursos y procedencia

Ritmo inicial: 15 solicitudes/minuto, configurable entre 1 y 30, siempre limitado adicionalmente por las cabeceras de Discogs. Se comparte entre procesos y pruebas de conexión, con reserva atómica en base de datos. Respuestas públicas de identificación en caché por hasta seis horas; no se consultan precios de Marketplace ni se conservan datos de usuarios. Para la revisión manual se guardan temporalmente enlaces a portadas de `https://i.discogs.com` (hasta seis horas) y el navegador las muestra directamente, con atribución. La comparación obtiene imágenes temporalmente en memoria para calcular huellas; no conserva archivos ni reemplaza portadas de tiendas. Las URL de imágenes no se incorporan al registro permanente de identificación. Los metadatos normalizados y asociaciones se conservan como resultado del análisis conforme al uso autorizado; esto debe incluirse al confirmar las condiciones con Discogs.

Se añade procedencia en las fichas normalizadas y en tarjetas de catálogo. Las referencias de obras/ediciones enlazan directamente a Discogs. La API móvil incluye `identity_source_url` para que sus consumidores puedan mostrar la misma atribución.

El detalle de las búsquedas/candidatos incompletos es privado y se elimina de la tarea al finalizarla. El resultado final conserva los IDs y evidencias, además de la identidad anterior para reversión. No se transmite información de compradores ni pedidos; las consultas se construyen con datos públicos del disco.

## Tablas y migraciones

`2026_12_03_000000_create_catalog_identity_and_integrations` crea configuración, artistas, alias, álbumes, artistas de álbumes, ediciones, identificaciones, recorridos y tareas. Añade `offers.catalog_identity_id` para que una importación sin identificación no necesite consultar la tabla de asociaciones.

`2026_12_03_000100_add_identity_attribution_to_albums` añade `albums.identity_source_url`. Ninguna migración consulta Discogs ni inicia una normalización masiva.

`2026_12_03_000200_strip_discogs_artist_asterisks` limpia los asteriscos de nombres y alias existentes de Discogs y de artistas en álbumes con procedencia Discogs. Deduplica los alias que pasan a tener la misma clave; conserva slugs y claves de álbumes. No modifica títulos originales de tiendas ni consulta la API. Los nuevos nombres y alias se limpian antes de guardarse.

`2026_12_03_000300_add_discogs_review_runs` añade opciones a los lotes y el resultado/fecha de finalización a sus productos. No consulta la API ni crea lotes de análisis al migrar.
