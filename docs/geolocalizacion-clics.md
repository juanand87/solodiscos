# Ubicación aproximada de clics

Administración y portal muestran ciudad, región y país cuando la IP tiene cobertura en DB-IP City Lite. Se prefieren los nombres en español y se usa inglés como alternativa. La estimación corresponde a la red de salida, no a una dirección particular. Una ubicación sin cobertura muestra «No disponible»; una respuesta parcial conserva los campos conocidos.

Las consultas se hacen dentro del servidor con `maxmind-db/reader`, sin peticiones externas por IP, coordenadas, GPS ni permisos del navegador. Los campos se guardan en `outbound_clicks` y se eliminan con el clic al vencer sus 30 días. El portal conserva el aislamiento por tienda y no carga la IP completa. Una base ausente o dañada no impide capturar el clic; los registros pendientes se completan posteriormente.

## Actualización del servidor

Desde la carpeta del repositorio:

```bash
git pull --ff-only origin main
cd app
composer install --no-dev --optimize-autoloader
php artisan config:clear
php artisan migrate --force
php artisan geoip:update
php artisan view:clear
php artisan config:cache
```

La migración agrega campos nullable y conserva todos los clics. `geoip:update` descarga la versión mensual por HTTPS, la descomprime por streaming, valida el formato MMDB y sustituye la base solo cuando es válida. Utiliza la publicación anterior si la actual devuelve 404. La base de noviembre de 2026 ocupa aproximadamente 121 MB; reservar espacio adicional para la descarga y el archivo temporal. La ubicación privada es `app/storage/app/private/geoip/dbip-city-lite.mmdb`, excluida de Git. No necesita clave ni cuenta del proveedor. Si Composer no está en PATH, utilizar el ejecutable Composer instalado en el alojamiento.

Al terminar, el comando ejecuta `clicks:locate` para completar los clics existentes con IP descifrable y antigüedad menor de 30 días, sin crear visitas nuevas. También puede ejecutarse por separado. Los clics nuevos consultan directamente la base local. El programador existente actualiza la base el día 3 de cada mes a las 03:30 y revisa registros pendientes cada hora. Mantener activo el cron de `php artisan schedule:run`.

## Fuente y pruebas

Datos de [DB-IP City Lite](https://db-ip.com/db/download/ip-to-city-lite), licencia CC BY 4.0. Las pantallas incluyen atribución a DB-IP. La base gratuita tiene cobertura y precisión limitadas. Las consultas locales usan el [lector PHP de MaxMind](https://github.com/maxmind/MaxMind-DB-Reader-php), licencia Apache 2.0.

`ClickGeolocationTest` verifica IPv4/IPv6 con una base sintética, exclusión de IP privadas, ausencia de coordenadas y solicitudes externas, aislamiento del portal, captura sin base, conservación de registros históricos y actualización fallida sin pérdida de la versión anterior. Se ejecuta junto a ClickDetailsTest, EngagementTest, StatisticsTest, StorePortalTest y PublicPoliciesTest.
