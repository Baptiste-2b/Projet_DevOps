<?php
declare(strict_types=1);

// Amorce des tests : autoloader de l'application et règles partagées,
// sans session ni connexion à la base (les tests unitaires n'en ont pas besoin).
define('APP_ROOT', dirname(__DIR__) . '/src');

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (str_starts_with($class, $prefix)) {
        $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require_once APP_ROOT . '/lib/validation.php';
