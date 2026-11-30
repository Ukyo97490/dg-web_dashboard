<?php
/**
 * Installateur web de DG-Web Manager.
 *
 * Étapes :
 *  1. checks   — vérification des prérequis (PHP, extensions, droits d'écriture)
 *  2. database — connexion MySQL, écriture de config/config.php, clé maîtresse, création des tables
 *  3. admin    — création du compte administrateur
 *  4. totp     — activation obligatoire de la double authentification (QR code)
 *  5. codes    — affichage des codes de secours, puis verrouillage définitif (config/install.lock)
 *
 * Sécurité : la progression est mémorisée dans la session de la personne qui installe.
 * Reprendre une installation interrompue oblige à ressaisir les accès MySQL (preuve de légitimité).
 */
declare(strict_types=1);

use App\Core\App;
use App\Core\Audit;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Migrator;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\User;
use App\Services\Security\BackupCodes;
use App\Services\Security\Crypto;
use App\Services\Security\Password;
use App\Services\Security\QrCode;
use App\Services\Security\Totp;

final class Installer
{
    /** Dossiers qui doivent exister et être accessibles en écriture. */
    private const DIRS = [
        'config', 'storage', 'storage/backups', 'storage/logs', 'storage/locks',
        'storage/integrity', 'storage/tmp', 'storage/sessions', 'storage/thumbs',
    ];

    private const STEPS = ['checks', 'database', 'admin', 'totp', 'codes'];

    public function run(): void
    {
        foreach (self::DIRS as $dir) {
            if (!is_dir(BASE_PATH . '/' . $dir)) {
                @mkdir(BASE_PATH . '/' . $dir, 0700, true);
            }
        }
        App::boot();
        Response::securityHeaders();

        // Verrou : une fois installé, l'installateur refuse de se relancer.
        if (Config::isInstalled()) {
            http_response_code(403);
            View::render('install/locked', ['title' => 'Installation terminée'], 'auth');
            return;
        }

        Session::start();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Csrf::verify();
        }

        // Jeton d'installation : sans lui, personne d'autre que vous ne peut lancer l'installation
        // (le dashboard est en ligne avant d'être installé).
        if (empty($_SESSION['install']['token_ok'])) {
            $this->stepToken();
            return;
        }

        $step = (string) ($_GET['step'] ?? 'checks');
        if (!in_array($step, self::STEPS, true)) {
            $step = 'checks';
        }
        $this->guard($step);
        match ($step) {
            'checks'   => $this->stepChecks(),
            'database' => $this->stepDatabase(),
            'admin'    => $this->stepAdmin(),
            'totp'     => $this->stepTotp(),
            'codes'    => $this->stepCodes(),
        };
    }

    /** Empêche de sauter une étape. */
    private function guard(string $step): void
    {
        $s = $_SESSION['install'] ?? [];
        $required = [
            'database' => $this->checksPass(),
            'admin'    => !empty($s['db']),
            'totp'     => !empty($s['db']) && !empty($s['uid']),
            'codes'    => !empty($s['db']) && !empty($s['codes']),
        ];
        if (isset($required[$step]) && !$required[$step]) {
            $this->go('checks');
        }
        if (!empty($s['db'])) {
            Database::setPdo(Database::connect((array) Config::get('db')));
        }
    }

    private function go(string $step): never
    {
        header('Location: ' . url('install.php?step=' . $step), true, 303);
        exit;
    }

    private function render(string $view, array $data = []): void
    {
        $step = array_search(substr($view, 8), self::STEPS, true);
        View::render($view, $data + ['title' => 'Installation', 'stepIndex' => (int) $step, 'stepCount' => count(self::STEPS)], 'auth');
    }

    // ------------------------------------------------------------------ 0. jeton d'installation

    public static function tokenPath(): string
    {
        return BASE_PATH . '/config/install.token';
    }

    /**
     * Le fichier config/install.token (hors public, déposé par FTP) contient un jeton aléatoire.
     * Il faut le saisir pour accéder à l'installateur.
     */
    private function stepToken(): void
    {
        $file = self::tokenPath();
        $token = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if (strlen($token) < 24) {
            View::render('install/token', ['title' => 'Installation', 'missing' => true], 'auth');
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (hash_equals($token, trim((string) ($_POST['token'] ?? '')))) {
                Session::regenerate();
                $_SESSION['install'] = ['token_ok' => true];
                $this->go('checks');
            }
            usleep(500000); // ralentit les essais au hasard
            flash('error', "Jeton d'installation incorrect.");
        }
        View::render('install/token', ['title' => 'Installation', 'missing' => false], 'auth');
    }

    // ------------------------------------------------------------------ 1. prérequis

    /** @return array<int, array{label:string, ok:bool, value:string, required:bool}> */
    private function checks(): array
    {
        $c = [];
        $c[] = ['label' => 'PHP 8.2 ou supérieur', 'ok' => PHP_VERSION_ID >= 80200, 'value' => PHP_VERSION, 'required' => true];
        foreach (['pdo_mysql' => true, 'openssl' => true, 'mbstring' => true, 'json' => true, 'curl' => true, 'zlib' => true, 'sodium' => false, 'zip' => false] as $ext => $req) {
            $c[] = [
                'label' => 'Extension ' . $ext . ($req ? '' : ' (recommandée)'),
                'ok' => extension_loaded($ext),
                'value' => extension_loaded($ext) ? 'présente' : 'absente',
                'required' => $req,
            ];
        }
        $c[] = ['label' => 'Hachage Argon2id (sinon bcrypt)', 'ok' => defined('PASSWORD_ARGON2ID'), 'value' => defined('PASSWORD_ARGON2ID') ? 'Argon2id' : 'bcrypt', 'required' => false];
        foreach (self::DIRS as $dir) {
            $ok = is_dir(BASE_PATH . '/' . $dir) && is_writable(BASE_PATH . '/' . $dir);
            $c[] = ['label' => 'Écriture dans ' . $dir . '/', 'ok' => $ok, 'value' => $ok ? 'OK' : 'refusée', 'required' => true];
        }
        $c[] = ['label' => 'Connexion HTTPS', 'ok' => is_https(), 'value' => is_https() ? 'oui' : 'non', 'required' => false];

        // La racine web doit être public/ : sinon config/ et storage/ seraient exposés.
        $docRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '';
        $publicOk = $docRoot !== '' && $docRoot === realpath(BASE_PATH . '/public');
        $c[] = ['label' => 'Racine du site = dossier public/', 'ok' => $publicOk, 'value' => $publicOk ? 'OK' : 'à vérifier', 'required' => false];
        return $c;
    }

    private function checksPass(): bool
    {
        foreach ($this->checks() as $check) {
            if ($check['required'] && !$check['ok']) {
                return false;
            }
        }
        return true;
    }

    private function stepChecks(): void
    {
        $this->render('install/checks', ['checks' => $this->checks(), 'canContinue' => $this->checksPass(), 'wide' => true]);
    }

    // ------------------------------------------------------------------ 2. base de données

    private function stepDatabase(): void
    {
        $defaults = (array) Config::get('db', []);
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $form = [
            'host'    => (string) ($defaults['host'] ?? 'localhost'),
            'port'    => (string) ($defaults['port'] ?? '3306'),
            'name'    => (string) ($defaults['name'] ?? ''),
            'user'    => (string) ($defaults['user'] ?? ''),
            'app_url' => (string) Config::get('app_url', (is_https() ? 'https://' : 'http://') . $host),
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach (['host', 'port', 'name', 'user', 'app_url'] as $k) {
                $form[$k] = trim((string) ($_POST[$k] ?? ''));
            }
            $db = [
                'host' => $form['host'], 'port' => (int) $form['port'], 'name' => $form['name'],
                'user' => $form['user'], 'password' => (string) ($_POST['password'] ?? ''), 'charset' => 'utf8mb4',
            ];
            $error = null;
            if ($db['host'] === '' || $db['name'] === '' || $db['user'] === '') {
                $error = 'Hôte, nom de base et utilisateur sont obligatoires.';
            } elseif (!filter_var($form['app_url'], FILTER_VALIDATE_URL)) {
                $error = "L'URL du dashboard est invalide.";
            }

            if ($error === null) {
                try {
                    $pdo = Database::connect($db);
                    Database::setPdo($pdo);

                    $config = [
                        'env'       => 'production',
                        'app_url'   => rtrim($form['app_url'], '/'),
                        'base_path' => '',
                        'timezone'  => 'Indian/Reunion',
                        'db'        => $db,
                        'security'  => ['session_idle' => 1800, 'login_max_fails' => 5, 'login_lock_minutes' => 15],
                    ];
                    if (!Config::write($config)) {
                        throw new RuntimeException('Impossible d\'écrire config/config.php (droits d\'écriture).');
                    }
                    if (!Crypto::generateKey()) {
                        throw new RuntimeException('Impossible de créer config/master.key (droits d\'écriture).');
                    }
                    $applied = (new Migrator($pdo))->run();

                    $_SESSION['install']['db'] = true;
                    flash('ok', $applied
                        ? 'Base connectée. Tables créées : ' . implode(', ', $applied) . '.'
                        : 'Base connectée. Les tables existaient déjà.');
                    $this->go('admin');
                } catch (PDOException $e) {
                    $error = 'Connexion MySQL impossible : ' . $e->getMessage();
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
            flash('error', $error);
        }
        $this->render('install/database', ['form' => $form]);
    }

    // ------------------------------------------------------------------ 3. administrateur

    private function stepAdmin(): void
    {
        $form = ['name' => '', 'email' => ''];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $form['name'] = trim((string) ($_POST['name'] ?? ''));
            $form['email'] = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');

            $error = null;
            if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
                $error = 'Adresse e-mail invalide.';
            } elseif (($pwdError = Password::validate($password)) !== null) {
                $error = $pwdError;
            } elseif (!hash_equals($password, $confirm)) {
                $error = 'Les deux mots de passe ne correspondent pas.';
            }

            if ($error === null) {
                // Installation non terminée : un éventuel compte d'une tentative précédente est remplacé.
                Database::execute('DELETE FROM users');
                $uid = User::create($form['email'], $form['name'], $password);
                $_SESSION['install']['uid'] = $uid;
                $_SESSION['install']['totp'] = Totp::generateSecret();
                Audit::log('install.admin_created', null, ['email' => $form['email']], $uid);
                $this->go('totp');
            }
            flash('error', $error);
        }
        $this->render('install/admin', ['form' => $form, 'existing' => User::count()]);
    }

    // ------------------------------------------------------------------ 4. double authentification

    private function stepTotp(): void
    {
        $uid = (int) $_SESSION['install']['uid'];
        $user = User::find($uid);
        if ($user === null) {
            $this->go('admin');
        }
        $secret = (string) ($_SESSION['install']['totp'] ?? '');
        if ($secret === '') {
            $secret = $_SESSION['install']['totp'] = Totp::generateSecret();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $step = Totp::verify($secret, (string) ($_POST['code'] ?? ''));
            if ($step !== null) {
                User::setTotpSecret($uid, $secret);
                User::enableTotp($uid, $step);
                $_SESSION['install']['codes'] = BackupCodes::regenerate($uid);
                unset($_SESSION['install']['totp']);
                Audit::log('auth.2fa_enabled', null, [], $uid);
                $this->go('codes');
            }
            flash('error', 'Code incorrect. Vérifiez que l\'heure de votre téléphone est à jour, puis réessayez.');
        }

        $uri = Totp::uri($secret, $user['email']);
        $this->render('install/totp', [
            'qr'     => QrCode::svg($uri, 220),
            'secret' => trim(chunk_split($secret, 4, ' ')),
        ]);
    }

    // ------------------------------------------------------------------ 5. codes de secours + verrouillage

    private function stepCodes(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (empty($_POST['saved'])) {
                flash('error', 'Confirmez que vous avez noté vos codes de secours.');
            } else {
                $uid = (int) $_SESSION['install']['uid'];
                if (file_put_contents(Config::lockPath(), 'Installé le ' . date('Y-m-d H:i:s') . "\n", LOCK_EX) === false) {
                    flash('error', 'Impossible de créer config/install.lock (droits d\'écriture).');
                } else {
                    @unlink(self::tokenPath());
                    Audit::log('install.done', null, ['version' => APP_VERSION], $uid);
                    unset($_SESSION['install']);
                    Session::regenerate();
                    flash('ok', 'Installation terminée. Connectez-vous avec votre compte et votre code 2FA.');
                    header('Location: ' . url('/login'), true, 303);
                    exit;
                }
            }
        }
        $this->render('install/codes', ['codes' => $_SESSION['install']['codes'], 'wide' => true]);
    }
}
