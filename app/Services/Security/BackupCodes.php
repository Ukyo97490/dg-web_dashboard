<?php
declare(strict_types=1);

namespace App\Services\Security;

use App\Core\Database;

/**
 * Codes de secours de la double authentification.
 * 10 codes à usage unique (format XXXX-XXXX), stockés hashés : on ne peut que les vérifier, pas les relire.
 */
final class BackupCodes
{
    // Alphabet sans caractères ambigus (pas de 0/O, 1/I/L)
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Génère 10 nouveaux codes, remplace les anciens et renvoie les codes en clair (affichés une seule fois). */
    public static function regenerate(int $userId): array
    {
        Database::execute('DELETE FROM user_backup_codes WHERE user_id = ?', [$userId]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $raw = '';
            for ($j = 0; $j < 8; $j++) {
                $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = substr($raw, 0, 4) . '-' . substr($raw, 4);
            $codes[] = $code;
            Database::insert('user_backup_codes', [
                'user_id'    => $userId,
                'code_hash'  => password_hash(self::normalize($code), PASSWORD_DEFAULT),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        return $codes;
    }

    /** Vérifie un code de secours ; s'il est bon, il est consommé (inutilisable ensuite). */
    public static function consume(int $userId, string $code): bool
    {
        $code = self::normalize($code);
        if (strlen($code) !== 8) {
            return false;
        }
        $rows = Database::fetchAll(
            'SELECT id, code_hash FROM user_backup_codes WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );
        foreach ($rows as $row) {
            if (password_verify($code, $row['code_hash'])) {
                Database::execute('UPDATE user_backup_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
                return true;
            }
        }
        return false;
    }

    public static function remaining(int $userId): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM user_backup_codes WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );
    }

    private static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
