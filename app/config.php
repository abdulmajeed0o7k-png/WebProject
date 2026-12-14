<?php
declare(strict_types=1);

$config = [
    'host' => getenv('MYFKLAB_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('MYFKLAB_DB_PORT') ?: '3306',
    'database' => getenv('MYFKLAB_DB_NAME') ?: 'myfklab',
    'user' => getenv('MYFKLAB_DB_USER') ?: 'root',
    'password' => getenv('MYFKLAB_DB_PASSWORD') ?: '',
    // Private uploads. On a host, point this outside the public web root.
    'storage' => getenv('MYFKLAB_STORAGE_PATH') ?: dirname(__DIR__) . '/storage',
];

$local = __DIR__ . '/config.local.php';
return is_file($local) ? array_replace($config, require $local) : $config;
