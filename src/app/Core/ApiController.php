<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Base des contrôleurs de l'API JSON (/api/...).
 * Réponses : {"success": true, "data": ...} ou {"success": false, "error": "...", "errors"?: {champ: message}}.
 */
abstract class ApiController extends Controller
{
    /** Exige une session ouverte ; pour une requête qui modifie des données, exige aussi l'en-tête X-CSRF-Token. */
    protected function guard(bool $modifiesData = false): void
    {
        if (!Session::isLoggedIn()) {
            $this->fail('Vous devez être connecté.', 401);
        }
        if ($modifiesData && !$this->hasValidHeaderCsrf()) {
            $this->fail('Jeton de sécurité invalide.', 403);
        }
    }

    /** @return array<string, mixed> le corps JSON de la requête (objet) */
    protected function body(): array
    {
        $raw = (string) file_get_contents('php://input');
        $data = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            $this->fail('Le corps de la requête doit être un objet JSON.', 400);
        }
        return $data;
    }

    protected function ok(mixed $data, int $status = 200): never
    {
        $this->json(['success' => true, 'data' => $data], $status);
    }

    /** @param array<string, string> $errors */
    protected function fail(string $error, int $status, array $errors = []): never
    {
        $body = ['success' => false, 'error' => $error];
        if ($errors) {
            $body['errors'] = $errors;
        }
        $this->json($body, $status);
    }
}
