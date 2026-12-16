<?php
declare(strict_types=1);

// Route de santé, servie sur /health (alias Apache, voir docker/apache.conf).
// 200 si l'application ET la base répondent, 503 sinon.
// Utilisée par : HEALTHCHECK Docker, test d'intégration CI, vérification
// post-déploiement et Uptime Kuma.
require __DIR__ . '/lib/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$body = ['status' => 'ok', 'version' => appVersion(), 'database' => 'ok'];

try {
    dbConnect()->query('SELECT 1')->fetchColumn();
} catch (Throwable $e) {
    // On ne renvoie pas le message d'erreur : il peut contenir des détails internes.
    error_log('health: base injoignable: ' . $e->getMessage());
    $body['status'] = 'error';
    $body['database'] = 'unreachable';
    http_response_code(503);
}

echo json_encode($body), "\n";
