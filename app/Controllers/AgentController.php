<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Response;
use App\Models\Site;
use App\Services\Agent\AgentException;
use App\Services\Agent\AgentService;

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
