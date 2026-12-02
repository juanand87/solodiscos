# Discogs: clasificación de artista, género y estilo

## Objetivo actual

El flujo de **Revisión Discogs** identifica y normaliza el artista y obtiene género y estilo de referencias del mismo álbum y formato. No compara portadas, no descarga imágenes en el servidor y no selecciona un álbum ni una edición de Discogs para sustituir los datos de la tienda. Las diferencias de portada, país, año, sello o prensado no bloquean una clasificación de artista válida.

Se conserva el título actual del álbum, título original de la publicación, formato, condición, precio, stock, imagen y enlace de la tienda. La corrección de artista reasocia únicamente esa publicación a un grupo con el artista canónico y el mismo título local. La clave incluye el ID de artista de Discogs para no mezclar homónimos. No modifica en bloque el álbum de publicaciones que aún no se hayan revisado.

## Publicaciones → Revisión Discogs

- **Uno por uno:** buscar referencias en el formato de la tienda y elegir **Usar el artista de esta referencia**. Las portadas pueden ampliarse, pero solo son una referencia visual para el administrador.
- **Analizar por artista:** escribir el nombre y pulsar **Procesar este artista ahora**. No hay porcentajes ni criterios de portada. El lote contiene los productos cuyo título o artista incluya literalmente el texto, en todas las tiendas; `%`, `_` y `!` no se interpretan como comodines.
- **Pendientes manuales:** artistas que no se pudieron confirmar, homónimos con IDs distintos, cambios de origen o errores finales. Una edición desconocida no añade pendientes. Las confirmaciones anteriores que solo tenían la versión pendiente dejan de aparecer en esta cola.
- **Registro de ejecuciones:** conserva origen, fecha, resultado y motivo por publicación, con el artista identificado y su enlace. Una revisión posterior no reescribe el resultado guardado de otra ejecución. Los registros anteriores pueden conservar datos históricos de las reglas antiguas.

El lote por artista avanza desde el navegador sin cron. Mantener la pantalla abierta, o conservar el enlace para continuar después. Se puede pausar, continuar o finalizar. Solo hay un lote de artista activo o pausado a la vez. La casilla «Completar género y estilo en discos ya identificados sin este análisis» incluye los artistas confirmados que todavía no tienen el nuevo análisis. Mantiene su identidad y asociación anterior. Los ya analizados y los revertidos no se repiten; los resultados sin confirmar se pueden volver a intentar al iniciar expresamente otro lote.

## Búsqueda e identificación

1. Se busca por código de barras válido, o por artista y título si falta. Un SKU interno no se considera automáticamente un código de barras.
2. Si no hay resultados, se prueban el título completo y una variante sin un sufijo romano largo como `MCMLXXII`, sin modificar el título guardado.
3. Como última alternativa, se buscan referencias del artista sin exigir un álbum, siempre filtradas por CD o vinilo de la tienda. Las variantes se limitan a cinco, con una consulta por petición y las pausas globales de Discogs.
4. Se consultan los créditos de artista de hasta cinco referencias. El nombre escrito ayuda a recuperar una separación incorrecta entre artista/álbum, pero no sustituye a un intérprete diferente: se sigue contrastando con los datos originales de la tienda.
5. Si las referencias compatibles confirman un solo ID de artista, se guarda ese artista aunque correspondan a versiones o álbumes diferentes. Si los nombres similares pertenecen a IDs distintos, el caso queda manual. Si un resultado inicial no confirma al artista, se intenta la siguiente variante disponible antes de cerrar el caso.

Los artistas se guardan en `catalog_artists`, con ID de Discogs y alias limpios de asteriscos. La identificación registra `artist_only`, nombre e ID del artista y la asociación anterior para revertir. No crea una obra ni una edición de Discogs para este flujo. Las clasificaciones manuales anteriores de formato, condición y título se conservan; la normalización explícita puede corregir el artista y puede revertirse desde la ficha.

Los lotes antiguos de artista o de productos nuevos continúan con esta regla al reanudarse. Las opciones y estados antiguos de comparación de imágenes se ignoran. Los recorridos generales históricos de Integraciones conservan sus reglas de identificación originales y su registro.

## Productos nuevos de tiendas

Después de configurar el token, las publicaciones CD/vinilo nuevas creadas por `CatalogImporter` se encolan por página importada en un lote `incoming`. La extracción no consulta Discogs. Las actualizaciones repetidas de un producto no duplican la tarea. Si se interrumpe la página, se intenta conservar también la cola de los productos ya guardados.

El trabajador existente `discogs:work --seconds=45`, programado por Laravel cada minuto, da prioridad a los productos nuevos y clasifica artista, género y estilo con la misma regla, sin imágenes ni selección de versión. La integración debe estar habilitada y el cron activo. Los productos sin formato CD/vinilo no se clasifican adivinando el formato.

## Configuración y despliegue

La credencial se configura en **Administración → Integraciones**. Se guarda cifrada con la clave de Laravel, no aparece en HTML/JSON, Git ni la app, y este desarrollo no modifica `.env`.

1. Obtener un token personal en [Discogs → Settings → Developers](https://www.discogs.com/settings/developers).
2. Verificar con Discogs las condiciones y autorización aplicables al uso comercial, almacenamiento y atribución de SoloDiscos. La casilla administrativa registra esa confirmación; no obtiene una licencia.
3. Guardar, probar la conexión y activar la integración. La prueba usa `/oauth/identity` y no conserva datos del usuario Discogs.

```sh
cd ~/public_html/solodiscos.cl
git pull --ff-only origin main
cd app
php artisan migrate --force
php artisan route:clear
php artisan view:clear
php artisan queue:restart
```

Este cambio requiere la migración `2026_12_03_000400_add_offer_discogs_taxonomy`. No inicia consultas ni modifica las identificaciones existentes.

Para los productos nuevos, mantener **una sola** tarea de cron cada minuto, si no existe:

```sh
cd /home/k0s9ax2wijab/public_html/solodiscos.cl/app && /usr/local/bin/php artisan schedule:run >> storage/logs/scheduler.log 2>&1
```

Un ciclo también se puede ejecutar manualmente con `/usr/local/bin/php artisan discogs:work --seconds=45`. Es independiente de `queue:drain`. El bloqueo compartido evita consultas simultáneas entre navegador y trabajador. El presupuesto se comprueba entre etapas: una consulta activa puede terminar después del presupuesto del ciclo.

## Recursos y procedencia

Ritmo inicial de 15 consultas/minuto, configurable entre 1 y 30 y limitado adicionalmente por Discogs. Se reserva la siguiente llamada de forma atómica y se reutilizan respuestas públicas en caché por hasta seis horas. Los errores temporales admiten cinco intentos con espera creciente; un 429/5xx genera pausa y un 401/403 desactiva la integración. Los pendientes manuales no se reintentan indefinidamente por el cron.

No se consultan precios de Marketplace ni se transmiten datos de compradores, pedidos o credenciales de tiendas. La búsqueda utiliza datos públicos de productos. Las portadas de Discogs se muestran directamente en el navegador con atribución; no se descargan para comparar ni se reemplazan portadas de origen.

Los registros históricos pueden conservar asociaciones de álbum o edición, puntuaciones visuales y otros datos obtenidos antes de este cambio; no se presentan como resultados nuevos. La comparación visual de Discogs y su endpoint se retiraron. El sistema independiente de revisión de duplicados de portadas del catálogo no se modifica.

Fuentes oficiales: [API de Discogs](https://www.discogs.com/developers/), [condiciones de la API](https://support.discogs.com/hc/en-us/articles/360009334593-API-Terms-of-Use).

## Migraciones existentes

- `2026_12_03_000000_create_catalog_identity_and_integrations`: configuración, artistas, alias, obras, ediciones, identificaciones, lotes y tareas.
- `2026_12_03_000100_add_identity_attribution_to_albums`: procedencia de los datos.
- `2026_12_03_000200_strip_discogs_artist_asterisks`: limpieza de nombres y alias anteriores sin cambiar URL.
- `2026_12_03_000300_add_discogs_review_runs`: opciones e historial por tarea.

Ninguna migración consulta la API ni inicia automáticamente una revisión masiva.

## Género y estilo por publicación

La identificación de artista y la clasificación del álbum son independientes. Se guardan en `offers.discogs_genres`, `discogs_styles`, `discogs_taxonomy_status` y `discogs_taxonomy_checked_at`. La ficha, el listado con filtros y el registro de ejecución muestran estos datos.

Para usar los géneros y estilos de una referencia deben coincidir el ID del artista, el formato de la tienda y el título normalizado del álbum. Se pueden reunir los términos de distintas versiones del mismo álbum; referencias con distintos IDs de obra maestra quedan pendientes. No se copian etiquetas de otro álbum del artista ni se exige una edición exacta. Los títulos originales, precio, stock y formato de la tienda se conservan. Las portadas no intervienen.

Un artista puede quedar confirmado con género/estilo pendientes, parciales o no informados por Discogs. El análisis ya intentado no se repite automáticamente. La selección individual permite consultar otra referencia. Cambiar el título, álbum, formato o identificadores de origen invalida estos datos; actualizar precio o stock los conserva.

Para completar los registros del criterio anterior, finalizar el recorrido pausado (conserva sus resultados), iniciar el mismo artista con la casilla de completar identificados marcada y mantener abierta la pantalla. Reanudar el recorrido antiguo solo procesa sus tareas restantes. El nuevo recorrido conserva la identificación y el historial anterior, y utiliza la caché y las pausas compartidas de la API.
