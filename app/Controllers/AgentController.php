<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Response;
use App\Models\Site;
use App\Services\Agent\AgentException;
use App\Services\Agent\AgentService;
use App\Services\Integrity;

/**
 * Actions liées à l'agent depuis la fiche d'un site.
 */
final class AgentController
{
    /** Télécharge dgagent.php configuré pour ce site. */
    public function download(int $id): void
    {
        $site = $this->findOrFail($id);
        $code = AgentService::generate($site, AgentService::adminIp());
        Audit::log('agent.download', $id);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="dgagent.php"');
        header('Content-Length: ' . strlen($code));
        header('Cache-Control: no-store');
        echo $code;
        exit;
    }

    /**
     * Génère l'agent depuis le formulaire « Ajouter un site », avant l'enregistrement (appel fetch).
     * Utilise la clé réservée pour ce formulaire : l'agent marchera dès que le site sera ajouté.
     */
    public function downloadPending(): void
    {
        $input = json_decode((string) file_get_contents('php://input'), true);
        $token = is_array($input) ? (string) ($input['token'] ?? '') : '';
        $key = AgentService::reservedKey($token);
        if ($key === null) {
            Response::json(['error' => 'Formulaire expiré : rechargez la page pour générer un nouvel agent.'], 410);
        }
        $code = AgentService::build($key, 0, AgentService::adminIp());
        Audit::log('agent.download_pending');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="dgagent.php"');
        header('Content-Length: ' . strlen($code));
        header('Cache-Control: no-store');
        echo $code;
        exit;
    }

    /** Teste la connexion (action status) et met à jour les infos serveur. */
    public function test(int $id): void
    {
        $site = $this->findOrFail($id);
        try {
            $data = AgentService::status($site);
            Audit::log('agent.test', $id, ['ok' => true]);
            $cms = $data['cms'] ?? [];
            flash('ok', sprintf(
                'Agent %s joignable · PHP %s · %s%s.',
                $data['_agent_version'] ?? '?',
                $data['php_version'] ?? '?',
                Site::CMS_LABELS[$cms['name'] ?? 'php'] ?? (string) $cms['name'],
                !empty($cms['version']) ? ' ' . $cms['version'] : ''
            ));
        } catch (AgentException $e) {
            Audit::log('agent.test', $id, ['ok' => false]);
            flash('error', $e->getMessage());
        }
        redirect('/sites/' . $id . '#agent');
    }

    /**
     * Test d'un agent en JSON (bouton « Tester les agents » de la vue d'ensemble).
     * Même effet que « Tester l'agent » de la fiche : met à jour les infos serveur du site.
     */
    public function testJson(int $id): void
    {
        $site = Site::find($id);
        if ($site === null || $site['is_demo']) {
            Response::json(['ok' => false, 'message' => 'Site introuvable'], 404);
        }
        @set_time_limit(60);
        try {
            $data = AgentService::status($site);
            Audit::log('agent.test', $id, ['ok' => true, 'source' => 'overview']);
            $cms = $data['cms'] ?? [];
            Response::json(['ok' => true, 'message' => sprintf(
                'Agent %s · PHP %s · %s%s',
                $data['_agent_version'] ?? '?',
                $data['php_version'] ?? '?',
                Site::CMS_LABELS[$cms['name'] ?? 'php'] ?? (string) ($cms['name'] ?? ''),
                !empty($cms['version']) ? ' ' . $cms['version'] : ''
            )]);
        } catch (AgentException $e) {
            Audit::log('agent.test', $id, ['ok' => false, 'source' => 'overview']);
            Response::json(['ok' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Dernières erreurs PHP du site (lues en direct par l'agent). */
    public function errors(int $id): void
    {
        $site = $this->findOrFail($id);
        $lines = max(10, min(500, (int) ($_GET['lignes'] ?? 100)));
        $error = null;
        $logs = [];
        try {
            $logs = AgentService::errors($site, $lines)['logs'] ?? [];
            Audit::log('agent.errors', $id);
        } catch (AgentException $e) {
            $error = $e->getMessage();
        }
        view('sites/errors', [
            'title' => 'Erreurs PHP · ' . $site['name'],
            'nav'   => 'sites',
            'site'  => $site,
            'logs'  => $logs,
            'lines' => $lines,
            'error' => $error,
        ]);
    }

    public function maintenanceOn(int $id): void
    {
        $site = $this->findOrFail($id);
        try {
            $r = AgentService::maintenanceOn($site, (string) ($_POST['message'] ?? ''));
            Audit::log('site.maintenance_on', $id, ['allowed_ips' => $r['allowed_ips'] ?? []]);
            flash('ok', 'Mode maintenance activé : les visiteurs voient la page de maintenance (503). Accès normal pour : '
                . implode(', ', $r['allowed_ips'] ?? []) . '.');
        } catch (AgentException $e) {
            flash('error', 'Activation impossible : ' . $e->getMessage());
        }
        redirect('/sites/' . $id);
    }

    public function maintenanceOff(int $id): void
    {
        $site = $this->findOrFail($id);
        try {
            AgentService::maintenanceOff($site);
            Audit::log('site.maintenance_off', $id);
            flash('ok', 'Mode maintenance désactivé : le site est de nouveau accessible à tous.');
        } catch (AgentException $e) {
            flash('error', 'Désactivation impossible : ' . $e->getMessage());
        }
        redirect('/sites/' . $id);
    }

    public function cacheClear(int $id): void
    {
        $site = $this->findOrFail($id);
        try {
            $r = AgentService::cacheClear($site);
            $parts = [];
            foreach ($r['cleared'] ?? [] as $c) {
                $parts[] = $c['path'] . ' (' . (int) $c['deleted'] . ' fichier' . ((int) $c['deleted'] > 1 ? 's' : '') . ')';
            }
            Audit::log('site.cache_clear', $id, ['cleared' => $r['cleared'] ?? []]);
            flash('ok', $parts
                ? 'Cache vidé : ' . implode(', ', $parts) . (!empty($r['opcache_reset']) ? ', OPcache réinitialisé' : '') . '.'
                : 'Aucun dossier de cache connu sur ce site.' . (!empty($r['opcache_reset']) ? ' OPcache réinitialisé.' : ''));
        } catch (AgentException $e) {
            flash('error', 'Vidage impossible : ' . $e->getMessage());
        }
        redirect('/sites/' . $id);
    }

    public function integrityRun(int $id): void
    {
        $site = $this->findOrFail($id);
        @set_time_limit(150);
        try {
            $run = Integrity::run($site);
            Audit::log('site.integrity_check', $id, ['files' => $run['files_count']]);
            $changes = $run['added'] + $run['modified'] + $run['removed'];
            flash($changes ? 'warn' : 'ok', $run['is_baseline']
                ? 'Premier relevé enregistré (' . $run['files_count'] . ' fichiers) : il sert de référence pour les prochains contrôles.'
                : ($changes
                    ? "$changes changement(s) détecté(s) : {$run['added']} ajouté(s), {$run['modified']} modifié(s), {$run['removed']} supprimé(s)."
                    : 'Aucun changement sur ' . $run['files_count'] . ' fichiers.'));
        } catch (AgentException $e) {
            flash('error', 'Contrôle impossible : ' . $e->getMessage());
        }
        redirect('/sites/' . $id . '#integrite');
    }

    public function integrityAccept(int $id): void
    {
        $this->findOrFail($id);
        Integrity::accept($id);
        Audit::log('site.integrity_accept', $id);
        flash('ok', 'Changements validés : les fichiers actuels servent de nouvelle référence.');
        redirect('/sites/' . $id . '#integrite');
    }

    /** Génère une nouvelle clé : l'ancien fichier agent cesse immédiatement de fonctionner. */
    public function rotate(int $id): void
    {
        $this->findOrFail($id);
        Site::rotateAgentKey($id);
        Audit::log('agent.rotate_key', $id);
        flash('warn', 'Nouvelle clé générée. Téléchargez le nouvel agent et remplacez l\'ancien fichier sur le site : il ne répond plus.');
        redirect('/sites/' . $id . '#agent');
    }

    private function findOrFail(int $id): array
    {
        $site = Site::find($id);
        if ($site === null) {
            Response::error(404, 'Site introuvable');
        }
        return $site;
    }
}
