<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'driver' => Env::get('DB_CONNECTION', 'sqlite'),

    'sqlite' => Env::get('DB_DATABASE', 'storage/database.sqlite'),

    'mysql' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => Env::get('DB_PORT', '3306'),
        'database' => Env::get('DB_NAME', 'veltron'),
        'username' => Env::get('DB_USER', ''),
        'password' => Env::get('DB_PASS', ''),
    ],
];
