<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Response;
use App\Core\View;
use App\Services\Demo;
use App\Services\Overview;

/**
 * Vue d'ensemble + données de démonstration.
 */
final class DashboardController
{
    public function index(): void
    {
        view('pages/dashboard', Overview::data() + [
            'title' => "Vue d'ensemble",
            'nav'   => 'overview',
        ]);
    }

    /**
     * Mise à jour légère de la vue d'ensemble (appelée en fetch toutes les 60 s).
     * Renvoie les fragments HTML déjà rendus : le JavaScript n'a qu'à les remplacer.
     */
    public function refresh(): void
    {
        $data = Overview::data();
        $last = Overview::lastCheck();
        Response::json([
            'kpis'      => View::capture('partials/overview-kpis', $data),
            'rows'      => View::capture('partials/overview-rows', $data),
            'alerts'    => View::capture('partials/overview-alerts', $data),
            'alertCount'=> $data['kpis']['alerts'],
            'lastCheck' => $last,
        ]);
    }

    public function demoEnable(): void
    {
        Demo::enable();
        Audit::log('demo.enable');
        flash('ok', 'Données de démonstration activées. Elles ne sont jamais contrôlées par le cron.');
        redirect('/');
    }

    public function demoDisable(): void
    {
        Demo::disable();
        Audit::log('demo.disable');
        flash('ok', 'Données de démonstration supprimées.');
        redirect('/');
    }

    /** Pages pas encore développées : affichées proprement plutôt qu'en 404. */
    public function soon(): void
    {
        $map = [
            '/backups'  => ['Sauvegardes', 'backups'],
            '/alerts'   => ['Alertes', 'alerts'],
            '/reports'  => ['Rapports clients', 'reports'],
            '/settings' => ['Réglages', 'settings'],
        ];
        $path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
        [$title, $nav] = $map[$path] ?? ['Page', ''];
        view('pages/soon', ['title' => $title, 'nav' => $nav]);
    }
}
