<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Models\Site;

/**
 * Consultation du journal d'audit : qui a fait quoi, quand, depuis quelle IP.
 */
final class AuditController
{
    private const PER_PAGE = 100;

    /** Familles d'actions proposées dans le filtre (préfixe => libellé). */
    public const FAMILIES = [
        'auth.'     => 'Connexions',
        'site.'     => 'Sites',
        'agent.'    => 'Agent',
        'backup.'   => 'Sauvegardes',
        'alert.'    => 'Alertes',
        'settings.' => 'Réglages',
        'install.'  => 'Installation',
        'update.'   => 'Mises à jour',
        'demo.'     => 'Démonstration',
    ];

    public function index(): void
    {
        $family = (string) ($_GET['type'] ?? '');
        if (!isset(self::FAMILIES[$family])) {
            $family = '';
        }
        $siteId = (int) ($_GET['site'] ?? 0);
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $where = ['1 = 1'];
        $params = [];
        if ($family !== '') {
            $where[] = 'a.action LIKE ?';
            $params[] = $family . '%';
        }
        if ($siteId > 0) {
            $where[] = 'a.site_id = ?';
            $params[] = $siteId;
        }
        $sqlWhere = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM audit_log a WHERE $sqlWhere", $params);
        $rows = Database::fetchAll(
            "SELECT a.*, u.name AS user_name, u.email AS user_email, s.name AS site_name
             FROM audit_log a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN sites s ON s.id = a.site_id
             WHERE $sqlWhere ORDER BY a.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $params
        );

        view('audit/index', [
            'title'    => "Journal d'audit",
            'nav'      => 'settings',
            'rows'     => $rows,
            'family'   => $family,
            'siteId'   => $siteId,
            'sites'    => Database::fetchAll('SELECT id, name FROM sites ORDER BY name'),
            'page'     => $page,
            'pages'    => max(1, (int) ceil($total / self::PER_PAGE)),
            'total'    => $total,
        ]);
    }

    /** Libellés lisibles des actions les plus courantes. */
    public static function label(string $action): string
    {
        return [
            'auth.login' => 'Connexion', 'auth.logout' => 'Déconnexion', 'auth.login_failed' => 'Échec de connexion',
            'auth.2fa_failed' => 'Code 2FA refusé', 'auth.2fa_enabled' => '2FA activée', 'auth.backup_code_used' => 'Code de secours utilisé',
            'site.create' => 'Site ajouté', 'site.update' => 'Site modifié', 'site.delete' => 'Site supprimé',
            'site.archive' => 'Site archivé', 'site.unarchive' => 'Site réactivé', 'site.check_now' => 'Contrôle manuel',
            'site.maintenance_on' => 'Maintenance activée', 'site.maintenance_off' => 'Maintenance désactivée',
            'site.cache_clear' => 'Cache vidé', 'site.integrity_check' => "Contrôle d'intégrité", 'site.integrity_accept' => 'Changements validés',
            'site.thumb_refresh' => 'Miniature actualisée',
            'agent.download' => 'Agent téléchargé', 'agent.download_pending' => 'Agent généré (nouveau site)', 'agent.test' => 'Test de l\'agent',
            'agent.errors' => 'Lecture des erreurs PHP', 'agent.rotate_key' => 'Clé de l\'agent régénérée',
            'backup.start' => 'Sauvegarde lancée', 'backup.download' => 'Sauvegarde téléchargée', 'backup.delete' => 'Sauvegarde supprimée',
            'alert.acknowledge' => 'Alerte traitée',
            'settings.mail' => 'Réglages e-mail', 'settings.mail_test' => 'E-mail de test', 'settings.monitoring' => 'Réglages surveillance',
            'settings.security' => 'Réglages sécurité', 'settings.backups' => 'Réglages sauvegardes',
            'install.admin_created' => 'Compte admin créé', 'install.done' => 'Installation terminée', 'update.migrate' => 'Mise à jour de la base',
            'demo.enable' => 'Démo activée', 'demo.disable' => 'Démo retirée',
        ][$action] ?? $action;
    }
}
