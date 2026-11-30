<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * Connexion PDO unique + raccourcis pour les requêtes préparées.
 * Toutes les requêtes passent par des paramètres liés : jamais de concaténation de valeurs.
 */
final class Database
{
    private static ?PDO $pdo = null;

    /** Ouvre une connexion à partir d'un tableau de paramètres (utile pour tester dans l'installateur). */
    public static function connect(array $db): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            (int) ($db['port'] ?? 3306),
            $db['name'],
            $db['charset'] ?? 'utf8mb4'
        );
        $pdo = new PDO($dsn, $db['user'], $db['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        // On aligne le fuseau de MySQL sur celui de PHP (La Réunion : +04:00, pas d'heure d'été)
        $pdo->exec("SET time_zone = '" . date('P') . "'");
        return $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect((array) Config::get('db'));
        }
        return self::$pdo;
    }

    public static function setPdo(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** Une seule ligne, ou null. */
    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** Première colonne de la première ligne. */
    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Exécute et renvoie le nombre de lignes affectées. */
    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    /** INSERT à partir d'un tableau colonne => valeur, renvoie l'id créé. */
    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        foreach ($cols as $c) {
            self::assertIdentifier($c);
        }
        self::assertIdentifier($table);
        $sql = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', $cols),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        self::query($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    /** UPDATE ... WHERE id = ? à partir d'un tableau colonne => valeur. */
    public static function update(string $table, int $id, array $data): int
    {
        self::assertIdentifier($table);
        $sets = [];
        foreach (array_keys($data) as $c) {
            self::assertIdentifier($c);
            $sets[] = "`$c` = ?";
        }
        $params = array_values($data);
        $params[] = $id;
        return self::execute(sprintf('UPDATE `%s` SET %s WHERE id = ?', $table, implode(', ', $sets)), $params);
    }

    /** Les noms de tables/colonnes ne peuvent pas être liés : on les valide strictement. */
    private static function assertIdentifier(string $name): void
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException('Identifiant SQL invalide : ' . $name);
        }
    }
}
