<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Accès à la configuration (config/config.php, hors du dossier public).
 * Lecture avec la notation pointée : Config::get('db.host').
 */
final class Config
{
    private static ?array $data = null;

    public static function path(): string
    {
        return BASE_PATH . '/config/config.php';
    }

    /** Fichier verrou créé à la fin de l'installation. */
    public static function lockPath(): string
    {
        return BASE_PATH . '/config/install.lock';
    }

    public static function isInstalled(): bool
    {
        return is_file(self::path()) && is_file(self::lockPath());
    }

    public static function load(): void
    {
        if (self::$data !== null) {
            return;
        }
        self::$data = is_file(self::path()) ? (array) require self::path() : [];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        $value = self::$data;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    /** Remplace la configuration en mémoire (utilisé par l'installateur). */
    public static function set(array $data): void
    {
        self::$data = $data;
    }

    /** Écrit le fichier config.php (installateur uniquement). */
    public static function write(array $data): bool
    {
        $php = "<?php\n// Généré par l'installateur de DG-Web Manager le " . date('d/m/Y H:i') . ".\n"
             . "// Ne pas publier ce fichier. Il doit rester hors du dossier public.\n"
             . 'return ' . var_export($data, true) . ";\n";
        $ok = file_put_contents(self::path(), $php, LOCK_EX) !== false;
        if ($ok) {
            @chmod(self::path(), 0600);
            self::$data = $data;
        }
        return $ok;
    }
}
