<?php
declare(strict_types=1);

namespace App\Services\Alerts;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;

/**
 * Envoi des notifications, sans spam :
 *  - un seul e-mail par passage du cron, qui regroupe tous les changements ;
 *  - on prévient à l'ouverture d'une alerte et à sa résolution (ex. retour en ligne) ;
 *  - rappel au maximum une fois par 24 h si le problème persiste et n'a pas été marqué « traité ».
 */
final class Notifier
{
    private const REMINDER_INTERVAL = 86400;

    /**
     * @param array{opened: array, resolved: array} $events
     * @return string résumé pour le journal du cron
     */
    public static function dispatch(array $events): string
    {
        $opened = $events['opened'];
        // Rappels : alertes ouvertes notifiées il y a plus de 24 h, ou jamais notifiées
        // (par exemple si un envoi précédent a échoué). Les alertes « traitées » ne sont pas relancées.
        $openedIds = array_map('intval', array_column($opened, 'id'));
        $reminders = array_values(array_filter(
            Database::fetchAll(
                "SELECT a.*, s.name AS site_name FROM alerts a JOIN sites s ON s.id = a.site_id
                 WHERE a.state = 'open' AND s.is_demo = 0 AND s.archived_at IS NULL
                   AND (a.last_notified_at IS NULL OR a.last_notified_at < ?)",
                [date('Y-m-d H:i:s', time() - self::REMINDER_INTERVAL)]
            ),
            static fn ($a) => !in_array((int) $a['id'], $openedIds, true)
        ));
        $resolved = array_values(array_filter($events['resolved'], static fn ($a) => $a['last_notified_at'] !== null));

        if (!$opened && !$resolved && !$reminders) {
            return 'aucune notification';
        }
        if (Settings::get('alerts_email_enabled', '1') !== '1') {
            return 'e-mails désactivés';
        }
        $to = (string) Settings::get('alert_email', '');
        if ($to === '') {
            return 'aucun destinataire configuré';
        }

        [$subject, $text, $html] = self::compose($opened, $resolved, $reminders);
        try {
            SmtpMailer::fromSettings()->send($to, $subject, $text, $html);
        } catch (\Throwable $e) {
            Logger::error('Envoi de l\'e-mail d\'alerte impossible : ' . $e->getMessage());
            return 'échec de l\'envoi : ' . $e->getMessage();
        }

        // Mémorise l'envoi pour la règle des rappels
        $ids = array_merge(array_column($opened, 'id'), array_column($reminders, 'id'));
        if ($ids) {
            Database::execute(
                'UPDATE alerts SET last_notified_at = NOW() WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')'
            );
        }
        return sprintf('e-mail envoyé (%d nouvelle(s), %d résolue(s), %d rappel(s))', count($opened), count($resolved), count($reminders));
    }

    /** @return array{0:string, 1:string, 2:string} [sujet, texte, html] */
    public static function compose(array $opened, array $resolved, array $reminders): array
    {
        $first = $opened[0] ?? $reminders[0] ?? $resolved[0];
        $count = count($opened) + count($resolved) + count($reminders);
        if ($count === 1) {
            $prefix = $opened ? ($first['severity'] === 'down' ? 'Urgent' : 'Alerte') : ($resolved ? 'Résolu' : 'Rappel');
            $title = $resolved && $first['type'] === 'down' ? $first['site_name'] . ' est de nouveau en ligne' : $first['title'];
            $subject = "[DG Manager] $prefix : $title";
        } else {
            $subject = "[DG Manager] $count changements sur vos sites";
        }

        $url = rtrim((string) Config::get('app_url', ''), '/');
        $sections = [
            ['Nouvelles alertes', $opened, '#F5A524'],
            ['Toujours en cours (rappel quotidien)', $reminders, '#F5A524'],
            ['Résolues', $resolved, '#5EEAD4'],
        ];

        $text = "DG-Web Manager — " . date('d/m/Y H:i') . "\n\n";
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#1F2933;max-width:600px">'
              . '<p style="font-size:12px;color:#6F7C8D;margin:0 0 16px">DG-Web Manager · ' . date('d/m/Y H:i') . '</p>';
        foreach ($sections as [$label, $items, $color]) {
            if (!$items) {
                continue;
            }
            $text .= mb_strtoupper($label) . "\n";
            $html .= '<h2 style="font-size:15px;margin:18px 0 8px;border-left:3px solid ' . $color . ';padding-left:8px">' . e($label) . '</h2><ul style="margin:0;padding-left:18px">';
            foreach ($items as $a) {
                $line = $a['title'];
                if ($label === 'Résolues' && $a['type'] === 'down') {
                    $line = $a['site_name'] . ' est de nouveau en ligne';
                }
                $detail = trim((string) ($a['detail'] ?? ''));
                $since = $label === 'Résolues' ? '' : ' (depuis le ' . date('d/m à H:i', strtotime($a['first_seen_at'])) . ')';
                $text .= '- ' . $line . ($detail !== '' && $label !== 'Résolues' ? ' — ' . $detail : '') . $since . "\n";
                $html .= '<li style="margin:4px 0"><strong>' . e($line) . '</strong>'
                       . ($detail !== '' && $label !== 'Résolues' ? '<br><span style="color:#52606D">' . e($detail) . e($since) . '</span>' : '')
                       . '</li>';
            }
            $text .= "\n";
            $html .= '</ul>';
        }
        $text .= "Voir le tableau de bord : $url\n\nPour arrêter les rappels d'une alerte, marquez-la comme traitée dans la page Alertes.\n";
        $html .= '<p style="margin:22px 0 6px"><a href="' . e($url) . '/alerts" style="background:#5EEAD4;color:#062A26;padding:10px 16px;border-radius:8px;text-decoration:none;font-weight:bold">Ouvrir les alertes</a></p>'
               . '<p style="font-size:12px;color:#6F7C8D">Pour arrêter les rappels d\'une alerte, marquez-la comme traitée dans la page Alertes.</p></div>';

        return [$subject, $text, $html];
    }
}
