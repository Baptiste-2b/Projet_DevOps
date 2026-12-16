<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Garantit que le schéma attendu existe (init.sql le crée normalement au premier
 * démarrage) et met à niveau les bases créées par les versions précédentes :
 *  - v1 : tasks.status (ENUM fixe) et tasks.assignee_id (une seule personne) ;
 *  - v2 : colonnes de tableau en base (board_columns) et assignations multiples (task_assignees).
 * Chaque étape est idempotente : elle ne fait rien si la base est déjà à jour.
 */
final class Schema
{
    /** Colonnes créées par défaut ; l'ordre correspond aux anciens statuts todo / in_progress / done. */
    public const DEFAULT_COLUMNS = ['À faire · Backlog', 'En cours', 'Terminé'];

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
            "CREATE TABLE IF NOT EXISTS board_columns (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(80) NOT NULL,
                position INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_board_columns_position (position)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        if ((int) $pdo->query('SELECT COUNT(*) FROM board_columns')->fetchColumn() === 0) {
            $stmt = $pdo->prepare('INSERT INTO board_columns (name, position) VALUES (?, ?)');
            foreach (self::DEFAULT_COLUMNS as $position => $name) {
                $stmt->execute([$name, $position]);
            }
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS tasks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                description TEXT NULL,
                column_id INT NOT NULL,
                priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
                created_by INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_tasks_column_id (column_id),
                INDEX idx_tasks_created_by (created_by),
                CONSTRAINT fk_tasks_column FOREIGN KEY (column_id) REFERENCES board_columns(id),
                CONSTRAINT fk_tasks_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS task_assignees (
                task_id INT NOT NULL,
                user_id INT NOT NULL,
                PRIMARY KEY (task_id, user_id),
                INDEX idx_task_assignees_user (user_id),
                CONSTRAINT fk_task_assignees_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
                CONSTRAINT fk_task_assignees_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        self::upgradeTasks($pdo);
    }

    /** Met à niveau une table tasks créée par une version précédente de l'application. */
    private static function upgradeTasks(PDO $pdo): void
    {
        $columns = $pdo->query('SHOW COLUMNS FROM tasks')->fetchAll(PDO::FETCH_COLUMN);
        $has = static fn (string $column): bool => in_array($column, $columns, true);

        if (!$has('created_by')) {
            $pdo->exec(
                'ALTER TABLE tasks
                 ADD created_by INT NULL,
                 ADD INDEX idx_tasks_created_by (created_by),
                 ADD CONSTRAINT fk_tasks_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL'
            );
        }

        if (!$has('column_id')) {
            $pdo->exec('ALTER TABLE tasks ADD column_id INT NULL AFTER description');
            $firstColumnId = (int) $pdo->query('SELECT id FROM board_columns ORDER BY position, id LIMIT 1')->fetchColumn();
            if ($has('status')) {
                // Ancien statut => colonne de même rang (todo = 1re, in_progress = 2e, done = 3e).
                $columnIds = $pdo->query('SELECT id FROM board_columns ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN);
                $stmt = $pdo->prepare('UPDATE tasks SET column_id = ? WHERE status = ?');
                foreach (['todo', 'in_progress', 'done'] as $rank => $status) {
                    $stmt->execute([(int) ($columnIds[$rank] ?? $firstColumnId), $status]);
                }
            }
            $pdo->prepare('UPDATE tasks SET column_id = ? WHERE column_id IS NULL')->execute([$firstColumnId]);
            $pdo->exec(
                'ALTER TABLE tasks
                 MODIFY column_id INT NOT NULL,
                 ADD INDEX idx_tasks_column_id (column_id),
                 ADD CONSTRAINT fk_tasks_column FOREIGN KEY (column_id) REFERENCES board_columns(id)'
            );
        }
        if ($has('status')) {
            $pdo->exec('ALTER TABLE tasks DROP COLUMN status');
        }

        if ($has('assignee_id')) {
            $pdo->exec(
                'INSERT IGNORE INTO task_assignees (task_id, user_id)
                 SELECT id, assignee_id FROM tasks WHERE assignee_id IS NOT NULL'
            );
            foreach (self::foreignKeysOn($pdo, 'tasks', 'assignee_id') as $constraint) {
                $pdo->exec("ALTER TABLE tasks DROP FOREIGN KEY `{$constraint}`");
            }
            $pdo->exec('ALTER TABLE tasks DROP COLUMN assignee_id');
        }

        if (!$has('priority')) {
            $pdo->exec(
                "ALTER TABLE tasks
                 ADD priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium' AFTER column_id"
            );
        }
        if (!$has('updated_at')) {
            $pdo->exec(
                'ALTER TABLE tasks
                 ADD updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at'
            );
            $pdo->exec('UPDATE tasks SET updated_at = created_at');
        }
    }

    /** @return list<string> noms des clés étrangères posées sur une colonne */
    private static function foreignKeysOn(PDO $pdo, string $table, string $column): array
    {
        $stmt = $pdo->prepare(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL'
        );
        $stmt->execute([$table, $column]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
