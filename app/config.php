<?php
declare(strict_types=1);

$config = [
    'host' => getenv('MYFKLAB_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('MYFKLAB_DB_PORT') ?: '3306',
    'database' => getenv('MYFKLAB_DB_NAME') ?: 'myfklab',
    'user' => getenv('MYFKLAB_DB_USER') ?: 'root',
    'password' => getenv('MYFKLAB_DB_PASSWORD') ?: '',
];

$local = __DIR__ . '/config.local.php';
return is_file($local) ? array_replace($config, require $local) : $config;
