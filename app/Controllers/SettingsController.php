<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Settings;
use App\Services\Alerts\SmtpMailer;
use App\Services\Demo;
use App\Services\Security\IpWhitelist;

/**
 * Réglages : e-mail des alertes, surveillance, sécurité, tâche cron, démonstration.
 */
final class SettingsController
{
    public function index(): void
    {
        $keys = ['smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'mail_from', 'mail_from_name', 'alert_email',
                 'alerts_email_enabled', 'smtp_verify_peer', 'retention_days', 'php_min_version', 'ip_whitelist_enabled',
                 'ip_whitelist', 'cron_last_run', 'admin_ip', 'thumbnails_enabled',
                 'retention_daily', 'retention_weekly', 'retention_manual', 'backup_part_mb'];
        $s = [];
        foreach ($keys as $k) {
            $s[$k] = Settings::get($k);
        }
        $s['smtp_password_set'] = Settings::get('smtp_password') !== null && Settings::get('smtp_password') !== '';

        view('settings/index', [
            'title'   => 'Réglages',
            'nav'     => 'settings',
            's'       => $s,
            'ip'      => client_ip(),
            'cronCmd' => '/usr/local/bin/php ' . BASE_PATH . '/cron/run.php',
            'cronAlt' => '/opt/alt/php83/usr/bin/php ' . BASE_PATH . '/cron/run.php',
            'demo'    => Demo::enabled(),
        ]);
    }

    public function saveMail(): void
    {
        $host = trim((string) ($_POST['smtp_host'] ?? ''));
        $port = (int) ($_POST['smtp_port'] ?? 465);
        $enc = (string) ($_POST['smtp_encryption'] ?? 'ssl');
        $user = trim((string) ($_POST['smtp_user'] ?? ''));
        $from = trim((string) ($_POST['mail_from'] ?? ''));
        $to = trim((string) ($_POST['alert_email'] ?? ''));

        $errors = [];
        if ($host !== '' && !preg_match('/^[a-z0-9.-]+$/i', $host)) {
            $errors[] = 'Serveur SMTP invalide.';
        }
        if ($port < 1 || $port > 65535) {
            $errors[] = 'Port invalide.';
        }
        if (!in_array($enc, ['ssl', 'tls', 'none'], true)) {
            $errors[] = 'Chiffrement inconnu.';
        }
        if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Adresse d'expédition invalide.";
        }
        if ($to !== '' && !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Adresse de réception invalide.';
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('/settings#email');
        }

        Settings::set('smtp_host', $host);
        Settings::set('smtp_port', (string) $port);
        Settings::set('smtp_encryption', $enc);
        Settings::set('smtp_user', $user);
        Settings::set('mail_from', $from);
        Settings::set('mail_from_name', mb_substr(trim((string) ($_POST['mail_from_name'] ?? '')), 0, 80) ?: 'DG-Web Manager');
        Settings::set('alert_email', $to);
        Settings::set('alerts_email_enabled', !empty($_POST['alerts_email_enabled']) ? '1' : '0');
        Settings::set('smtp_verify_peer', !empty($_POST['smtp_verify_peer']) ? '1' : '0');
        // Mot de passe : champ vide = inchangé ; case « effacer » pour le supprimer
        $password = (string) ($_POST['smtp_password'] ?? '');
        if (!empty($_POST['smtp_password_clear'])) {
            Settings::set('smtp_password', null, true);
        } elseif ($password !== '') {
            Settings::set('smtp_password', $password, true);
        }
        Audit::log('settings.mail');
        flash('ok', 'Réglages e-mail enregistrés.');
        redirect('/settings#email');
    }

    public function testMail(): void
    {
        $to = (string) Settings::get('alert_email', '');
        $mailer = SmtpMailer::fromSettings();
        try {
            $mailer->send(
                $to,
                '[DG Manager] E-mail de test',
                "Bonjour,\n\nCet e-mail confirme que les alertes de DG-Web Manager arrivent bien.\n\nEnvoyé le " . date('d/m/Y à H:i') . ".\n",
                '<div style="font-family:Arial,sans-serif;font-size:14px"><p>Bonjour,</p><p>Cet e-mail confirme que les alertes de <strong>DG-Web Manager</strong> arrivent bien.</p><p style="color:#6F7C8D;font-size:12px">Envoyé le ' . date('d/m/Y à H:i') . '.</p></div>'
            );
            Audit::log('settings.mail_test', null, ['ok' => true]);
            flash('ok', "E-mail de test envoyé à $to. Pensez à vérifier les indésirables.");
        } catch (\Throwable $e) {
            Audit::log('settings.mail_test', null, ['ok' => false]);
            $_SESSION['_smtp_log'] = $mailer->log();
            flash('error', 'Échec : ' . $e->getMessage());
        }
        redirect('/settings#email');
    }

    public function saveMonitoring(): void
    {
        $days = (int) ($_POST['retention_days'] ?? 90);
        $php = trim((string) ($_POST['php_min_version'] ?? '8.2'));
        if ($days < 7 || $days > 730) {
            flash('error', 'La rétention doit être comprise entre 7 et 730 jours.');
            redirect('/settings#surveillance');
        }
        if (!preg_match('/^\d+\.\d+$/', $php)) {
            flash('error', 'Version de PHP invalide (format attendu : 8.2).');
            redirect('/settings#surveillance');
        }
        Settings::set('retention_days', (string) $days);
        Settings::set('php_min_version', $php);
        Settings::set('thumbnails_enabled', !empty($_POST['thumbnails_enabled']) ? '1' : '0');
        Audit::log('settings.monitoring', null, ['retention_days' => $days, 'php_min_version' => $php]);
        flash('ok', 'Réglages de surveillance enregistrés.');
        redirect('/settings#surveillance');
    }

    public function saveBackups(): void
    {
        $values = [
            'retention_daily'  => [(int) ($_POST['retention_daily'] ?? 7), 1, 60],
            'retention_weekly' => [(int) ($_POST['retention_weekly'] ?? 4), 1, 52],
            'retention_manual' => [(int) ($_POST['retention_manual'] ?? 3), 1, 50],
            'backup_part_mb'   => [(int) ($_POST['backup_part_mb'] ?? 50), 10, 500],
        ];
        foreach ($values as $name => [$v, $min, $max]) {
            if ($v < $min || $v > $max) {
                flash('error', "Valeur hors limites pour « $name » ($min à $max).");
                redirect('/settings#sauvegardes');
            }
        }
        foreach ($values as $name => [$v]) {
            Settings::set($name, (string) $v);
        }
        Audit::log('settings.backups', null, array_map(static fn ($x) => $x[0], $values));
        flash('ok', 'Réglages des sauvegardes enregistrés. La rétention s\'applique à la prochaine sauvegarde de chaque site.');
        redirect('/settings#sauvegardes');
    }

    public function saveSecurity(): void
    {
        $enabled = !empty($_POST['ip_whitelist_enabled']);
        $raw = (string) ($_POST['ip_whitelist'] ?? '');
        $list = IpWhitelist::parse($raw);
        $invalid = array_diff(preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [], $list);
        if ($invalid) {
            flash('error', 'Entrées invalides : ' . implode(', ', $invalid));
            redirect('/settings#securite');
        }
        // Garde-fou : on refuse d'activer une liste qui bloquerait l'adresse actuelle
        if ($enabled) {
            $allowed = false;
            foreach ($list as $range) {
                $allowed = $allowed || IpWhitelist::matches(client_ip(), $range);
            }
            if (!$allowed) {
                flash('error', 'Votre adresse actuelle (' . client_ip() . ') n\'est pas dans la liste : activation refusée pour ne pas vous bloquer.');
                redirect('/settings#securite');
            }
        }
        $adminIps = array_filter(array_map('trim', explode(',', (string) ($_POST['admin_ip'] ?? ''))));
        foreach ($adminIps as $a) {
            if (filter_var($a, FILTER_VALIDATE_IP) === false) {
                flash('error', 'IP de maintenance invalide : ' . $a);
                redirect('/settings#securite');
            }
        }
        Settings::set('admin_ip', implode(',', $adminIps));
        Settings::set('ip_whitelist', implode("\n", $list));
        Settings::set('ip_whitelist_enabled', $enabled ? '1' : '0');
        Audit::log('settings.security', null, ['ip_whitelist_enabled' => $enabled, 'entries' => count($list)]);
        flash('ok', 'Réglages de sécurité enregistrés.');
        redirect('/settings#securite');
    }
}
