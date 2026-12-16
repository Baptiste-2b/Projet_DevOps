<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/** Fournit une connexion PDO unique, ouverte à la première utilisation. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $config = require APP_ROOT . '/config/config.php';
            $db = $config['db'];
            self::$pdo = new PDO(
                "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4",
                $db['user'],
                $db['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
            Schema::ensure(self::$pdo);
        }
        return self::$pdo;
    }
}
