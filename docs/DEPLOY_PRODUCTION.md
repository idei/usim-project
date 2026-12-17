# Despliegue en Producción con Docker + MariaDB 11.8 + Nginx

Guía para desplegar cualquier proyecto creado con **USIM Project** en un VPS Linux (Debian/Ubuntu) usando Docker Compose (PHP 8.5 + Laravel Octane/RoadRunner + MariaDB 11.8 + Redis 7) detrás del Nginx del servidor.

> **Nota sobre la carpeta `deploy/`:** A diferencia de `scripts/` (que solo se usa durante `composer create-project` y luego se elimina), todo el kit de producción vive en `deploy/` y en la raíz (`Dockerfile`, `compose.prod.yaml`, `.env.production.example`) para permanecer siempre disponible en tu proyecto.

---

## Arquitectura

- **Host VPS:**
  - **Nginx + Certbot (HTTPS)** escuchando en puertos `80`/`443` y haciendo reverse proxy hacia `http://127.0.0.1:8000` (o el `APP_PORT` que elijas si corres varias apps en el mismo VPS).
  - **Docker Engine + Docker Compose plugin**.
- **Stack Docker (`compose.prod.yaml`):**
  - `app`: PHP 8.5 + OPcache (CLI + JIT) + Laravel Octane (RoadRunner) expuesto solo en `127.0.0.1:${APP_PORT:-8000}` (y compatible con `$PORT` dinámico en Cloud Run).
  - `worker`: Cola de trabajos (`php artisan queue:work`).
  - `scheduler`: Tareas programadas (`php artisan schedule:work`, incluye la limpieza horaria de subidas temporales de USIM).
  - `reverb` *(opcional, perfil `broadcasting`)*: Servidor WebSocket de Laravel Reverb expuesto en `127.0.0.1:${REVERB_HOST_PORT:-8080}` cuando `USIM_BROADCASTING_ENABLED=true`.
  - `mariadb`: MariaDB `11.8` (`utf8mb4_unicode_ci`) con volumen persistente `mariadb_data`.
  - `redis`: Redis `7-alpine` para caché de estado USIM, sesiones y colas.

---

## 1. Preparación inicial del VPS (una sola vez)

### 1.1 Instalar Docker Engine y Compose (Debian / Ubuntu)

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl gnupg

sudo install -m 0755 -d /etc/apt/keyrings
# Cambia "debian" por "ubuntu" en la URL si tu VPS usa Ubuntu
curl -fsSL https://download.docker.com/linux/debian/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
sudo chmod a+r /etc/apt/keyrings/docker.gpg

echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/debian \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | \
  sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

# Permitir que tu usuario SSH ejecute docker sin sudo (reabrir sesión SSH luego)
sudo usermod -aG docker "$USER"
```

*(Opcional para ahorrar RAM)*: Si en ese VPS había una instalación previa de PHP-FPM o MariaDB que ya no utilizan otros sitios, puedes detenerla:

```bash
sudo systemctl disable --now mariadb php8.4-fpm
```

### 1.2 Clonar tu proyecto en el VPS y crear `.env`

```bash
sudo mkdir -p /var/www/mi-app
sudo chown "$USER:$USER" /var/www/mi-app
git clone https://github.com/tu-org/tu-proyecto.git /var/www/mi-app
cd /var/www/mi-app

cp .env.production.example .env
```

Antes de editar `.env`, ten en cuenta:
- **No necesitas instalar PHP, Composer ni MariaDB en el host** para completar el `.env`.
- **MariaDB y el usuario `root` de la app se crean automáticamente** en el primer arranque:
  - En el primer inicio con el volumen vacío, `mariadb:11.8` crea la base de datos `DB_DATABASE`, el usuario `DB_USERNAME` y las contraseñas `DB_PASSWORD` / `DB_ROOT_PASSWORD` que definas en `.env`.
  - Durante el deploy, `php artisan usim:sync` crea o actualiza el usuario administrador (`root`) en MariaDB leyendo `ROOT_FIRST_NAME`, `ROOT_LAST_NAME`, `ROOT_EMAIL` y `ROOT_PASSWORD` de `.env` (asegúrate de poner un email válido y cambiar `ROOT_PASSWORD`).
- Puedes generar claves seguras directamente en el VPS con `openssl`:

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)"
echo "DB_PASSWORD=$(openssl rand -hex 20)"
echo "DB_ROOT_PASSWORD=$(openssl rand -hex 20)"
echo "FRONT_STORE_KEY=usim-prod-$(openssl rand -hex 12)"
```

Edita `.env` (`nano .env`) y revisa:
- `COMPOSE_PROJECT_NAME`, `USIM_IMAGE`, `APP_PORT` (únicos si alojas más de una app en el mismo VPS).
- `APP_URL`, `SESSION_DOMAIN`.
- `DB_*` y `ROOT_*`.
- **Correo SMTP (`MAIL_*`)**: Laravel 13 utiliza `MAIL_SCHEME` en lugar de `MAIL_ENCRYPTION`:
  - Puerto `587` (STARTTLS): `MAIL_SCHEME=tls`
  - Puerto `465` (SMTPS): `MAIL_SCHEME=smtps`
  - Puerto `25` (SMTP plano/relay interno): `MAIL_SCHEME=null`

### 1.3 Configurar Nginx del VPS como reverse proxy

1. Copia la plantilla y reemplaza `YOUR_DOMAIN` por tu dominio real (por ejemplo `mi-app.ejemplo.com`):

```bash
sudo cp /var/www/mi-app/deploy/nginx.conf.example /etc/nginx/sites-available/mi-app.ejemplo.com
sudo sed -i 's/YOUR_DOMAIN/mi-app.ejemplo.com/g' /etc/nginx/sites-available/mi-app.ejemplo.com
```

*(Si cambiaste `APP_PORT` en `.env`, actualiza también `127.0.0.1:8000` en el bloque `upstream` dentro del archivo).*

2. Habilita el sitio y **verifica que no haya otro sitio viejo habilitado con el mismo `server_name` o `default`** (si queda un sitio anterior apuntando a `php8.x-fpm.sock`, Nginx devolverá `502 Bad Gateway`):

```bash
ls -la /etc/nginx/sites-enabled/
# Si existe un sitio conflictivo para el mismo dominio (ej. default o laravel), quítalo:
# sudo rm -f /etc/nginx/sites-enabled/default

sudo ln -sf /etc/nginx/sites-available/mi-app.ejemplo.com /etc/nginx/sites-enabled/mi-app.ejemplo.com
sudo nginx -t && sudo systemctl reload nginx
```

3. Si aún no tienes certificado SSL para ese dominio, emítelo con Certbot:

```bash
sudo apt-get install -y certbot python3-certbot-nginx
sudo certbot --nginx -d mi-app.ejemplo.com
```

### 1.4 Primer despliegue

```bash
cd /var/www/mi-app
bash deploy/deploy_remote.sh -d
```

El flag `-d` ejecuta `DatabaseSeeder` después de las migraciones y de `usim:sync`.

---

## 2. Despliegues posteriores (1 comando desde tu PC vía SSH)

Con tu conexión SSH configurada (por ejemplo un alias `mi-vps` en `~/.ssh/config`, o `usuario@ip`):

```bash
# Push de main + build y despliegue completo en el VPS
./deploy/deploy_vps.sh --host mi-vps --dir /var/www/mi-app
```

También puedes definir variables de entorno para no repetir los flags:

```bash
export VPS_HOST=mi-vps
export VPS_APP_DIR=/var/www/mi-app
./deploy/deploy_vps.sh
```

Opciones útiles:
- `-d`: Ejecuta `DatabaseSeeder`.
- `-c NombreSeeder`: Ejecuta un seeder específico.
- `-b rama`: Despliega una rama distinta de `main`.
- `--no-cache`: Reconstruye la imagen Docker sin caché de capas.
- `--no-push`: Despliega sin ejecutar `git push` antes.

---

## 3. Sincronizar cambios en `.env` (ej. `ROOT_PASSWORD`)

Si modificas `ROOT_PASSWORD` (u otra variable de `.env`) directamente en el VPS, usa `docker compose run --rm` para leer el `.env` actualizado y luego recrea el contenedor `app` para refrescar su `config:cache`:

```bash
cd /var/www/mi-app

docker compose -f compose.prod.yaml run --rm --no-deps \
  -e SKIP_OPTIMIZE_ON_BOOT=true \
  app php artisan usim:sync users

docker compose -f compose.prod.yaml up -d --force-recreate app
```

---

## 4. Despliegue opcional con GitHub Actions

El workflow [.github/workflows/deploy-production.yml](../.github/workflows/deploy-production.yml) está listo para ejecución manual (*Actions → Deploy Production → Run workflow*).

Configura estos **Repository Secrets** en GitHub:
- `VPS_HOST`: IP o dominio del VPS
- `VPS_USER`: Usuario SSH con permisos de Docker
- `VPS_SSH_KEY`: Clave privada SSH dedicada para deploy
- `VPS_PORT`: Puerto SSH (opcional, por defecto `22`)
- `VPS_APP_DIR`: Ruta del repo en el VPS (opcional, por defecto `/var/www/app`)

Si deseas despliegue automático en cada `push` a `main`, descomenta el bloque `push:` en `.github/workflows/deploy-production.yml`.

---

## 5. Operación diaria y backups de MariaDB

```bash
# Ver estado de contenedores
docker compose -f compose.prod.yaml ps

# Ver logs en tiempo real
docker compose -f compose.prod.yaml logs -f app worker

# Backup comprimido de MariaDB
docker compose -f compose.prod.yaml exec -T mariadb \
  sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  | gzip > "backup-$(date +%F-%H%M).sql.gz"

# Restaurar backup
gunzip -c backup-YYYY-MM-DD-HHMM.sql.gz | \
  docker compose -f compose.prod.yaml exec -T mariadb \
  sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
```

---

## 6. Broadcasting en Tiempo Real opcional (Laravel Reverb + USIM)

Gracias a la configuración **vendor-first** de `idei/usim`, no necesitas crear archivos extra de rutas ni configuración de broadcasting en tu proyecto para habilitar actualizaciones en tiempo real entre usuarios (*Signal-then-Sync*):

1. Configura en `.env`:
   ```env
   BROADCAST_CONNECTION=reverb
   USIM_BROADCASTING_ENABLED=true
   REVERB_APP_ID=mi-app-prod
   REVERB_APP_KEY=mi-key-publica
   REVERB_APP_SECRET=mi-secreto-privado
   REVERB_HOST=reverb
   REVERB_PORT=8080
   REVERB_SCHEME=http
   REVERB_HOST_PORT=8080
   ```
   *(Si alojas varias apps USIM en el mismo VPS, usa un `COMPOSE_PROJECT_NAME`, `APP_PORT` y `REVERB_HOST_PORT` distinto por app, y actualiza el puerto en `upstream app_reverb_backend` del archivo Nginx de cada dominio).*
2. Asegúrate de que tu configuración Nginx incluya el bloque `location /app/` de [nginx.conf.example](../deploy/nginx.conf.example) para reenviar WebSockets hacia `127.0.0.1:8080`.
3. Al ejecutar `deploy/deploy_remote.sh`, el script detecta `USIM_BROADCASTING_ENABLED=true` y levanta automáticamente el contenedor `reverb` junto con `app`, `worker` y `scheduler`.

---

## 7. Despliegue en Google Cloud Run (con el mismo `Dockerfile`)

El mismo [Dockerfile](../Dockerfile) soporta Google Cloud Run sin modificaciones gracias al entrypoint unificado (`PORT` dinámico y `OCTANE_WORKERS` configurable):

1. **Servicio Web (`octane` por defecto):**
   - Cloud Run inyecta `PORT=8080` automáticamente y RoadRunner escucha en `0.0.0.0:$PORT`.
   - Recomendado fijar `OCTANE_WORKERS=2` (o acorde a los vCPU asignados) y configurar servicios externos (`DB_*` hacia Cloud SQL, `CACHE_STORE` / `SESSION_DRIVER` hacia Redis/Memorystore o `database`, `FILESYSTEM_DISK` / `UPLOAD_DISK` hacia Cloud Storage).
2. **Servicio WebSocket opcional (`reverb`):**
   - Despliega la **misma imagen** en un segundo servicio de Cloud Run pasando `--args=reverb` y `--min-instances=1` (habilita `REVERB_SCALING_ENABLED=true` con Redis si usas más de una instancia).
   - En el servicio Web, apunta el cliente Echo al dominio público de ese servicio Reverb:
     ```env
     USIM_BROADCASTING_CLIENT_HOST=mi-reverb-xxxx.run.app
     USIM_BROADCASTING_CLIENT_PORT=443
     USIM_BROADCASTING_CLIENT_SCHEME=https
     ```
