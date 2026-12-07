<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Response;
use App\Models\Alert;
use App\Models\Client;
use App\Models\Site;
use App\Services\Agent\AgentService;
use App\Services\Alerts\AlertEngine;
use App\Services\Monitor;
use App\Services\SiteStatus;
use App\Services\Thumbnailer;

/**
 * Gestion des sites : liste, ajout, modification, archivage, suppression, fiche.
 */
final class SitesController
{
    public function index(): void
    {
        $archived = ($_GET['vue'] ?? '') === 'archives';
        $alerts = Alert::openBySite();
        $rows = array_map(
            static fn (array $s) => ['site' => $s, 'd' => SiteStatus::describe($s, $alerts[(int) $s['id']] ?? [])],
            Site::all($archived)
        );
        view('sites/index', [
            'title'         => 'Sites',
            'nav'           => 'sites',
            'rows'          => $rows,
            'archived'      => $archived,
            'archivedCount' => Site::countArchived(),
        ]);
    }

    public function create(): void
    {
        $this->form([
            'stack' => 'php', 'backup_frequency' => 'daily', 'backup_scope' => 'db', 'host' => 'O2switch',
            'agent_token' => AgentService::reserveKey(),
        ], null);
    }

    public function store(): void
    {
        $token = (string) ($_POST['agent_token'] ?? '');
        if (AgentService::reservedKey($token) === null) {
            $_POST['agent_token'] = AgentService::reserveKey(); // jeton expiré : on en réserve un nouveau
        }
        [$data, $errors] = $this->validate($_POST);
        if ($errors) {
            $this->form($_POST, null, $errors);
            return;
        }
        // Si l'agent a été téléchargé depuis le formulaire, le site reprend la clé réservée
        $id = Site::create($data, AgentService::reservedKey($token));
        AgentService::releaseKey($token);
        Audit::log('site.create', $id, ['name' => $data['name'], 'url' => $data['url']]);
        flash('ok', 'Site « ' . $data['name'] . ' » ajouté. Prochaine étape : déposer l\'agent sur le site.');
        redirect('/sites/' . $id);
    }

    public function show(int $id): void
    {
        $site = $this->findOrFail($id);
        $alerts = Database::fetchAll(
            "SELECT * FROM alerts WHERE site_id = ? AND (state <> 'resolved' OR resolved_at >= NOW() - INTERVAL 7 DAY)
             ORDER BY (state = 'open') DESC, last_seen_at DESC LIMIT 10",
            [$id]
        );
        $open = array_filter($alerts, static fn ($a) => $a['state'] === 'open');
        $backups = Database::fetchAll('SELECT * FROM backups WHERE site_id = ? ORDER BY created_at DESC LIMIT 10', [$id]);
        view('sites/show', [
            'title'   => $site['name'],
            'nav'     => 'sites',
            'site'    => $site,
            'd'       => SiteStatus::describe($site, $open),
            'alerts'  => $alerts,
            'backups' => $backups,
            'server'  => \App\Services\Agent\AgentService::serverInfo($site),
            'lastRun' => \App\Services\Integrity::lastRun($id),
            'pendingRuns' => \App\Services\Integrity::pendingRuns($id),
        ] + $this->stats($id));
    }

    /** Données des graphiques de la fiche (période choisie par ?periode=24h|7j|30j). */
    private function stats(int $id): array
    {
        $period = (string) ($_GET['periode'] ?? '30j');
        if (!isset(\App\Services\SiteStats::PERIODS[$period])) {
            $period = '30j';
        }
        $series = \App\Services\SiteStats::series($id, $period);
        return [
            'period'    => $period,
            'series'    => $series,
            'summary'   => \App\Services\SiteStats::summary($series),
            'incidents' => \App\Services\SiteStats::incidents($id, $period),
        ];
    }

    public function edit(int $id): void
    {
        $site = $this->findOrFail($id);
        $this->form($site + ['client' => $site['client_name'] ?? ''], $site);
    }

    public function update(int $id): void
    {
        $site = $this->findOrFail($id);
        [$data, $errors] = $this->validate($_POST);
        if ($errors) {
            $this->form($_POST, $site, $errors);
            return;
        }
        Site::update($id, $data);
        Client::purgeOrphans();
        Audit::log('site.update', $id, ['name' => $data['name']]);
        flash('ok', 'Modifications enregistrées.');
        redirect('/sites/' . $id);
    }

    public function archive(int $id): void
    {
        $site = $this->findOrFail($id);
        $archive = $site['archived_at'] === null;
        Site::setArchived($id, $archive);
        Audit::log($archive ? 'site.archive' : 'site.unarchive', $id, ['name' => $site['name']]);
        flash('ok', $archive
            ? 'Site archivé : il n\'est plus contrôlé, mais son historique est conservé.'
            : 'Site réactivé : il sera de nouveau contrôlé.');
        redirect('/sites/' . $id);
    }

    public function destroy(int $id): void
    {
        $site = $this->findOrFail($id);
        // Double sécurité en plus de la confirmation JavaScript : il faut retaper le nom du site.
        if (trim((string) ($_POST['confirm_name'] ?? '')) !== $site['name']) {
            flash('error', 'Suppression annulée : le nom saisi ne correspond pas.');
            redirect('/sites/' . $id);
        }
        Site::delete($id);
        Thumbnailer::delete($id);
        \App\Services\Integrity::deleteSnapshot($id);
        Client::purgeOrphans();
        Audit::log('site.delete', null, ['id' => $id, 'name' => $site['name'], 'url' => $site['url']]);
        flash('ok', 'Site « ' . $site['name'] . ' » supprimé définitivement.');
        redirect('/sites');
    }

    /** Sert la miniature du site (stockée hors du dossier public). */
    public function thumb(int $id): void
    {
        $file = Thumbnailer::path($id);
        if (!is_file($file)) {
            Response::error(404, 'Pas de miniature');
        }
        $etag = '"' . filemtime($file) . '-' . filesize($file) . '"';
        header('Cache-Control: private, max-age=86400');
        header('ETag: ' . $etag);
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            exit;
        }
        $type = function_exists('mime_content_type') ? mime_content_type($file) : false;
        header('Content-Type: ' . ($type ?: 'image/jpeg'));
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    /**
     * Capture automatique demandée par la page (fetch) quand une miniature manque.
     * Répond en JSON : l'adresse de l'image, ou la raison de l'échec.
     */
    public function autoThumb(int $id): void
    {
        $site = $this->findOrFail($id);
        $input = json_decode((string) file_get_contents('php://input'), true);
        $shot = is_array($input) && is_string($input['shot'] ?? null) ? $input['shot'] : null;
        $force = is_array($input) && !empty($input['force']); // bouton « Actualiser la miniature »

        // 2e passage : le navigateur a obtenu lui-même la capture (repli quand le quota du serveur est épuisé)
        if ($shot === null && !$force && !Thumbnailer::canAutoCapture($site)) {
            Response::json(['ok' => false, 'skipped' => true]);
        }
        if (($shot !== null || $force) && $site['is_demo']) {
            Response::json(['ok' => false, 'skipped' => true]);
        }
        @set_time_limit(150);
        $error = Thumbnailer::refresh($site, $shot);
        if ($error !== null) {
            // Échec côté serveur : on propose au navigateur de demander la capture avec sa propre IP (son propre quota)
            Response::json(['ok' => false, 'error' => $error,
                'fallback' => $shot === null ? Thumbnailer::apiUrl((string) $site['url']) : null]);
        }
        Response::json(['ok' => true, 'src' => url('/sites/' . $id . '/thumb') . '?v=' . time()]);
    }

    /** Nouvelle capture immédiate de la miniature. */
    public function refreshThumb(int $id): void
    {
        $site = $this->findOrFail($id);
        if ($site['is_demo']) {
            flash('warn', 'Pas de miniature pour les sites de démonstration.');
            redirect('/sites/' . $id);
        }
        @set_time_limit(150);
        $error = Thumbnailer::refresh($site);
        Audit::log('site.thumb_refresh', $id, ['ok' => $error === null]);
        flash($error === null ? 'ok' : 'error', $error ?? 'Miniature mise à jour.');
        redirect('/sites/' . $id);
    }

    /** Contrôle immédiat (HTTP + SSL + domaine), puis mise à jour des alertes du site. */
    public function checkNow(int $id): void
    {
        $site = $this->findOrFail($id);
        if ($site['is_demo']) {
            flash('warn', 'Les sites de démonstration ne sont pas contrôlés.');
            redirect('/sites/' . $id);
        }
        @set_time_limit(90);
        $r = Monitor::checkNow($id);
        AlertEngine::evaluate([Site::find($id)]);
        Audit::log('site.check_now', $id);

        $msg = $r['http']['ok']
            ? 'En ligne : HTTP ' . $r['http']['code'] . ' en ' . $r['http']['ms'] . ' ms.'
            : 'Échec : ' . $r['http']['error'] . '.';
        $msg .= $r['ssl']['ok'] ? ' SSL valable jusqu\'au ' . fr_date($r['ssl']['expires_at']) . '.' : ' SSL : ' . $r['ssl']['error'] . '.';
        $msg .= $r['domain']['ok'] ? ' Domaine jusqu\'au ' . fr_date($r['domain']['expires_at']) . '.' : ' Domaine : ' . $r['domain']['error'] . '.';
        flash($r['http']['ok'] ? 'ok' : 'error', $msg);
        redirect('/sites/' . $id);
    }

    // ------------------------------------------------------------------ outils

    private function findOrFail(int $id): array
    {
        $site = Site::find($id);
        if ($site === null) {
            Response::error(404, 'Site introuvable');
        }
        return $site;
    }

    private function form(array $values, ?array $site, array $errors = []): void
    {
        if ($errors) {
            http_response_code(422);
        }
        view('sites/form', [
            'title'   => $site ? 'Modifier ' . $site['name'] : 'Ajouter un site',
            'nav'     => 'sites',
            'v'       => $values,
            'site'    => $site,
            'errors'  => $errors,
            'clients' => Client::all(),
        ]);
    }

    /**
     * Valide et normalise la saisie du formulaire.
     * @return array{0: array, 1: array<string, string>} [données propres, erreurs par champ]
     */
    private function validate(array $in): array
    {
        $s = static fn (string $k, int $max): string => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $errors = [];

        $name = $s('name', 120);
        if ($name === '') {
            $errors['name'] = 'Le nom est obligatoire.';
        }

        $url = self::normalizeUrl($s('url', 255));
        if ($url === null) {
            $errors['url'] = 'URL invalide (elle doit commencer par https:// ou http://).';
        }

        $agentUrl = $s('agent_url', 255);
        if ($agentUrl === '' && $url !== null) {
            $agentUrl = $url . '/dgagent.php';
        }
        $agentUrl = self::normalizeUrl($agentUrl);
        if ($agentUrl === null || !\App\Services\Agent\AgentClient::urlAllowed($agentUrl)) {
            $errors['agent_url'] = "URL de l'agent invalide (elle doit commencer par https:// ou http://).";
        }

        $stack = (string) ($in['stack'] ?? '');
        if (!isset(Site::STACKS[$stack])) {
            $errors['stack'] = 'Stack inconnue.';
        }
        $freq = (string) ($in['backup_frequency'] ?? 'none');
        if (!isset(Site::BACKUP_FREQUENCIES[$freq])) {
            $errors['backup_frequency'] = 'Fréquence inconnue.';
        }
        $scope = (string) ($in['backup_scope'] ?? 'db');
        if (!isset(Site::BACKUP_SCOPES[$scope])) {
            $errors['backup_scope'] = 'Périmètre inconnu.';
        }
        // Site sans base de données : seule la sauvegarde des fichiers a un sens
        $hasDb = empty($in['no_db']);
        if (!$hasDb) {
            $scope = 'files';
        }

        $data = [
            'name'             => $name,
            'url'              => (string) $url,
            'stack'            => $stack,
            'stack_detail'     => $s('stack_detail', 60),
            'host'             => $s('host', 80),
            'notes'            => $s('notes', 5000),
            'agent_url'        => (string) $agentUrl,
            'backup_frequency' => $freq,
            'backup_scope'     => $scope,
            'has_db'           => $hasDb ? 1 : 0,
        ];
        if (!$errors) {
            $data['client_id'] = Client::idForName($s('client', 120));
        }
        return [$data, $errors];
    }

    /** URL nettoyée (schéma et domaine en minuscules, sans slash final), ou null si invalide. */
    public static function normalizeUrl(string $url): ?string
    {
        if ($url === '' || !preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $p = parse_url($url);
        if (empty($p['host'])) {
            return null;
        }
        $out = strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
        $out .= rtrim($p['path'] ?? '', '/');
        return $out . (isset($p['query']) ? '?' . $p['query'] : '');
    }
}
