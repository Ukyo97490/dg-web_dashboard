<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Alert;

/**
 * Données communes à toutes les pages connectées : compteur d'alertes du menu et dernier contrôle.
 */
final class LayoutData
{
    public static function get(): array
    {
        try {
            return ['alertCount' => Alert::countOpen(), 'lastCheck' => Overview::lastCheck()];
        } catch (\Throwable) {
            // Affichage dégradé plutôt qu'une page blanche
            return ['alertCount' => 0, 'lastCheck' => ['label' => '—', 'state' => 'neutral']];
        }
    }
}
