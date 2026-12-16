<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/** Accès à la table tasks. */
final class Task
{
    /** Statuts possibles, dans l'ordre des colonnes du tableau. */
    public const STATUSES = [
        'todo' => 'À faire · Backlog',
        'in_progress' => 'En cours',
        'done' => 'Terminé',
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public static function isValidStatus(mixed $status): bool
    {
        return is_string($status) && array_key_exists($status, self::STATUSES);
    }

    /**
     * Toutes les tâches, les plus récentes d'abord, rangées par statut.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function allGroupedByStatus(): array
    {
        $grouped = array_fill_keys(array_keys(self::STATUSES), []);
        $stmt = $this->db->query(
            'SELECT tasks.id, tasks.title, tasks.description, tasks.status, tasks.created_at,
                    creator.name AS creator_name, assignee.name AS assignee_name
             FROM tasks
             LEFT JOIN users AS creator ON creator.id = tasks.created_by
             LEFT JOIN users AS assignee ON assignee.id = tasks.assignee_id
             ORDER BY tasks.id DESC'
        );
        while ($row = $stmt->fetch()) {
            $grouped[$row['status']][] = $row;
        }
        return $grouped;
    }

    public function create(string $title, ?string $description, int $createdBy, ?int $assigneeId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO tasks (title, description, created_by, assignee_id) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$title, $description, $createdBy, $assigneeId]);
        return (int) $this->db->lastInsertId();
    }

    public function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM tasks WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    /** Change le statut ; renvoie false si la tâche n'existe pas. */
    public function updateStatus(int $id, string $status): bool
    {
        $stmt = $this->db->prepare('UPDATE tasks SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
        // rowCount vaut 0 aussi quand le statut est inchangé : on vérifie l'existence.
        return $stmt->rowCount() > 0 || $this->exists($id);
    }
}
