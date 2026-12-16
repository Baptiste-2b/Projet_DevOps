<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/** Tâches (table tasks) et leurs personnes assignées (table task_assignees). */
final class Task
{
    public const TITLE_MAX_LENGTH = 255;
    public const DESCRIPTION_MAX_LENGTH = 5000;
    public const DEFAULT_PRIORITY = 'medium';

    /** Niveaux d'importance, du moins au plus important. */
    public const PRIORITIES = [
        'low' => 'Faible',
        'medium' => 'Moyenne',
        'high' => 'Haute',
        'urgent' => 'Urgente',
    ];

    private const SELECT = 'SELECT t.id, t.title, t.description, t.column_id, t.priority,
                                   t.created_at, t.updated_at, t.created_by, creator.name AS creator_name
                            FROM tasks AS t
                            LEFT JOIN users AS creator ON creator.id = t.created_by';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array<string, mixed>> toutes les tâches, les plus récentes d'abord */
    public function all(): array
    {
        $rows = $this->db->query(self::SELECT . ' ORDER BY t.id DESC')->fetchAll();
        return $this->formatAll($rows);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE t.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->formatAll([$row])[0] : null;
    }

    public function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM tasks WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * @param array{title: string, description: ?string, column_id: int, priority: string, assignee_ids: list<int>} $data
     */
    public function create(array $data, int $createdBy): int
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                'INSERT INTO tasks (title, description, column_id, priority, created_by) VALUES (?, ?, ?, ?, ?)'
            )->execute([$data['title'], $data['description'], $data['column_id'], $data['priority'], $createdBy]);
            $id = (int) $this->db->lastInsertId();
            $this->replaceAssignees($id, $data['assignee_ids']);
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Modifie seulement les champs présents dans $data.
     *
     * @param array{title?: string, description?: ?string, column_id?: int, priority?: string, assignee_ids?: list<int>} $data
     */
    public function update(int $id, array $data): void
    {
        $this->db->beginTransaction();
        try {
            $fields = array_intersect_key($data, array_flip(['title', 'description', 'column_id', 'priority']));
            if ($fields) {
                $set = implode(', ', array_map(static fn (string $f) => "{$f} = ?", array_keys($fields)));
                $this->db->prepare("UPDATE tasks SET {$set} WHERE id = ?")
                    ->execute([...array_values($fields), $id]);
            }
            if (array_key_exists('assignee_ids', $data)) {
                $this->replaceAssignees($id, $data['assignee_ids']);
                // Changer uniquement les personnes assignées compte aussi comme une modification.
                $this->db->prepare('UPDATE tasks SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$id]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Supprime la tâche (ses assignations partent avec, par ON DELETE CASCADE) ; false si elle n'existait pas. */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM tasks WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** Convertit une date SQL (UTC) en ISO 8601, ex. 2026-12-16T14:05:37+00:00. */
    public static function isoDate(?string $value): ?string
    {
        return $value === null ? null
            : (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format(DATE_ATOM);
    }

    /** @param list<int> $userIds */
    private function replaceAssignees(int $taskId, array $userIds): void
    {
        $this->db->prepare('DELETE FROM task_assignees WHERE task_id = ?')->execute([$taskId]);
        $stmt = $this->db->prepare('INSERT INTO task_assignees (task_id, user_id) VALUES (?, ?)');
        foreach (array_unique($userIds) as $userId) {
            $stmt->execute([$taskId, $userId]);
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function formatAll(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $assignees = $this->assigneesByTask(array_column($rows, 'id'));

        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'column_id' => (int) $row['column_id'],
            'priority' => $row['priority'],
            'priority_label' => self::PRIORITIES[$row['priority']],
            'created_at' => self::isoDate($row['created_at']),
            'updated_at' => self::isoDate($row['updated_at']),
            'created_by' => $row['created_by'] === null ? null
                : ['id' => (int) $row['created_by'], 'name' => $row['creator_name']],
            'assignees' => $assignees[(int) $row['id']] ?? [],
        ], $rows);
    }

    /**
     * @param list<int|string> $taskIds
     * @return array<int, list<array{id: int, name: string, email: string}>>
     */
    private function assigneesByTask(array $taskIds): array
    {
        $placeholders = implode(', ', array_fill(0, count($taskIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT ta.task_id, u.id, u.name, u.email
             FROM task_assignees AS ta
             JOIN users AS u ON u.id = ta.user_id
             WHERE ta.task_id IN ({$placeholders})
             ORDER BY u.name, u.email"
        );
        $stmt->execute(array_values($taskIds));

        $byTask = [];
        foreach ($stmt as $row) {
            $byTask[(int) $row['task_id']][] = ['id' => (int) $row['id'], 'name' => $row['name'], 'email' => $row['email']];
        }
        return $byTask;
    }
}
