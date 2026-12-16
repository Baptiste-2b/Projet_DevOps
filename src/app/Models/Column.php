<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/** Colonnes du tableau Kanban (table board_columns), triées par position (0 = la plus à gauche). */
final class Column
{
    public const NAME_MAX_LENGTH = 80;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return list<array{id: int, name: string, position: int, task_count: int, created_at: string}> */
    public function all(): array
    {
        $rows = $this->db->query(
            'SELECT c.id, c.name, c.position, c.created_at, COUNT(t.id) AS task_count
             FROM board_columns AS c
             LEFT JOIN tasks AS t ON t.column_id = c.id
             GROUP BY c.id, c.name, c.position, c.created_at
             ORDER BY c.position, c.id'
        )->fetchAll();
        return array_map([self::class, 'format'], $rows);
    }

    /** @return array{id: int, name: string, position: int, task_count: int, created_at: string}|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT c.id, c.name, c.position, c.created_at,
                    (SELECT COUNT(*) FROM tasks WHERE column_id = c.id) AS task_count
             FROM board_columns AS c WHERE c.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? self::format($row) : null;
    }

    public function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM board_columns WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    /** Colonne la plus à gauche : destination par défaut des nouvelles tâches. */
    public function firstId(): ?int
    {
        $id = $this->db->query('SELECT id FROM board_columns ORDER BY position, id LIMIT 1')->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM board_columns')->fetchColumn();
    }

    /** Crée une colonne, à la fin du tableau ou à la position demandée ; renvoie son id. */
    public function create(string $name, ?int $position = null): int
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO board_columns (name, position) VALUES (?, ?)')
                ->execute([$name, PHP_INT_MAX >> 33]);
            $id = (int) $this->db->lastInsertId();
            $this->placeAt($id, $position);
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Renomme et/ou déplace une colonne (null = inchangé). */
    public function update(int $id, ?string $name, ?int $position): void
    {
        $this->db->beginTransaction();
        try {
            if ($name !== null) {
                $this->db->prepare('UPDATE board_columns SET name = ? WHERE id = ?')->execute([$name, $id]);
            }
            if ($position !== null) {
                $this->placeAt($id, $position);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Supprime une colonne ; ses tâches éventuelles sont d'abord déplacées vers $moveTasksTo. */
    public function delete(int $id, ?int $moveTasksTo = null): void
    {
        $this->db->beginTransaction();
        try {
            if ($moveTasksTo !== null) {
                $this->db->prepare('UPDATE tasks SET column_id = ? WHERE column_id = ?')->execute([$moveTasksTo, $id]);
            }
            $this->db->prepare('DELETE FROM board_columns WHERE id = ?')->execute([$id]);
            $this->renumber($this->orderedIds());
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Place la colonne à l'index demandé (borné) et renumérote toutes les positions 0..n-1. */
    private function placeAt(int $id, ?int $position): void
    {
        $ids = array_values(array_filter($this->orderedIds(), static fn (int $other) => $other !== $id));
        $index = $position === null ? count($ids) : max(0, min($position, count($ids)));
        array_splice($ids, $index, 0, [$id]);
        $this->renumber($ids);
    }

    /** @return list<int> */
    private function orderedIds(): array
    {
        return array_map('intval', $this->db->query('SELECT id FROM board_columns ORDER BY position, id')
            ->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @param list<int> $ids */
    private function renumber(array $ids): void
    {
        $stmt = $this->db->prepare('UPDATE board_columns SET position = ? WHERE id = ?');
        foreach ($ids as $position => $id) {
            $stmt->execute([$position, $id]);
        }
    }

    /** @param array<string, mixed> $row */
    private static function format(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'position' => (int) $row['position'],
            'task_count' => (int) $row['task_count'],
            'created_at' => Task::isoDate($row['created_at']),
        ];
    }
}
