<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\LoginThrottle;
use App\Core\Session;
use App\Models\User;
use App\Services\Security\BackupCodes;
use App\Services\Security\Password;
use App\Services\Security\Totp;

/**
 * Connexion en deux étapes : mot de passe, puis code 2FA (ou code de secours).
 */
final class AuthController
{
    /** Délai maximal entre le mot de passe et le code 2FA (secondes). */
    private const TWO_FA_DELAY = 300;

    public function showLogin(): void
    {
        if (Auth::check()) {
            redirect('/');
        }
        $expired = !empty($_SESSION['_expired']);
        unset($_SESSION['_expired']);
        view('auth/login', ['title' => 'Connexion', 'expired' => $expired], 'auth');
    }

    public function login(): void
    {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $_SESSION['_old'] = ['email' => $email];

        $wait = LoginThrottle::lockedFor($email);
        if ($wait > 0) {
            flash('error', "Trop de tentatives. Réessayez dans $wait min.");
            redirect('/login');
        }

        $user = User::findByEmail($email);
        // Même si l'e-mail n'existe pas, on calcule un hash pour ne pas révéler son existence par le temps de réponse.
        $hash = $user['password_hash'] ?? '$2y$10$biAPYBRew8TUgnLlsDMdgu6jmyEXfX5nFR942fVoo2QvJEY9Pe5I6';
        $valid = Password::verify($password, $hash) && $user !== null && $user['is_active'];

        if (!$valid) {
            LoginThrottle::fail($email);
            Audit::log('auth.login_failed', null, ['email' => $email], $user['id'] ?? null);
            flash('error', 'Identifiants incorrects.');
            redirect('/login');
        }

        if (Password::needsRehash($user['password_hash'])) {
            User::updatePasswordHash((int) $user['id'], $password);
        }
        unset($_SESSION['_old']);

        if (!$user['totp_enabled']) {
            // Cas anormal (2FA désactivée manuellement en base) : on connecte mais on prévient.
            LoginThrottle::success($email);
            Auth::login($user);
            flash('warn', 'La double authentification n\'est pas activée sur ce compte.');
            redirect('/');
        }

        Session::regenerate();
        $_SESSION['_2fa_pending'] = (int) $user['id'];
        $_SESSION['_2fa_started'] = time();
        redirect('/login/2fa');
    }

    public function showTwoFactor(): void
    {
        if ($this->pendingUser() === null) {
            redirect('/login');
        }
        view('auth/twofactor', ['title' => 'Double authentification'], 'auth');
    }

    public function verifyTwoFactor(): void
    {
        $user = $this->pendingUser();
        if ($user === null) {
            flash('error', 'Session expirée, reconnectez-vous.');
            redirect('/login');
        }

        $wait = LoginThrottle::lockedFor($user['email']);
        if ($wait > 0) {
            unset($_SESSION['_2fa_pending']);
            flash('error', "Trop de tentatives. Réessayez dans $wait min.");
            redirect('/login');
        }

        $code = trim((string) ($_POST['code'] ?? ''));
        $digits = preg_replace('/\D/', '', $code);
        $usedBackup = false;

        if (strlen($digits) === 6 && strlen(preg_replace('/[\s-]/', '', $code)) === 6) {
            $secret = User::totpSecret($user);
            $step = $secret ? Totp::verify($secret, $digits, $user['totp_last_step'] !== null ? (int) $user['totp_last_step'] : null) : null;
            $ok = $step !== null;
            if ($ok) {
                User::setTotpLastStep((int) $user['id'], $step);
            }
        } else {
            $ok = BackupCodes::consume((int) $user['id'], $code);
            $usedBackup = $ok;
        }

        if (!$ok) {
            LoginThrottle::fail($user['email'], '2fa');
            Audit::log('auth.2fa_failed', null, [], (int) $user['id']);
            flash('error', 'Code incorrect.');
            redirect('/login/2fa');
        }

        LoginThrottle::success($user['email']);
        Auth::login($user);
        if ($usedBackup) {
            $left = BackupCodes::remaining((int) $user['id']);
            Audit::log('auth.backup_code_used', null, ['remaining' => $left]);
            flash('warn', "Code de secours utilisé. Il vous en reste $left.");
        }
        redirect('/');
    }

    public function logout(): void
    {
        Auth::logout();
        Session::start();
        flash('ok', 'Vous êtes déconnecté.');
        redirect('/login');
    }

    /** Utilisateur ayant validé son mot de passe et en attente du code 2FA. */
    private function pendingUser(): ?array
    {
        $id = (int) ($_SESSION['_2fa_pending'] ?? 0);
        $started = (int) ($_SESSION['_2fa_started'] ?? 0);
        if ($id <= 0 || time() - $started > self::TWO_FA_DELAY) {
            unset($_SESSION['_2fa_pending'], $_SESSION['_2fa_started']);
            return null;
        }
        $user = User::find($id);
        return ($user && $user['is_active']) ? $user : null;
    }
}
