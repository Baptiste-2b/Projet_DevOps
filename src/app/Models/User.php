<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/** Accès à la table users. */
final class User
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return array{id: int, name: string, password_hash: string}|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    public function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE email = ?');
        $stmt->execute([$email]);
        return (bool) $stmt->fetchColumn();
    }

    /** Crée le compte et renvoie son identifiant. */
    public function create(string $name, string $email, string $password): int
    {
        $stmt = $this->db->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        return (int) $this->db->lastInsertId();
    }

    /** @return list<array{id: int, name: string, email: string}> */
    public function all(): array
    {
        $rows = $this->db->query('SELECT id, name, email FROM users ORDER BY name, email')->fetchAll();
        return array_map(static fn (array $u) => ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email']], $rows);
    }

    /**
     * Parmi les identifiants donnés, renvoie ceux qui ne correspondent à aucun compte.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function missingIds(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT id FROM users WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        $found = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        return array_values(array_diff($ids, $found));
    }
}
