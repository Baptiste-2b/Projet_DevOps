<?php
declare(strict_types=1);

namespace App\Core;

/** Outils communs à tous les contrôleurs. */
abstract class Controller
{
    /** @param array<string, mixed> $data */
    protected function render(string $template, array $data = [], int $status = 200): void
    {
        http_response_code($status);
        echo View::render($template, $data + [
            'csrfToken' => Session::csrfToken(),
            'userName' => Session::userName(),
            'error' => '',
            'scripts' => [],
        ]);
    }

    protected function redirect(string $location): never
    {
        header('Location: ' . $location);
        exit;
    }

    /** @param array<string, mixed> $body */
    protected function json(array $body, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body);
        exit;
    }

    protected function input(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
    }

    /** Jeton CSRF d'un formulaire classique (champ caché csrf_token). */
    protected function hasValidFormCsrf(): bool
    {
        return Session::isValidCsrfToken($_POST['csrf_token'] ?? null);
    }

    /** Jeton CSRF d'une requête fetch (en-tête X-CSRF-Token). */
    protected function hasValidHeaderCsrf(): bool
    {
        return Session::isValidCsrfToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    }

    protected function requireLogin(): void
    {
        if (!Session::isLoggedIn()) {
            $this->redirect('/login');
        }
    }

    protected function requireGuest(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirect('/');
        }
    }
}
