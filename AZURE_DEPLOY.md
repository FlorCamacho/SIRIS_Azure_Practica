# Despliegue en Azure App Service

Esta copia del proyecto SIRIS está preparada para ejecutarse en **Azure App Service (Linux, PHP 8.3)** con **Azure Database for MySQL**. El código original de `C:\sirisdev` no se modificó.

## Cambios realizados en esta copia

- `config/database.php` usa MySQL por defecto y lee las variables `AZURE_MYSQL_HOST`, `AZURE_MYSQL_PORT`, `AZURE_MYSQL_DBNAME`, `AZURE_MYSQL_DBUSERNAME`, `AZURE_MYSQL_PASSWORD` (con `DB_*` como respaldo local).
- `azure.yaml` agregado (configuración de `azd`, plantilla `php-app-service-mysql-redis`).
- `default` (configuración de Nginx) para que el sitio arranque desde `/public`.
- `.htaccess` raíz para despliegues sobre Apache.
- Correcciones de compatibilidad MySQL en migraciones:
  - `instituciones.id` ahora es `bigint unsigned` (coincide con las FKs hijas).
  - `users.institucion_id` ahora es `bigint unsigned`.
  - `periodos.ejercicio` ahora es `smallint unsigned` (antes `tinyint`, que no admite años como 2026).
  - `ente_publico_s3` ahora es `smallint unsigned` en `instituciones`, `servidores_publicos`, `personas_fisicas` y `personas_morales`.
  - `user_opcion::down()` corregido (faltaba `Schema::table`).
- `PlazoInformeController` usa `CAST(anio_aplicacion AS UNSIGNED)`, válido en MySQL.
- `bootstrap/app.php` confía en el proxy de App Service (`X-Forwarded-*`) para generar URLs `https`.
- `public/build` ya está compilado e incluido (se extrajo de `build.zip`) y se excluyó de `.gitignore` para que viaje con el despliegue.
- `.env.example` actualizado con los valores de Azure/MySQL.

## 1. Crear la instancia de MySQL

1. En Azure Portal, crea **Azure Database for MySQL Flexible Server**.
2. Crea la base de datos (por ejemplo `siris`).
3. En **Networking**, permite el acceso desde App Service. Lo más simple para pruebas es habilitar *Allow public access* y la opción *Allow Azure services*, o usar integración de VNet.
4. Guarda el host (`*.mysql.database.azure.com`), puerto, usuario administrador y contraseña.

## 2. Crear el App Service

1. **Create** → **Web App**.
2. **Publish**: Code.
3. **Runtime stack**: PHP 8.3 (Linux).
4. **Operating System**: Linux.
5. Plan B1 o superior.

## 3. Configurar el sitio (portal)

En **Settings → Configuration → General settings**:

- **Startup Command**:
  ```sh
  cp /home/site/wwwroot/default /etc/nginx/sites-available/default && service nginx reload
  ```

En **Settings → Environment variables** agrega:

| Variable | Valor |
| --- | --- |
| `APP_NAME` | `SIRIS` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | salida de `php artisan key:generate --show` |
| `APP_URL` | `https://<tu-app>.azurewebsites.net` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `error` |
| `DB_CONNECTION` | `mysql` |
| `AZURE_MYSQL_HOST` | host de MySQL |
| `AZURE_MYSQL_PORT` | `3306` |
| `AZURE_MYSQL_DBNAME` | nombre de la base |
| `AZURE_MYSQL_DBUSERNAME` | usuario de MySQL |
| `AZURE_MYSQL_PASSWORD` | contraseña de MySQL |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
| `SESSION_DRIVER` | `database` |
| `CACHE_STORE` | `database` (o `redis` si creas Azure Cache for Redis) |
| `QUEUE_CONNECTION` | `database` |
| `APP_SIRIS_ADMIN_USER_NAME` | usuario administrador |
| `APP_SIRIS_ADMIN_USER_EMAIL` | correo del administrador |
| `APP_SIRIS_ADMIN_USER_PASSWORD` | contraseña inicial del administrador |
| `APP_API3SLI_*` | credenciales de la API S3 |

> Si usas **Service Connector** hacia MySQL, App Service crea automáticamente `AZURE_MYSQL_*`. En ese caso no las agregues a mano.

`APP_KEY` debe generarse una sola vez y conservarse; si cambia, se invalidan las sesiones y los datos cifrados.

## 4. Desplegar el código

Opciones válidas:

- **Deployment Center (GitHub)**: conecta el repositorio y la rama. El despliegue sube `vendor/` y `public/build/` tal como están en este directorio. Si prefieres compilar en CI, ejecuta `npm ci && npm run build` en el workflow.
- **Zip deploy** con Azure CLI:
  ```powershell
  Compress-Archive -Path * -DestinationPath app.zip -Force
  az webapp deploy --resource-group <rg> --name <app> --src-path app.zip --type zip
  ```
- **Kudu / Advanced Tools**: arrastra el contenido a `/home/site/wwwroot`.

El archivo `azure.yaml` es para `azd`. Para usar `azd up` necesitas además la carpeta `infra/` (Bicep) de la plantilla `php-app-service-mysql-redis`; este proyecto no la incluye.

## 5. Migrar y sembrar la base

Por SSH (**Development Tools → SSH**) o desde la consola de Kudu:

```sh
cd /home/site/wwwroot
php artisan migrate --force
php artisan db:seed --force   # solo la primera vez
```

Verifica que la conexión use MySQL y que las 36 migraciones terminen sin error.

## 6. Verificación local realizada

Las migraciones y los seeders se probaron contra un servidor MySQL/MariaDB real, y el flujo de login (`GET /login` → `POST /login` → `/admin/panel`) respondió `200`, con sesiones en base de datos y assets de Vite cargados.

## Notas

- `public/build` está incluido. Si modificas CSS/JS, ejecuta `npm ci && npm run build` y vuelve a desplegar.
- No subas `.env` al repositorio; usa las variables de App Service.
- Si usas Redis para caché/sesiones, instala la extensión `redis` (ya viene en App Service) y ajusta `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`.
- Dompdf requiere `gd`; App Service PHP lo incluye por defecto. Verifica con `php -m` por SSH si generas PDFs.
