<?php
declare(strict_types=1);

// Route de santé, servie sur /health (alias Apache, voir docker/apache.conf).
// 200 si l'application, la base ET le schéma attendu par ce code sont OK, 503 sinon.
// Utilisée par : HEALTHCHECK Docker, test d'intégration CI, vérification
// post-déploiement (avec retour automatique si 503) et Uptime Kuma.

use App\Core\Database;

define('APP_NO_SESSION', true);
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$body = ['status' => 'ok', 'version' => appVersion(), 'database' => 'ok', 'schema' => 'ok'];

try {
    // Même connexion que l'application : elle applique aussi les migrations (Schema::ensure).
    $pdo = Database::connection();
} catch (Throwable $e) {
    // On ne renvoie pas le message d'erreur : il peut contenir des détails internes.
    error_log('health: base injoignable: ' . $e->getMessage());
    $body = ['status' => 'error', 'version' => appVersion(), 'database' => 'unreachable', 'schema' => 'unknown'];
    http_response_code(503);
    echo json_encode($body), "\n";
    exit;
}

try {
    // Le schéma correspond-il à ce code ? (détecte un rollback vers une version incompatible)
    $pdo->query('SELECT id, title, description, column_id, priority, created_by FROM tasks LIMIT 0');
    $pdo->query('SELECT id, name FROM board_columns LIMIT 0');
    $pdo->query('SELECT task_id, user_id FROM task_assignees LIMIT 0');
} catch (Throwable $e) {
    error_log('health: schéma incompatible: ' . $e->getMessage());
    $body['status'] = 'error';
    $body['schema'] = 'mismatch';
    http_response_code(503);
}

echo json_encode($body), "\n";
