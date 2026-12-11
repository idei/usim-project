<?php

declare(strict_types=1);

/**
 * USIM Project - Pre-install requirements validator.
 *
 * Executed during Composer's `post-root-package-install` hook (before
 * `composer install` downloads dependencies). Keeps syntax compatible with
 * PHP 7.4+ so older PHP interpreters still display a clear error message.
 */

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

echo "\n" . $bold($cyan('=== USIM Project: Validación de requisitos previos ===')) . "\n\n";

$loadedIni = php_ini_loaded_file();
$iniFiles  = $collectIniFiles();
$extDir    = $resolveExtensionDir();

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
$missingPdoDrivers   = [];

echo $bold('3. Drivers PDO disponibles') . "\n";
foreach ($requiredPdoDrivers as $driver => $extName) {
    $padded = str_pad($driver, 12);
    if (in_array($driver, $availablePdoDrivers, true)) {
        echo "   {$okTag} {$padded} (driver PDO activo)\n";
    } else {
        $hasErrors = true;
        $missingPdoDrivers[] = $driver;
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
    echo " - Instalá o activá PHP 8.5.x en tu PATH y verificá con: php -v\n";
}

if (!empty($missingExtensions)) {
    if (PHP_OS_FAMILY === 'Linux') {
        $aptPackages = [];
        foreach ($missingExtensions as $meta) {
            $aptPackages[$meta['apt']] = true;
        }
        $pkgList = implode(' ', array_keys($aptPackages));
        echo " - En Debian/Ubuntu, instalá los drivers y extensiones faltantes:\n";
        echo "     sudo apt update && sudo apt install -y {$pkgList}\n";
        echo " - Luego verificá que estén habilitadas en "
            . (is_string($loadedIni) && $loadedIni !== '' ? $loadedIni : 'php.ini')
            . " o mediante phpenmod.\n";
    } elseif (PHP_OS_FAMILY === 'Windows') {
        $iniPath = (is_string($loadedIni) && $loadedIni !== '') ? $loadedIni : 'tu php.ini (revisá php --ini)';
        echo " - Editá {$iniPath} y descomentá/agregá:\n";
        foreach ($missingExtensions as $ext => $meta) {
            if ($ext === 'pdo') {
                continue;
            }
            echo "     extension={$meta['ini']}\n";
        }
        echo " - Verificá que existan los archivos php_<ext>.dll correspondientes dentro de:\n";
        echo "     " . ($extDir !== '' ? $extDir : '<carpeta_php>\\ext') . "\n";
        if (isset($missingExtensions['pgsql']) || isset($missingExtensions['pdo_pgsql'])) {
            echo " - {$warnTag} Para PostgreSQL en Windows, asegurate además de que la carpeta raíz de PHP\n";
            echo "   (donde está libpq.dll) esté en la variable de entorno PATH.\n";
        }
    } else {
        echo " - Instalá PHP 8.5 con las extensiones faltantes (" . implode(', ', array_keys($missingExtensions)) . ")\n";
        echo "   y habilitalas en " . (is_string($loadedIni) && $loadedIni !== '' ? $loadedIni : 'php.ini') . ".\n";
    }
}

echo "\nUna vez corregido el entorno:\n";
echo " 1. Comprobá la configuración con: php -v && php -m\n";
echo " 2. Eliminá la carpeta incompleta del proyecto creada recién.\n";
echo " 3. Volvé a ejecutar: composer create-project idei/usim-project <NombreProyecto>\n\n";

exit(1);
