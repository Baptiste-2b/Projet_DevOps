<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => getenv('DB_HOST') ?: 'db',
        'name' => getenv('DB_NAME') ?: 'task_db',
        'user' => getenv('DB_USER') ?: 'task_app',
        'password' => getenv('DB_PASSWORD') ?: 'task_app_password',
    ],
];
