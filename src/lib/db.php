<?php
declare(strict_types=1);

/**
 * Connexion à la base, partagée par l'application et la route /health.
 * Les identifiants viennent UNIQUEMENT de l'environnement (docker compose + .env
 * en local, GitHub Secrets au déploiement) : aucun mot de passe par défaut ici.
 */
function dbConnect(): PDO
{
    $host = getenv('DB_HOST') ?: 'db';
    $name = getenv('DB_NAME') ?: 'task_db';
    $user = getenv('DB_USER') ?: 'task_app';
    $password = getenv('DB_PASSWORD');
    if ($password === false || $password === '') {
        throw new RuntimeException('DB_PASSWORD n’est pas défini (voir .env.example).');
    }

    return new PDO(
        "mysql:host={$host};dbname={$name};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 3,
        ]
    );
}

/** Version déployée, injectée au build de l'image (ARG APP_VERSION). */
function appVersion(): string
{
    return getenv('APP_VERSION') ?: 'dev';
}
