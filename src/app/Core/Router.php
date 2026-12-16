<?php
declare(strict_types=1);

namespace App\Core;

/** Associe une méthode HTTP + un chemin à une action de contrôleur. */
final class Router
{
    /** @var array<string, array<string, array{class-string, string}>> */
    private array $routes = ['GET' => [], 'POST' => []];

    /** @param array{class-string, string} $action */
    public function get(string $path, array $action): void
    {
        $this->routes['GET'][$path] = $action;
    }

    /** @param array{class-string, string} $action */
    public function post(string $path, array $action): void
    {
        $this->routes['POST'][$path] = $action;
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $action = $this->routes[strtoupper($method)][$path] ?? null;
        if ($action === null) {
            $allowed = array_keys(array_filter($this->routes, static fn (array $r) => isset($r[$path])));
            if ($allowed) {
                http_response_code(405);
                header('Allow: ' . implode(', ', $allowed));
                echo 'Méthode non autorisée';
            } else {
                http_response_code(404);
                echo 'Page introuvable';
            }
            return;
        }

        [$class, $methodName] = $action;
        (new $class())->$methodName();
    }
}
