# De Regreso: envío manual

Esta modalidad reemplaza la programación de envíos descrita en `avisos-disponibilidad.md`. No se programa `availability:send`. La confirmación del correo solicitada por el visitante se envía inmediatamente; los recordatorios de disponibilidad solo salen mediante una acción manual del administrador o ejecución explícita del comando.

Administración → De Regreso tiene dos pestañas:

- Con recordatorios pendientes: solo álbumes/formato con ofertas públicas vigentes y al menos un correo confirmado, sin cancelar ni notificar.
- Todos los regresos: incluye las reposiciones registradas de agotado a disponible sin correos y discos disponibles con avisos asociados. Los totales registrados incluyen avisos enviados y sin confirmar; se distingue el número de pendientes confirmados.

Los regresos históricos corresponden a cambios observados en alguna tienda; no certifican que antes estuvieran agotados en todas las tiendas del país. Se respetan la frescura, las tiendas activas, las exclusiones y las cuotas de visibilidad. El listado agrupa por álbum y formato. No se reconstruyen reposiciones que nunca se registraron.

«Revisar y enviar» muestra las tiendas actuales y los correos pendientes. No envía nada al abrirlo. El botón POST envía hasta 20 avisos por operación y comprueba nuevamente disponibilidad, confirmación, bajas y envíos anteriores. Los fallos quedan pendientes para reintentar. Los bloqueos de caché impiden procesar simultáneamente una misma solicitud. SMTP sigue siendo necesario.

El formulario público tiene una casilla independiente, opcional y desmarcada: «También quiero suscribirme a noticias y novedades de SoloDiscos». El consentimiento se registra con fecha, pero el alta en NewsletterSubscriber solo ocurre después de confirmar el correo mediante el enlace firmado y POST. No marcarla no altera suscripciones previas. Una vez procesado ese consentimiento, reutilizar el enlace no reactiva una baja posterior. La cancelación del aviso y la baja de novedades son independientes.

Al abrir el listado o ejecutar manualmente el comando se eliminan solicitudes sin confirmar de más de siete días y canceladas/notificadas de más de treinta días. No se agregan tareas cron para esta sección.

## Actualización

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

Nueva migración: `2026_12_07_190000_add_newsletter_consent_to_availability_alerts`, que conserva las solicitudes existentes. Si se añadió un cron directo para `availability:send`, retirarlo. Los demás trabajos del sitio pueden mantener su programación habitual.

Pruebas: BackInStockTest, AvailabilityAlertsTest, AlbumUrlsTest y PublicPoliciesTest. Verifican autenticación administrativa, navegación, pestañas, ausencia de envío al abrir, envío manual limitado al álbum/formato seleccionado, stock que desaparece, bajas, duplicados, consentimiento opcional y separación de los límites de solicitudes.
