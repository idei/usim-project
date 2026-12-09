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

// last step: instructions for the user
echo "\nProject Ready for USIM:\n";
echo "Start the server:\n";
echo "./start.sh [-r]\n";
echo "Note: -r, removes existing database and start fresh.\n";

// Next steps for the user to run manually
echo "\nNext steps:\n";
echo "1. Install USIM:\n";
echo "   php artisan usim:install\n";
echo "2. Start the server:\n";
echo "   php artisan serve\n";

echo "\n";

// Other options for starting the server
echo "\nOther options for starting the server:\n";
echo "1. Start the server with a fresh database:\n";
echo "   ./start.sh -r\n";
echo "2. Start the server without removing the existing database:\n";
echo "   ./start.sh\n";
echo "3. Reset database with a working server:\n";
echo "   ./reset.sh\n";
