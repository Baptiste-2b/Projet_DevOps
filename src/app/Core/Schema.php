<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Garantit que le schéma attendu existe (init.sql le crée normalement au premier
 * démarrage) et met à niveau les bases créées par la toute première version de l'app.
 */
final class Schema
{
    public static function ensure(PDO $pdo): void
    {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(80) NOT NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS tasks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                description TEXT NULL,
                created_by INT NULL,
                assignee_id INT NULL,
                status ENUM('todo', 'in_progress', 'done') NOT NULL DEFAULT 'todo',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_tasks_created_by (created_by),
                INDEX idx_tasks_assignee_id (assignee_id),
                CONSTRAINT fk_tasks_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
                CONSTRAINT fk_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $taskColumns = $pdo->query('SHOW COLUMNS FROM tasks')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('created_by', $taskColumns, true)) {
            $pdo->exec(
                'ALTER TABLE tasks
                 ADD created_by INT NULL,
                 ADD INDEX idx_tasks_created_by (created_by),
                 ADD CONSTRAINT fk_tasks_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL'
            );
        }
        if (!in_array('assignee_id', $taskColumns, true)) {
            $pdo->exec(
                'ALTER TABLE tasks
                 ADD assignee_id INT NULL,
                 ADD INDEX idx_tasks_assignee_id (assignee_id),
                 ADD CONSTRAINT fk_tasks_assignee FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL'
            );
        }
    }
}
