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
            // Identifiants lus dans l'environnement, sans valeur par défaut (lib/db.php)
            self::$pdo = \dbConnect();
            // Les dates sont lues et écrites en UTC ; l'API les renvoie au format ISO 8601.
            self::$pdo->exec("SET time_zone = '+00:00'");
            Schema::ensure(self::$pdo);
        }
        return self::$pdo;
    }
}
