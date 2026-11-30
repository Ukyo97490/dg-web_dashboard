<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Limitation des tentatives de connexion.
 * Après N échecs (5 par défaut) dans la fenêtre de blocage (15 min par défaut),
 * pour une même IP OU un même e-mail, toute tentative est refusée jusqu'à la fin du blocage.
 * Les échecs de code 2FA comptent aussi (sinon on pourrait deviner le code à l'infini).
 */
final class LoginThrottle
{
    /** Minutes restantes de blocage, ou 0 si la tentative est autorisée. */
    public static function lockedFor(string $email): int
    {
        $max   = (int) Config::get('security.login_max_fails', 5);
        $lock  = (int) Config::get('security.login_lock_minutes', 15) * 60;
        $since = date('Y-m-d H:i:s', time() - $lock);
        $email = mb_strtolower(trim($email));

        foreach ([['ip', client_ip()], ['email', $email]] as [$col, $val]) {
            if ($val === '') {
                continue;
            }
            // $col vaut uniquement 'ip' ou 'email' (valeurs fixées ci-dessus), pas de saisie utilisateur.
            $row = Database::fetch(
                "SELECT COUNT(*) AS n, MAX(attempted_at) AS last FROM login_attempts
                 WHERE success = 0 AND attempted_at >= ? AND $col = ?",
                [$since, $val]
            );
            if ((int) $row['n'] >= $max) {
                // Le blocage court à partir du dernier échec
                return max(1, (int) ceil((strtotime($row['last']) + $lock - time()) / 60));
            }
        }
        return 0;
    }

    public static function fail(string $email, string $stage = 'password'): void
    {
        Database::insert('login_attempts', [
            'ip'           => client_ip(),
            'email'        => mb_substr(mb_strtolower(trim($email)), 0, 190),
            'stage'        => $stage,
            'success'      => 0,
            'attempted_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Connexion réussie : on efface les échecs de cette IP et de cet e-mail. */
    public static function success(string $email): void
    {
        $email = mb_strtolower(trim($email));
        Database::execute('DELETE FROM login_attempts WHERE success = 0 AND (ip = ? OR email = ?)', [client_ip(), $email]);
    }
}
