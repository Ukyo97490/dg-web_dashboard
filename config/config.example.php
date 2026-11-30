<?php
/**
 * Modèle de configuration de DG-Web Manager.
 *
 * L'installateur génère automatiquement config/config.php à partir des
 * informations saisies. Ce fichier sert uniquement de référence.
 * Le vrai config.php n'est JAMAIS versionné ni placé dans public/.
 */
return [
    // Environnement : 'production' (erreurs masquées) ou 'dev' (erreurs affichées)
    'env' => 'production',

    // URL publique du dashboard, sans slash final
    'app_url' => 'https://dashboard.dg-web.re',

    // Fuseau horaire de l'application (La Réunion = UTC+4, sans heure d'été)
    'timezone' => 'Indian/Reunion',

    // Base de données MySQL / MariaDB
    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'xxx_manager',
        'user'     => 'xxx_manager',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],

    // Sécurité
    'security' => [
        // Durée d'inactivité avant déconnexion automatique (secondes)
        'session_idle'      => 1800,
        // Nombre d'échecs de connexion avant blocage
        'login_max_fails'   => 5,
        // Durée du blocage après trop d'échecs (minutes)
        'login_lock_minutes'=> 15,
    ],
];
