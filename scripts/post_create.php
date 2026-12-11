<?php

function run(string $cmd) {
    echo "\n> $cmd\n";
    passthru($cmd, $exit);
    if ($exit !== 0) exit($exit);
}

function deleteDirectory(string $dir): bool {
    if (!is_dir($dir)) {
        return true;
    }

    $items = scandir($dir);
    if ($items === false) {
        return false;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            if (!deleteDirectory($path)) {
                return false;
            }
        } else {
            @chmod($path, 0666);
            @unlink($path);
        }
    }

    return @rmdir($dir);
}

echo "\n=== USIM Project Bootstrap ===\n";

// .env
if (!file_exists('.env')) {
    copy('.env.example', '.env');
    echo ".env creado\n";
}

// key
run("php artisan key:generate");

// Install USIM dependencies and publish assets
// (usim:install publishes and configures config/permission.php and its access tables)
run("composer require idei/usim -W");

// last step: instructions for the user
echo "\nProject Ready for USIM:\n";

$projectDir = basename((string) getcwd());
$cdTarget = str_contains($projectDir, ' ') ? "\"{$projectDir}\"" : $projectDir;

// Next steps for the user to run manually
echo "\nNext steps\n-----------\n";
echo "1. Enter the project directory:\n";
echo "   cd {$cdTarget}\n\n";
echo "2. Install USIM:\n";
echo "   php artisan usim:install\n\n";
echo "3. Start the server:\n";
echo "   php artisan serve\n";

echo "\n";

// Other options for starting the server
echo "\nOther options for starting the server:\n";
echo "1. Start the server with a fresh database:\n";
echo "   ./usim.sh -r\n";
echo "2. Start the server without removing the existing database:\n";
echo "   ./usim.sh\n";

// Remove the scripts directory (including this script) once bootstrap finishes
$scriptsDir = __DIR__;
if (basename($scriptsDir) === 'scripts') {
    if (realpath(getcwd()) === realpath($scriptsDir)) {
        chdir(dirname($scriptsDir));
    }

    if (!deleteDirectory($scriptsDir) && PHP_OS_FAMILY === 'Windows') {
        $cmd = 'start /B "" cmd /C "ping -n 2 127.0.0.1 >nul & rmdir /S /Q "' . $scriptsDir . '""';
        pclose(popen($cmd, 'r'));
    }
}
