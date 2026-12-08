<?php

function run(string $cmd) {
    echo "\n> $cmd\n";
    passthru($cmd, $exit);
    if ($exit !== 0) exit($exit);
}

echo "\n=== USIM Project Bootstrap ===\n";

// .env
if (!file_exists('.env')) {
    copy('.env.example', '.env');
    echo ".env creado\n";
}

// key
run("php artisan key:generate");

// Publish Spatie Laravel-Permission config and migrations
run('php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider" --no-interaction');

// Enable teams support in permission config
$permissionConfigFile = 'config/permission.php';
if (!file_exists($permissionConfigFile)) {
    fwrite(STDERR, "Error: $permissionConfigFile not found.\n");
    exit(1);
}
$permissionConfig = file_get_contents($permissionConfigFile);
if ($permissionConfig === false) {
    fwrite(STDERR, "Error: unable to read $permissionConfigFile.\n");
    exit(1);
}
$permissionConfig = str_replace("'teams' => false,", "'teams' => true,", $permissionConfig);
$permissionConfig = str_replace("'team_foreign_key' => 'team_id',", "'team_foreign_key' => 'usim_unit_id',", $permissionConfig);
file_put_contents($permissionConfigFile, $permissionConfig);
echo "Teams support enabled in $permissionConfigFile\n";

// Install USIM dependencies and publish assets
run("composer require idei/usim -W");
run("php artisan usim:install");

// last step: instructions for the user
echo "\nProject Ready for USIM:\n";
echo "Start the server:\n";
echo "./start.sh [-r]\n";
echo "Note: -r, removes existing database and start fresh.\n";
