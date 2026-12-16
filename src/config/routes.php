<?php
declare(strict_types=1);

use App\Controllers\Api;
use App\Controllers\AuthController;
use App\Controllers\TaskController;
use App\Core\Router;

/** @var Router $router */

// Pages HTML
$router->get('/', [TaskController::class, 'index']);
$router->post('/tasks', [TaskController::class, 'store']);
$router->post('/tasks/status', [TaskController::class, 'updateStatus']);
$router->post('/tasks/{id}/delete', [TaskController::class, 'destroy']);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->post('/logout', [AuthController::class, 'logout']);

// API JSON pour le front (documentation : docs/API_FRONTEND.md)
$router->get('/api/me', [Api\SessionController::class, 'me']);
$router->get('/api/board', [Api\BoardController::class, 'show']);
$router->get('/api/users', [Api\BoardController::class, 'users']);
$router->get('/api/priorities', [Api\BoardController::class, 'priorities']);

$router->get('/api/columns', [Api\ColumnController::class, 'index']);
$router->post('/api/columns', [Api\ColumnController::class, 'store']);
$router->patch('/api/columns/{id}', [Api\ColumnController::class, 'update']);
$router->delete('/api/columns/{id}', [Api\ColumnController::class, 'destroy']);

$router->get('/api/tasks', [Api\TaskController::class, 'index']);
$router->post('/api/tasks', [Api\TaskController::class, 'store']);
$router->get('/api/tasks/{id}', [Api\TaskController::class, 'show']);
$router->patch('/api/tasks/{id}', [Api\TaskController::class, 'update']);
$router->delete('/api/tasks/{id}', [Api\TaskController::class, 'destroy']);
