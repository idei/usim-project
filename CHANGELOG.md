# Changelog

Todos los cambios relevantes de este proyecto se documentan en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y este proyecto sigue [Semantic Versioning](https://semver.org/lang/es/).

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

[0.8.0]: https://github.com/idei/usim-project/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/idei/usim-project/compare/v0.6.6...v0.7.0
