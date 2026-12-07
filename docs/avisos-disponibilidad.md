# Historial y avisos de disponibilidad

Actualización: el envío ahora es manual desde **De Regreso**. La programación de envíos descrita más abajo fue retirada; consultar [de-regreso.md](de-regreso.md) para el flujo vigente.

Las fichas de álbum y formato sin ofertas vigentes muestran filas horizontales: tienda, último precio y última vez disponible. Solo se muestran observaciones con stock conocido o la última comprobación positiva anterior a un agotamiento, y las ofertas vencidas aún marcadas con stock. Una tienda aporta como máximo una fila, la más reciente con precio y moneda conocidos. No se usa la fecha de agotamiento como fecha de venta. Se conservan exclusiones, tiendas activas y reglas de visibilidad del catálogo; no se exponen ofertas ocultas por cuotas. Los precios históricos se identifican expresamente y no generan enlaces de compra ni datos estructurados de oferta vigente. Los filtros sin resultados conservan su enlace a la ficha sin filtros.

«Avísame cuando vuelva» abre un formulario con correo, consentimiento y campo trampa. La confirmación llega por SMTP y requiere un enlace firmado de 48 horas y confirmación mediante POST con CSRF. Un escáner de enlaces que hace GET no activa ni cancela solicitudes. La dirección se almacena cifrada y con hash de deduplicación por álbum/formato. No se incorpora a la lista de novedades.

`availability:send` revisa cada cinco minutos las solicitudes confirmadas, sin cancelar ni notificar. Solo envía cuando `Offer::available()` encuentra una oferta pública vigente del mismo álbum y formato. Una alerta se notifica una vez; puede activarse de nuevo con confirmación. Las fallas de envío conservan el aviso para reintentar. Los enlaces de baja están firmados y solicitan confirmación. La entrega de SMTP y la escritura en base de datos no son una transacción distribuida: un corte después del envío y antes de marcarlo puede ocasionar un reintento. Los bloqueos de caché evitan ejecuciones simultáneas.

El mismo proceso elimina solicitudes sin confirmar después de siete días y canceladas o notificadas tras treinta días. Requiere SMTP habilitado en Administración → Correo SMTP y el cron existente que ejecuta `php artisan schedule:run` cada minuto. Sin SMTP, el proceso conserva los avisos y el formulario informa el fallo de envío sin afirmar que quedó activado.

## Despliegue

```bash
cd ~/public_html/solodiscos.cl
git pull --ff-only origin main
cd app
php artisan migrate --force
php artisan view:clear
php artisan config:clear
php artisan config:cache
php artisan schedule:list
```

La nueva migración es `2026_12_07_180000_create_availability_alerts`. No borra productos, precios ni historial existente. Para ejecutar la revisión inmediatamente: `php artisan availability:send` (envía correos reales a solicitudes confirmadas si hay stock).

Pruebas: AvailabilityAlertsTest comprueba evidencia histórica, permisos de tienda, consentimiento, formato, confirmación, baja, cifrado, SMTP fallido y envío único. AlbumUrlsTest, PublicPoliciesTest y SeoTest verifican compatibilidad con fichas sin stock, filtros y SEO. Se revisó el diseño en 1280 y 390 píxeles.
