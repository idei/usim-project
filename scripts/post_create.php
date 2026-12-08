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

// Install USIM dependencies and publish assets
// (usim:install publishes and configures config/permission.php and its access tables)
run("composer require idei/usim -W");
run("php artisan usim:install");

// last step: instructions for the user
echo "\nProject Ready for USIM:\n";
echo "Start the server:\n";
echo "./start.sh [-r]\n";
echo "Note: -r, removes existing database and start fresh.\n";
