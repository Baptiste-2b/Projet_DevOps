<?php
declare(strict_types=1);

use App\Core\Session;

define('APP_ROOT', dirname(__DIR__));

// Autoloader PSR-4 minimal : App\Foo\Bar => app/Foo/Bar.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/helpers.php';
// Connexion à la base (identifiants depuis l'environnement) et règles de
// validation partagées, couvertes par les tests PHPUnit.
require_once APP_ROOT . '/lib/db.php';
require_once APP_ROOT . '/lib/validation.php';

// /health définit APP_NO_SESSION : une sonde de supervision n'ouvre pas de session.
if (!defined('APP_NO_SESSION')) {
    Session::start();
}
