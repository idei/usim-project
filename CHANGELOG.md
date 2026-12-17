# Changelog

Todos los cambios relevantes de este proyecto se documentan en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y este proyecto sigue [Semantic Versioning](https://semver.org/lang/es/).

## [0.10.0] - 2026-12-17

### Agregado
- Soporte preinstalado de **Laravel Reverb** (`laravel/reverb: ^1.15` en [`composer.json`](composer.json) y `composer.lock`) siguiendo la filosofía **vendor-first** (sin publicar `config/broadcasting.php`, `config/reverb.php` ni `routes/channels.php`).
- Servicio opcional `reverb` en [`compose.prod.yaml`](compose.prod.yaml) bajo `profiles: ["broadcasting"]` (`127.0.0.1:${REVERB_HOST_PORT:-8080}:8080`) y activación automática en [`deploy/deploy_remote.sh`](deploy/deploy_remote.sh) cuando `USIM_BROADCASTING_ENABLED=true`.
- Bloque `upstream app_reverb_backend` y `location /app/` para proxy WebSocket en [`deploy/nginx.conf.example`](deploy/nginx.conf.example).
- Variables documentadas de broadcasting (`USIM_BROADCASTING_*`, `REVERB_*`, `REVERB_HOST_PORT`) y tuning de Octane (`OCTANE_WORKERS`, `OCTANE_MAX_REQUESTS`) en [`.env.example`](.env.example) y [`.env.production.example`](.env.production.example).

### Cambiado
- [`Dockerfile`](Dockerfile) y [`deploy/entrypoint.sh`](deploy/entrypoint.sh) unificados para **VPS multi-app** y **Google Cloud Run**: soporte de `$PORT` dinámico (`8000` por defecto en VPS, `8080` automático en Cloud Run), `OCTANE_WORKERS` / `OCTANE_MAX_REQUESTS` configurables, `HEALTHCHECK` dinámico sobre `${PORT:-8000}` y comandos simbólicos `octane` (default) / `reverb`.

### Documentación
- Actualizado [`docs/DEPLOY_PRODUCTION.md`](docs/DEPLOY_PRODUCTION.md) con guías para broadcasting opcional con Laravel Reverb (VPS multi-app) y despliegue con el mismo `Dockerfile` en Google Cloud Run.

## [0.8.4] - 2026-12-11

### Corregido
- Ventana de consola vacía de `php.exe` al iniciar el queue worker en [`usim.ps1`](usim.ps1): agregado `-NoNewWindow` al `Start-Process` de `Start-QueueWorker` para ejecutar `php artisan queue:work` en segundo plano sin abrir una ventana adicional (manteniendo la redirección de logs a `storage/logs/queue-worker*.log` y permitiendo que reciba `Ctrl+C` al detener el entorno).

## [0.8.3] - 2026-12-11

### Corregido
- Error `Undefined constant "Laravel\Octane\Commands\Concerns\SIGINT"` al iniciar el entorno de desarrollo con [`usim.ps1`](usim.ps1) en Windows nativo (PHP en Windows no incluye las extensiones Unix `pcntl` ni `posix`, requeridas por `php artisan octane:start`):
  - Se agregó `Start-RoadRunnerServer` para ejecutar directamente `rr.exe serve` apuntando al worker oficial de Laravel Octane (`vendor/bin/roadrunner-worker`) con las variables de entorno `APP_ENV`, `APP_BASE_PATH` y `LARAVEL_OCTANE=1`, resolviendo además un puerto RPC libre a partir de `Port - 1999`.
  - Se corrigió `Get-EnvValue` en [`usim.ps1`](usim.ps1) para pasar el código PHP por `stdin` en lugar de `php -r '...'`, evitando el recorte de comillas dobles de Windows PowerShell 5.1 (`PHP Parse error`).
  - Se ajustó `Find-RoadRunnerBinary` para buscar exclusivamente `rr.exe` en Windows, evitando falsos positivos con un binario `rr` de Linux.
  - Se actualizó `Ensure-RoadRunnerBinary` para invocar `vendor/bin/rr get-binary` con `-d memory_limit=-1` (evitando agotamiento de memoria con el límite por defecto de `128M`) y `--no-config`, creando un `.rr.yaml` vacío cuando no existe.
- Agregado `rr.exe` a [`.gitignore`](.gitignore) junto a `rr` y `.rr.yaml`.

### Documentación
- Actualizado [`README-Windows.md`](README-Windows.md) explicando la limitación de `php artisan octane:start` en Windows nativo (`pcntl`/`posix`), el arranque directo de `rr.exe` con el worker de Laravel Octane en `usim.ps1`, las diferencias entre Windows y Linux, y el comando manual de depuración para Windows.

## [0.8.2] - 2026-12-11

### Corregido
- Apertura prematura del navegador en [`usim.sh`](usim.sh) y [`usim.ps1`](usim.ps1) cuando el binario de RoadRunner (`rr` / `rr.exe`) aún no estaba instalado o el servidor todavía no escuchaba en el puerto asignado:
  - Ahora se verifica y ofrece descargar el binario de RoadRunner (`php ./vendor/bin/rr get-binary -n --ansi`, preservando `.rr.yaml` si ya existe) **antes** de reservar puerto, iniciar el queue worker o arrancar Octane.
  - La apertura automática del navegador se difiere en segundo plano hasta confirmar que `127.0.0.1:<puerto>` está efectivamente escuchando, y se cancela automáticamente en `cleanup` / `finally` si el inicio falla o se interrumpe con `Ctrl+C`.

## [0.8.1] - 2026-12-11

### Agregado
- Limpieza automática y segura del directorio recién creado (`--cleanup-on-fail`) en [`scripts/check_requirements.php`](scripts/check_requirements.php) cuando falla la validación previa durante `composer create-project`:
  - Verifica múltiples salvaguardas antes de eliminar (invocación vía Composer con `--cleanup-on-fail`, coincidencia de `getcwd()`, ausencia de `.git`, `vendor/`, `.env` y `node_modules`, y presencia de marcadores `.usim-base`, `scripts/post_create.php` y `"name": "idei/usim-project"` en `composer.json`), garantizando que nunca se eliminen directorios preexistentes ni repositorios Git.
  - Incluye respaldo asíncrono para Windows (`rmdir /S /Q`) en caso de que el proceso padre de Composer mantenga un handle abierto hasta finalizar.
- Paso explícito `cd <NombreProyecto>` agregado al inicio de `Next steps` en [`scripts/post_create.php`](scripts/post_create.php) con el nombre real del directorio recién creado.

### Corregido
- Diagnóstico y recomendaciones de [`scripts/check_requirements.php`](scripts/check_requirements.php) en Linux con `conf.d/` (Debian/Ubuntu): ahora detecta si PHP usa archivos modulares en `conf.d/` y recomienda instalar el paquete con `apt` / habilitar con `phpenmod`, advirtiendo **no** descomentar líneas `extension=` en `php.ini` para evitar conflictos de orden de carga con `10-pdo.ini` (`undefined symbol: pdo_dbh_ce`) y módulos duplicados.

### Documentación
- Actualizado [`README.md`](README.md) con la nota específica de `conf.d/` para Linux (Debian/Ubuntu), la aclaración en el bloque `php.ini` recomendado y el comportamiento de limpieza automática en caso de fallo.
- Actualizado [`README-Windows.md`](README-Windows.md) mencionando la limpieza automática del directorio recién creado ante fallos de validación en `composer create-project`.

## [0.8.0] - 2026-12-11

### Agregado
- Script de validación previa [`scripts/check_requirements.php`](scripts/check_requirements.php) ejecutado automáticamente en el hook `post-root-package-install` de `composer.json` antes de descargar dependencias (`vendor/`) durante `composer create-project`:
  - Verifica estrictamente **PHP `8.5.x`** (`~8.5.0`).
  - Verifica las extensiones nativas y de plataforma cargadas: `pdo`, `sqlite3`, `pdo_sqlite`, `mysqli`, `pdo_mysql`, `pgsql`, `pdo_pgsql`, `gd`, `zip` y `sockets`.
  - Verifica los drivers PDO activos (`sqlite`, `mysql` y `pgsql`) mediante `PDO::getAvailableDrivers()`.
  - Inspecciona `php.ini` activo, archivos `.ini` escaneados y `extension_dir` para diagnosticar extensiones comentadas o drivers faltantes (`.so` / `.dll`), mostrando pasos de corrección específicos para Linux, Windows y macOS.
  - Detiene la creación del proyecto con código de salida `1` si algún requisito no se cumple; en instalaciones exitosas, `scripts/post_create.php` continúa eliminando el directorio `scripts/` al finalizar.

### Cambiado
- **Requisitos de entorno (breaking change en `0.x`):** la creación de proyectos ahora exige estrictamente PHP `8.5.x` junto con las extensiones y drivers PDO de SQLite, MySQL, PostgreSQL, GD, ZIP y Sockets habilitados.

### Documentación
- Actualizado [`README.md`](README.md) con los requisitos de PHP `8.5.x`, extensiones/drivers obligatorios, configuración recomendada de `php.ini` y el comportamiento de validación automática en `composer create-project`.
- Actualizado [`README-Windows.md`](README-Windows.md) con el requisito de PHP `8.5.x`, la verificación completa en PowerShell, la configuración de `php.ini` y la nota sobre `libpq.dll` en `PATH` para PostgreSQL.

## [0.7.0] - 2026-12-11

### Agregado
- Configuración de RoadRunner y Laravel Octane (`.rr.yaml`, `octane-config.md`).
- Scripts de desarrollo multiplataforma (`usim.sh` y `usim.ps1`) y guía específica para Windows (`README-Windows.md`).

[0.10.0]: https://github.com/idei/usim-project/compare/v0.9.0...v0.10.0
[0.8.4]: https://github.com/idei/usim-project/compare/v0.8.3...v0.8.4
[0.8.3]: https://github.com/idei/usim-project/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/idei/usim-project/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/idei/usim-project/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/idei/usim-project/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/idei/usim-project/compare/v0.6.6...v0.7.0
