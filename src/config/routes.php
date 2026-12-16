<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\TaskController;
use App\Core\Router;

/** @var Router $router */

// Tableau Kanban
$router->get('/', [TaskController::class, 'index']);
$router->post('/tasks', [TaskController::class, 'store']);
$router->post('/tasks/status', [TaskController::class, 'updateStatus']);

// Authentification
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->post('/logout', [AuthController::class, 'logout']);
