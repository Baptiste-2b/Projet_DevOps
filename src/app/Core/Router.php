<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Associe une méthode HTTP + un chemin à une action de contrôleur.
 * Les segments {nom} sont des paramètres entiers transmis à l'action, ex. /api/tasks/{id}.
 */
final class Router
{
    private const METHODS = ['GET', 'POST', 'PATCH', 'DELETE'];

    /** @var array<string, array<string, array{class-string, string}>> */
    private array $routes = ['GET' => [], 'POST' => [], 'PATCH' => [], 'DELETE' => []];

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

    /** @param array{class-string, string} $action */
    public function patch(string $path, array $action): void
    {
        $this->routes['PATCH'][$path] = $action;
    }

    /** @param array{class-string, string} $action */
    public function delete(string $path, array $action): void
    {
        $this->routes['DELETE'][$path] = $action;
    }

    public function dispatch(string $method, string $uri): void
    {
        $method = strtoupper($method);
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $allowed = [];
        foreach (self::METHODS as $candidate) {
            foreach ($this->routes[$candidate] as $pattern => $action) {
                $params = $this->match($pattern, $path);
                if ($params === null) {
                    continue;
                }
                if ($candidate === $method) {
                    [$class, $methodName] = $action;
                    (new $class())->$methodName(...$params);
                    return;
                }
                $allowed[] = $candidate;
            }
        }

        $isApi = str_starts_with($path, '/api/');
        if ($allowed) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            $this->fail(405, 'Méthode non autorisée', $isApi);
        } else {
            $this->fail(404, 'Page introuvable', $isApi);
        }
    }

    /** @return list<int>|null les paramètres capturés, ou null si le chemin ne correspond pas */
    private function match(string $pattern, string $path): ?array
    {
        if (!str_contains($pattern, '{')) {
            return $pattern === $path ? [] : null;
        }
        $regex = '#^' . preg_replace('#\\\\\{[a-z_]+\\\\\}#', '([1-9][0-9]{0,9})', preg_quote($pattern, '#')) . '$#';
        if (!preg_match($regex, $path, $matches)) {
            return null;
        }
        return array_map('intval', array_slice($matches, 1));
    }

    private function fail(int $status, string $message, bool $json): void
    {
        http_response_code($status);
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => $message]);
        } else {
            echo $message;
        }
    }
}
