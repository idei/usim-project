<?php

declare(strict_types=1);

/**
 * USIM Project - Pre-install requirements validator.
 *
 * Executed during Composer's `post-root-package-install` hook (before
 * `composer install` downloads dependencies). Keeps syntax compatible with
 * PHP 7.4+ so older PHP interpreters still display a clear error message.
 */

$cleanupOnFail = isset($argv) && is_array($argv) && in_array('--cleanup-on-fail', $argv, true);

$useColor = false;
if (getenv('NO_COLOR') === false) {
    if (PHP_OS_FAMILY === 'Windows') {
        $useColor = getenv('ANSICON') !== false
            || getenv('ConEmuANSI') === 'ON'
            || getenv('WT_SESSION') !== false
            || (function_exists('sapi_windows_vt100_support') && @sapi_windows_vt100_support(STDOUT));
    } elseif (function_exists('stream_isatty')) {
        $useColor = @stream_isatty(STDOUT);
    }
}

$color = function (string $text, string $code) use ($useColor): string {
    if (!$useColor) {
        return $text;
    }

    return "\033[{$code}m{$text}\033[0m";
};

$green  = function (string $text) use ($color): string { return $color($text, '32'); };
$red    = function (string $text) use ($color): string { return $color($text, '31'); };
$yellow = function (string $text) use ($color): string { return $color($text, '33'); };
$cyan   = function (string $text) use ($color): string { return $color($text, '36'); };
$bold   = function (string $text) use ($color): string { return $color($text, '1'); };

$okTag   = $green('[OK]');
$failTag = $red('[FAIL]');
$warnTag = $yellow('[WARN]');

/**
 * Resolve extension_dir into an absolute path when possible.
 */
$resolveExtensionDir = function (): string {
    $extDir = (string) ini_get('extension_dir');
    if ($extDir === '') {
        return '';
    }

    if (is_dir($extDir)) {
        return $extDir;
    }

    $phpDir = dirname(PHP_BINARY);
    $candidate = $phpDir . DIRECTORY_SEPARATOR . $extDir;
    if (is_dir($candidate)) {
        return $candidate;
    }

    return $extDir;
};

/**
 * Collect all loaded .ini files (main php.ini + scanned conf.d files).
 *
 * @return array<int, string>
 */
$collectIniFiles = function (): array {
    $files = [];

    $loaded = php_ini_loaded_file();
    if (is_string($loaded) && $loaded !== '' && is_file($loaded)) {
        $files[] = $loaded;
    }

    $scanned = php_ini_scanned_files();
    if (is_string($scanned) && $scanned !== '') {
        foreach (explode(',', $scanned) as $path) {
            $path = trim($path);
            if ($path !== '' && is_file($path)) {
                $files[] = $path;
            }
        }
    }

    return array_values(array_unique($files));
};

/**
 * Detect whether Linux conf.d-style modular ini files are active.
 */
$usesConfD = function (): bool {
    if (PHP_OS_FAMILY !== 'Linux') {
        return false;
    }

    $scanned = php_ini_scanned_files();
    return is_string($scanned) && strpos($scanned, 'conf.d') !== false;
};

/**
 * Inspect active .ini files to see if an extension is enabled, commented, or absent.
 *
 * @param array<int, string> $iniFiles
 * @return array{status: string, file: ?string}
 */
$inspectIniForExtension = function (string $ext, array $iniFiles): array {
    $quoted = preg_quote($ext, '/');
    $enabledPattern   = '/^\s*(?:zend_)?extension\s*=\s*["\']?(?:php_)?' . $quoted . '(?:\.dll|\.so)?["\']?\s*(?:;.*)?$/im';
    $commentedPattern = '/^\s*;\s*(?:zend_)?extension\s*=\s*["\']?(?:php_)?' . $quoted . '(?:\.dll|\.so)?["\']?\s*(?:;.*)?$/im';

    $commentedFile = null;

    foreach ($iniFiles as $file) {
        $contents = @file_get_contents($file);
        if ($contents === false) {
            continue;
        }

        if (preg_match($enabledPattern, $contents) === 1) {
            return ['status' => 'enabled', 'file' => $file];
        }

        if ($commentedFile === null && preg_match($commentedPattern, $contents) === 1) {
            $commentedFile = $file;
        }
    }

    if ($commentedFile !== null) {
        return ['status' => 'commented', 'file' => $commentedFile];
    }

    return ['status' => 'missing', 'file' => null];
};

/**
 * Check whether the compiled extension binary (.dll / .so) exists in extension_dir.
 */
$driverBinaryExists = function (string $ext, string $extDir): ?bool {
    if ($extDir === '' || !is_dir($extDir)) {
        return null;
    }

    $candidates = PHP_OS_FAMILY === 'Windows'
        ? ["php_{$ext}.dll", "{$ext}.dll"]
        : ["{$ext}.so", "{$ext}.dylib"];

    foreach ($candidates as $filename) {
        if (is_file($extDir . DIRECTORY_SEPARATOR . $filename)) {
            return true;
        }
    }

    return false;
};

/**
 * Recursively delete a directory without following symlinks.
 */
$deleteDirectory = null;
$deleteDirectory = function (string $dir) use (&$deleteDirectory): bool {
    if (!is_dir($dir)) {
        return true;
    }

    $items = @scandir($dir);
    if ($items === false) {
        return false;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            if (!$deleteDirectory($path)) {
                return false;
            }
        } else {
            @chmod($path, 0666);
            if (!@unlink($path) && file_exists($path)) {
                return false;
            }
        }
    }

    return @rmdir($dir);
};

/**
 * Safely determine whether the current directory is a freshly created
 * `idei/usim-project` directory from `composer create-project` that can be
 * removed on failure without risking any pre-existing or git-tracked directory.
 */
$canSafelyRemoveCreatedDir = function (?string $projectRoot): bool {
    if ($projectRoot === null || $projectRoot === '' || !is_dir($projectRoot)) {
        return false;
    }

    // Must be invoked by Composer during `post-root-package-install`
    if (getenv('COMPOSER_BINARY') === false) {
        return false;
    }

    $cwd = realpath((string) getcwd());
    if ($cwd === false || $cwd !== $projectRoot) {
        return false;
    }

    // Never touch filesystem roots or user home directories
    if (dirname($projectRoot) === $projectRoot) {
        return false;
    }

    foreach (['HOME', 'USERPROFILE'] as $envKey) {
        $home = getenv($envKey);
        if (is_string($home) && $home !== '') {
            $realHome = realpath($home);
            if ($realHome !== false && $realHome === $projectRoot) {
                return false;
            }
        }
    }

    // Never touch a git repository or an already-installed / configured project
    $forbiddenPaths = ['.git', 'vendor', '.env', 'node_modules'];
    foreach ($forbiddenPaths as $forbidden) {
        if (file_exists($projectRoot . DIRECTORY_SEPARATOR . $forbidden)) {
            return false;
        }
    }

    // Must contain USIM template markers
    if (!is_file($projectRoot . DIRECTORY_SEPARATOR . '.usim-base')) {
        return false;
    }
    if (!is_file($projectRoot . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'post_create.php')) {
        return false;
    }

    $composerFile = $projectRoot . DIRECTORY_SEPARATOR . 'composer.json';
    if (!is_file($composerFile)) {
        return false;
    }

    $composerRaw = @file_get_contents($composerFile);
    if ($composerRaw === false) {
        return false;
    }

    $composerData = json_decode($composerRaw, true);
    if (!is_array($composerData) || ($composerData['name'] ?? null) !== 'idei/usim-project') {
        return false;
    }

    return true;
};

echo "\n" . $bold($cyan('=== USIM Project: Validación de requisitos previos ===')) . "\n\n";

$loadedIni  = php_ini_loaded_file();
$iniFiles   = $collectIniFiles();
$extDir     = $resolveExtensionDir();
$hasConfD   = $usesConfD();

echo "PHP binario   : " . PHP_BINARY . "\n";
echo "php.ini activo: " . (is_string($loadedIni) && $loadedIni !== '' ? $loadedIni : $yellow('(ninguno cargado)')) . "\n";
echo "extension_dir : " . ($extDir !== '' ? $extDir : $yellow('(no definido)')) . "\n\n";

$hasErrors = false;

// ---------------------------------------------------------------------------
// 1. Validación estricta de versión de PHP (8.5.x)
// ---------------------------------------------------------------------------
$phpVersionOk = (PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 5);

echo $bold('1. Versión de PHP (requerida: 8.5.x)') . "\n";
if ($phpVersionOk) {
    echo "   {$okTag} PHP " . PHP_VERSION . "\n\n";
} else {
    $hasErrors = true;
    echo "   {$failTag} PHP " . PHP_VERSION . " detectado — se requiere estrictamente PHP 8.5.x (~8.5.0).\n\n";
}

// ---------------------------------------------------------------------------
// 2. Validación de extensiones requeridas en php.ini / runtime
// ---------------------------------------------------------------------------
$requiredExtensions = [
    'pdo'        => ['label' => 'PDO (base de drivers)',   'apt' => 'php8.5-common',  'ini' => 'pdo'],
    'sqlite3'    => ['label' => 'SQLite nativo',           'apt' => 'php8.5-sqlite3', 'ini' => 'sqlite3'],
    'pdo_sqlite' => ['label' => 'Driver PDO SQLite',       'apt' => 'php8.5-sqlite3', 'ini' => 'pdo_sqlite'],
    'mysqli'     => ['label' => 'MySQL nativo (mysqli)',   'apt' => 'php8.5-mysql',   'ini' => 'mysqli'],
    'pdo_mysql'  => ['label' => 'Driver PDO MySQL',        'apt' => 'php8.5-mysql',   'ini' => 'pdo_mysql'],
    'pgsql'      => ['label' => 'PostgreSQL nativo',       'apt' => 'php8.5-pgsql',   'ini' => 'pgsql'],
    'pdo_pgsql'  => ['label' => 'Driver PDO PostgreSQL',   'apt' => 'php8.5-pgsql',   'ini' => 'pdo_pgsql'],
    'gd'         => ['label' => 'GD (imágenes)',           'apt' => 'php8.5-gd',      'ini' => 'gd'],
    'zip'        => ['label' => 'ZIP (archivos)',          'apt' => 'php8.5-zip',     'ini' => 'zip'],
    'sockets'    => ['label' => 'Sockets (RoadRunner)',    'apt' => 'php8.5-common',  'ini' => 'sockets'],
];

$missingExtensions = [];

echo $bold('2. Extensiones de PHP') . "\n";
foreach ($requiredExtensions as $ext => $meta) {
    $padded = str_pad($ext, 12);
    if (extension_loaded($ext)) {
        echo "   {$okTag} {$padded} ({$meta['label']})\n";
        continue;
    }

    $hasErrors = true;
    $missingExtensions[$ext] = $meta;

    $iniState   = $inspectIniForExtension($ext, $iniFiles);
    $driverFile = $driverBinaryExists($ext, $extDir);

    if ($iniState['status'] === 'enabled') {
        $reason = 'habilitada en ' . basename((string) $iniState['file'])
            . ', pero PHP no pudo cargarla (falta el driver binario o una librería del sistema)';
    } elseif ($hasConfD && $driverFile === false) {
        $reason = 'driver no instalado en extension_dir (instalar paquete del sistema; gestionado vía conf.d)';
    } elseif ($hasConfD && $driverFile === true) {
        $reason = "driver encontrado en extension_dir, pero deshabilitado (habilitar con: sudo phpenmod {$ext})";
    } elseif ($iniState['status'] === 'commented') {
        $reason = 'comentada en ' . basename((string) $iniState['file']) . " (descomentar extension={$ext})";
        if ($driverFile === false) {
            $reason .= ' y además falta el archivo del driver en extension_dir';
        }
    } elseif ($driverFile === true) {
        $reason = "driver encontrado en extension_dir, pero falta habilitar extension={$ext} en php.ini";
    } elseif ($driverFile === false) {
        $reason = 'no habilitada en php.ini y el driver no está instalado en extension_dir';
    } else {
        $reason = 'no cargada en PHP';
    }

    echo "   {$failTag} {$padded} ({$meta['label']}) -> {$reason}\n";
}
echo "\n";

// ---------------------------------------------------------------------------
// 3. Validación de drivers PDO registrados
// ---------------------------------------------------------------------------
$requiredPdoDrivers = [
    'sqlite' => 'pdo_sqlite',
    'mysql'  => 'pdo_mysql',
    'pgsql'  => 'pdo_pgsql',
];

$availablePdoDrivers = class_exists('PDO') ? PDO::getAvailableDrivers() : [];

echo $bold('3. Drivers PDO disponibles') . "\n";
foreach ($requiredPdoDrivers as $driver => $extName) {
    $padded = str_pad($driver, 12);
    if (in_array($driver, $availablePdoDrivers, true)) {
        echo "   {$okTag} {$padded} (driver PDO activo)\n";
    } else {
        $hasErrors = true;
        echo "   {$failTag} {$padded} (driver PDO ausente — requiere extensión {$extName} y su driver nativo)\n";
    }
}
echo "\n";

// ---------------------------------------------------------------------------
// Resultado final
// ---------------------------------------------------------------------------
if (!$hasErrors) {
    echo $green($bold('Todos los requisitos de USIM se cumplen correctamente. Continuando con la instalación...')) . "\n\n";
    exit(0);
}

echo $red($bold('ERROR: El entorno no cumple los requisitos mínimos para instalar USIM Project.')) . "\n";
echo "La instalación se detuvo antes de descargar las dependencias de Composer.\n\n";

echo $bold('Cómo solucionarlo:') . "\n";

if (!$phpVersionOk) {
    echo " - Instala o activa PHP 8.5.x en tu PATH y verifica con: php -v\n";
}

if (!empty($missingExtensions)) {
    if (PHP_OS_FAMILY === 'Linux') {
        $aptPackages = [];
        foreach ($missingExtensions as $meta) {
            $aptPackages[$meta['apt']] = true;
        }
        $pkgList = implode(' ', array_keys($aptPackages));
        echo " - En Debian/Ubuntu, instala los drivers y extensiones faltantes:\n";
        echo "     sudo apt update && sudo apt install -y {$pkgList}\n";
        if ($hasConfD) {
            echo " - {$warnTag} En Debian/Ubuntu los módulos se habilitan automáticamente mediante conf.d/\n";
            echo "   (o con `sudo phpenmod <ext>`). No descomentes líneas `extension=` en php.ini para evitar\n";
            echo "   conflictos de orden de carga con PDO.\n";
        } else {
            echo " - Luego verifica que estén habilitadas en "
                . (is_string($loadedIni) && $loadedIni !== '' ? $loadedIni : 'php.ini')
                . ".\n";
        }
    } elseif (PHP_OS_FAMILY === 'Windows') {
        $iniPath = (is_string($loadedIni) && $loadedIni !== '') ? $loadedIni : 'tu php.ini (revisa php --ini)';
        echo " - Edita {$iniPath} y descomenta/agrega:\n";
        foreach ($missingExtensions as $ext => $meta) {
            if ($ext === 'pdo') {
                continue;
            }
            echo "     extension={$meta['ini']}\n";
        }
        echo " - Verifica que existan los archivos php_<ext>.dll correspondientes dentro de:\n";
        echo "     " . ($extDir !== '' ? $extDir : '<carpeta_php>\\ext') . "\n";
        if (isset($missingExtensions['pgsql']) || isset($missingExtensions['pdo_pgsql'])) {
            echo " - {$warnTag} Para PostgreSQL en Windows, asegúrate además de que la carpeta raíz de PHP\n";
            echo "   (donde está libpq.dll) esté en la variable de entorno PATH.\n";
        }
    } else {
        echo " - Instala PHP 8.5 con las extensiones faltantes (" . implode(', ', array_keys($missingExtensions)) . ")\n";
        echo "   y habilítalas en " . (is_string($loadedIni) && $loadedIni !== '' ? $loadedIni : 'php.ini') . ".\n";
    }
}

// ---------------------------------------------------------------------------
// Limpieza segura del directorio recién creado (solo si corresponde)
// ---------------------------------------------------------------------------
$dirCleaned = false;
$projectRoot = realpath(dirname(__DIR__));
$projectName = is_string($projectRoot) ? basename($projectRoot) : '<NombreProyecto>';

if ($cleanupOnFail && $canSafelyRemoveCreatedDir(is_string($projectRoot) ? $projectRoot : null)) {
    $parentDir = dirname((string) $projectRoot);
    @chdir($parentDir);

    if ($deleteDirectory((string) $projectRoot)) {
        $dirCleaned = true;
        echo "\n" . $yellow("Limpieza automática: se eliminó el directorio recién creado '{$projectName}'.") . "\n";
    } elseif (PHP_OS_FAMILY === 'Windows') {
        // On Windows Composer's parent process may still hold a handle on the directory until it exits.
        $escapedRoot = str_replace('"', '""', (string) $projectRoot);
        $cmd = 'start /B "" cmd /C "ping -n 3 127.0.0.1 >nul & rmdir /S /Q "' . $escapedRoot . '""';
        @pclose(@popen($cmd, 'r'));
        $dirCleaned = true;
        echo "\n" . $yellow("Limpieza automática: se programó la eliminación del directorio recién creado '{$projectName}'.") . "\n";
    }
}

echo "\nUna vez corregido el entorno:\n";
echo " 1. Comprueba la configuración con: php -v && php -m\n";
if (!$dirCleaned) {
    echo " 2. Si corresponde, elimina la carpeta incompleta del proyecto.\n";
    echo " 3. Vuelve a ejecutar: composer create-project idei/usim-project {$projectName}\n\n";
} else {
    echo " 2. Vuelve a ejecutar: composer create-project idei/usim-project {$projectName}\n\n";
}

exit(1);
