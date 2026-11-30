<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Applique les migrations SQL numérotées du dossier migrations/ (001_xxx.sql, 002_xxx.sql…).
 * Chaque fichier n'est exécuté qu'une fois ; les versions appliquées sont notées dans schema_migrations.
 */
final class Migrator
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return string[] liste des migrations appliquées pendant cet appel */
    public function run(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(64) NOT NULL PRIMARY KEY,
                applied_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $done = $this->pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

        $applied = [];
        foreach ($this->pending($done) as $version => $file) {
            foreach ($this->split((string) file_get_contents($file)) as $statement) {
                $this->pdo->exec($statement);
            }
            $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, NOW())');
            $stmt->execute([$version]);
            $applied[] = $version;
        }
        return $applied;
    }

    /** Migrations présentes sur le disque mais pas encore appliquées, dans l'ordre. */
    public function pending(array $done): array
    {
        $files = glob(BASE_PATH . '/migrations/[0-9][0-9][0-9]_*.sql') ?: [];
        sort($files, SORT_STRING);
        $list = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (!in_array($version, $done, true)) {
                $list[$version] = $file;
            }
        }
        return $list;
    }

    /**
     * Découpe un fichier SQL en requêtes. Règle simple : une requête se termine par « ; » en fin de ligne.
     * Les lignes de commentaire « -- » sont ignorées.
     */
    private function split(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql),
            static fn (string $l): bool => !str_starts_with(ltrim($l), '--')
        );
        $parts = preg_split('/;\s*$/m', implode("\n", $lines));
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
    }
}
