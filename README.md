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

- **Versión:** PHP **>= 8.4.1** (`"php": "^8.4"`, recomendado PHP 8.4 o 8.5).
- **Extensiones requeridas:**
  - **Críticas para la plantilla, USIM y RoadRunner/Octane:** `sockets`, `zip`, `gd`, `openssl`, `curl`, `pdo`, `pdo_sqlite`, `sqlite3` *(y `pdo_mysql` si utilizas MySQL/MariaDB en lugar de SQLite)*.
  - **Requeridas por Laravel y sus dependencias:** `bcmath`, `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `intl`, `json`, `libxml`, `mbstring`, `pcre`, `phar`, `session`, `simplexml`, `tokenizer`, `xml`, `xmlwriter`.

> **Nota (Windows / Laragon):** Verifica en tu `php.ini` que estén descomentadas y habilitadas **`extension=zip`**, **`extension=gd`** y **`extension=sockets`** (suelen venir comentadas con `;` por defecto). En particular, `sockets` es obligatoria para `roadrunner/worker` (`spiral/roadrunner-http`), `zip` para que Composer extraiga los paquetes y `gd` para el procesamiento de imágenes; si falta alguna, la instalación o ejecución fallará.

Configuración recomendada en `php.ini` (CLI):

```ini
memory_limit = 512M       ; o -1 en CLI para evitar errores de memoria en Composer
allow_url_fopen = On      ; requerido por scripts/post_create.php para descargar instrucciones

extension=bcmath
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=openssl
extension=pdo_sqlite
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
php -m | grep -iE "sockets|zip|gd|openssl|pdo_sqlite|mbstring|fileinfo|curl"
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