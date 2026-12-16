<?php
declare(strict_types=1);

// Point d'entrée unique (front controller) : toutes les requêtes passent ici.
use App\Core\Router;

require __DIR__ . '/app/bootstrap.php';

$router = new Router();
require APP_ROOT . '/config/routes.php';

$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
