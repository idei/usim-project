# USIM Project

**USIM Project** es un proyecto base de Laravel preparado específicamente para ejecutar el ecosistema **USIM** en un entorno controlado y reproducible.

Este repositorio **no es un Laravel estándar**. Ha sido preconfigurado con una serie de decisiones técnicas que garantizan el correcto funcionamiento de USIM.

---

## Propósito

El objetivo de este proyecto es proporcionar un entorno inicial listo para:

- Ejecutar **USIM** sin configuración adicional compleja
- Estandarizar entornos de desarrollo
- Facilitar la reproducibilidad en contextos académicos y profesionales

---

## Requisitos mínimos (PHP y Composer)

Antes de ejecutar `composer create-project`, verifica que tu entorno cumpla con la siguiente configuración mínima:

### PHP

- **Versión:** PHP **8.5.x** (`~8.5.0`, validado automáticamente al ejecutar `composer create-project`).
- **Extensiones y drivers validados antes de instalar dependencias (`scripts/check_requirements.php`):**
  - **Bases de datos (extensiones nativas + drivers PDO):** `pdo`, `sqlite3`, `pdo_sqlite`, `mysqli`, `pdo_mysql`, `pgsql`, `pdo_pgsql`.
  - **Críticas para la plantilla, USIM y RoadRunner/Octane:** `gd`, `zip`, `sockets`.
- **Otras extensiones requeridas por Laravel y sus dependencias:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `intl`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `phar`, `session`, `simplexml`, `tokenizer`, `xml`, `xmlwriter`.

> **Nota (Windows / Laragon):** Verifica en tu `php.ini` que estén descomentadas y habilitadas **`extension=sqlite3`**, **`extension=pdo_sqlite`**, **`extension=mysqli`**, **`extension=pdo_mysql`**, **`extension=pgsql`**, **`extension=pdo_pgsql`**, **`extension=gd`**, **`extension=zip`** y **`extension=sockets`**, y que los archivos `php_<ext>.dll` correspondientes existan en `extension_dir` (para PostgreSQL en Windows, asegúrate además de que la carpeta raíz de PHP con `libpq.dll` esté en el `PATH`).
>
> **Nota (Linux / Debian / Ubuntu):** Instala los paquetes de drivers (`php8.5-sqlite3`, `php8.5-mysql`, `php8.5-pgsql`, `php8.5-gd`, `php8.5-zip`). Los módulos se habilitan automáticamente mediante `conf.d/` (o con `sudo phpenmod <ext>`); **no** descomentes líneas `extension=` en `/etc/php/8.5/cli/php.ini` para evitar conflictos de orden de carga con `10-pdo.ini`.

Configuración recomendada en `php.ini` (CLI, en Windows o entornos sin `conf.d/`):

```ini
memory_limit = 512M       ; o -1 en CLI para evitar errores de memoria en Composer
allow_url_fopen = On      ; requerido por scripts/post_create.php para descargar instrucciones

extension=bcmath
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=mysqli
extension=openssl
extension=pdo_mysql
extension=pdo_pgsql
extension=pdo_sqlite
extension=pgsql
extension=sockets
extension=sqlite3
extension=zip
```

### Composer

- **Versión:** Composer **>= 2.2.2** (recomendado usar la última versión estable de **Composer 2.x**).
- **Dependencias del sistema recomendadas:** `git` y `unzip` en el `PATH` (si no se dispone de `ext-zip`).
- **Conectividad:** acceso saliente por HTTPS a `packagist.org`, `github.com` y `raw.githubusercontent.com` (requerido durante `post-create-project-cmd` para instalar `idei/usim`, `spatie/laravel-permission` y descargar `.github/copilot-instructions.md`).

### Verificación rápida del entorno

```bash
php -v
composer --version
php -m | grep -iE "sockets|zip|gd|openssl|sqlite3|pdo_sqlite|mysqli|pdo_mysql|pgsql|pdo_pgsql|mbstring|fileinfo|curl"
```

Una vez creado el proyecto, también puedes validar todos los requisitos de plataforma con:

```bash
composer check-platform-reqs
```

---

## Instalación

Crear un nuevo proyecto:

```bash
composer create-project idei/usim-project mi_app
cd mi_app
```

> **Validación previa automática:** Al ejecutar `composer create-project`, el hook `post-root-package-install` corre `scripts/check_requirements.php --cleanup-on-fail` **antes** de descargar las dependencias (`vendor/`). Si el entorno no cumple con PHP `8.5.x`, las extensiones requeridas o los drivers PDO (`sqlite`, `mysql`, `pgsql`), la instalación se detiene inmediatamente indicando qué falta, cómo corregirlo y eliminando automáticamente el directorio recién creado (solo tras verificar que se trata de la instalación recién iniciada y no de un directorio preexistente o repositorio Git). Si todo pasa, la carpeta `scripts/` se elimina automáticamente al finalizar `post_create.php`.

Para configuración específica en Windows (PowerShell, `php.ini`, RoadRunner y `usim.ps1`), consulta [README-Windows.md](README-Windows.md).
Para el historial de cambios, consulta [CHANGELOG.md](CHANGELOG.md).

---

## Despliegue a Producción (Docker)

El proyecto incluye un kit listo para producción en Docker (**PHP 8.5 + Laravel Octane/RoadRunner + MariaDB 11.8 + Redis 7**) pensado para correr detrás de Nginx en un VPS Linux:

- [Dockerfile](Dockerfile) y [compose.prod.yaml](compose.prod.yaml): Stack multi-stage aislado (`app`, `worker`, `scheduler`, `mariadb`, `redis`).
- [.env.production.example](.env.production.example): Plantilla de variables de entorno de producción.
- `deploy/`: Configuración de PHP (`php.ini`), `entrypoint.sh`, plantilla de reverse proxy Nginx (`nginx.conf.example`) y scripts de automatización (`deploy_remote.sh` y `deploy_vps.sh`).
- [.github/workflows/deploy-production.yml](.github/workflows/deploy-production.yml): Workflow opcional de CI/CD con GitHub Actions + GHCR.

Consulta la guía paso a paso en [docs/DEPLOY_PRODUCTION.md](docs/DEPLOY_PRODUCTION.md).
