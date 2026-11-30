<?php
/**
 * ============================================================================
 *  DG-Web Agent — agent de supervision et de maintenance pour DG-Web Manager
 * ============================================================================
 *
 *  Fichier unique et autonome, à déposer à la RACINE PUBLIQUE du site :
 *    - PHP vanilla : dossier racine du site (ex. public_html/)
 *    - Laravel     : dossier public/
 *    - WordPress   : dossier où se trouve wp-config.php
 *    - React       : dossier du build déployé (à côté de index.html), si l'hébergeur exécute du PHP
 *
 *  Compatible PHP 7.4 à 8.x. Aucune dépendance.
 *
 *  Sécurité :
 *    - n'accepte que des requêtes POST signées en HMAC-SHA256 avec la clé ci-dessous ;
 *    - refuse les requêtes de plus de 5 minutes et les nonces déjà utilisés (anti-rejeu) ;
 *    - n'exécute qu'une liste fermée d'actions : aucune commande libre, aucun eval,
 *      aucun chemin de fichier fourni par le dashboard ;
 *    - en cas d'échec d'authentification, répond un 404 neutre.
 *
 *  Ce fichier est généré par le dashboard (fiche du site > « Générer l'agent »).
 *  Ne le partagez pas : il contient la clé secrète du site.
 * ============================================================================
 */

// ============================== CONFIGURATION ===============================

/** Version de l'agent (le dashboard la compare pour proposer les mises à jour). */
define('DGAGENT_VERSION', '1.0.0');

/** Clé secrète du site : 32 octets en hexadécimal (64 caractères). Générée par le dashboard. */
define('DGAGENT_KEY', '{{DGAGENT_KEY}}');

/** Identifiant du site dans le dashboard (information, non secret). */
define('DGAGENT_SITE_ID', '{{DGAGENT_SITE_ID}}');

/** IP(s) autorisée(s) à voir le site pendant la maintenance, séparées par des virgules. */
define('DGAGENT_ADMIN_IP', '{{DGAGENT_ADMIN_IP}}');

/**
 * Accès à la base de données. Laisser vide pour la détection automatique
 * (wp-config.php pour WordPress, .env pour Laravel).
 */
define('DGAGENT_DB_HOST', '');
define('DGAGENT_DB_PORT', '');
define('DGAGENT_DB_NAME', '');
define('DGAGENT_DB_USER', '');
define('DGAGENT_DB_PASS', '');

/** Dossiers/fichiers exclus de la sauvegarde des fichiers (chemins relatifs ou noms de dossier). */
define('DGAGENT_BACKUP_EXCLUDES', 'node_modules,vendor,.git,cache,storage/framework,storage/logs,wp-content/cache,wp-content/upgrade,wp-content/updraft,wp-content/ai1wm-backups,backups,backup');

/** Dossiers exclus du contrôle d'intégrité. */
define('DGAGENT_INTEGRITY_EXCLUDES', 'node_modules,.git,cache,storage,wp-content/cache,wp-content/upgrade');

/** Chemin explicite du log d'erreurs PHP (facultatif, sinon détection automatique). */
define('DGAGENT_ERROR_LOG', '');

// ============================ FIN DE LA CONFIGURATION ========================
// Rien à modifier en dessous de cette ligne.

/** Durée de validité d'une requête signée (secondes). */
define('DGAGENT_MAX_SKEW', 300);
/** Budget de temps par requête pour les opérations longues (secondes). */
define('DGAGENT_TIME_BUDGET', 20);

dg_main();

// ============================================================================
//  Point d'entrée : authentification puis aiguillage vers l'action demandée
// ============================================================================

function dg_main()
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        dg_not_found();
    }
    // Clé non configurée (fichier modèle déposé par erreur) : on ne répond rien d'utile.
    if (strlen(DGAGENT_KEY) !== 64 || !ctype_xdigit(DGAGENT_KEY)) {
        dg_not_found();
    }

    $ts     = isset($_SERVER['HTTP_X_DG_TIMESTAMP']) ? (string) $_SERVER['HTTP_X_DG_TIMESTAMP'] : '';
    $nonce  = isset($_SERVER['HTTP_X_DG_NONCE']) ? (string) $_SERVER['HTTP_X_DG_NONCE'] : '';
    $action = isset($_SERVER['HTTP_X_DG_ACTION']) ? (string) $_SERVER['HTTP_X_DG_ACTION'] : '';
    $sig    = isset($_SERVER['HTTP_X_DG_SIGNATURE']) ? strtolower((string) $_SERVER['HTTP_X_DG_SIGNATURE']) : '';

    // Contrôle strict du format de chaque en-tête avant tout calcul
    if (!preg_match('/^\d{9,11}$/', $ts)
        || !preg_match('/^[a-f0-9]{32}$/', $nonce)
        || !preg_match('/^[a-z_]{1,32}$/', $action)
        || !preg_match('/^[a-f0-9]{64}$/', $sig)) {
        dg_not_found();
    }
    if (abs(time() - (int) $ts) > DGAGENT_MAX_SKEW) {
        dg_not_found();
    }

    // Corps limité à 64 Ko : les paramètres sont toujours petits
    $body = (string) file_get_contents('php://input', false, null, 0, 65536);

    $expected = hash_hmac('sha256', $ts . "\n" . $nonce . "\n" . $action . "\n" . $body, hex2bin(DGAGENT_KEY));
    if (!hash_equals($expected, $sig)) {
        dg_not_found();
    }
    // Le nonce n'est enregistré qu'après une signature valide (sinon on pourrait remplir le fichier)
    if (!dg_nonce_accept($nonce)) {
        dg_not_found();
    }

    $params = json_decode($body, true);
    if (!is_array($params)) {
        $params = [];
    }

    // Liste FERMÉE des actions autorisées
    $actions = [
        'ping'            => 'dg_action_ping',
        'status'          => 'dg_action_status',
        'errors'          => 'dg_action_errors',
        'backup_db'       => 'dg_action_backup_db',
        'backup_files'    => 'dg_action_backup_files',
        'integrity'       => 'dg_action_integrity',
        'maintenance_on'  => 'dg_action_maintenance_on',
        'maintenance_off' => 'dg_action_maintenance_off',
        'cache_clear'     => 'dg_action_cache_clear',
    ];
    if (!isset($actions[$action])) {
        dg_not_found();
    }

    @ini_set('display_errors', '0');
    @ignore_user_abort(true);
    try {
        call_user_func($actions[$action], $params);
    } catch (Throwable $e) {
        dg_json(['ok' => false, 'error' => $e->getMessage()], 500);
    }
}

/** Réponse 404 neutre, identique à celle d'un fichier absent. */
function dg_not_found()
{
    http_response_code(404);
    header('Content-Type: text/html; charset=iso-8859-1');
    echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head>\n<title>404 Not Found</title>\n"
        . "</head><body>\n<h1>Not Found</h1>\n<p>The requested URL was not found on this server.</p>\n</body></html>\n";
    exit;
}

/** Réponse JSON (compressée si le dashboard l'accepte). */
function dg_json(array $data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $data['agent'] = DGAGENT_VERSION;
    $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $accept = isset($_SERVER['HTTP_ACCEPT_ENCODING']) ? $_SERVER['HTTP_ACCEPT_ENCODING'] : '';
    if (strlen($json) > 2048 && strpos($accept, 'gzip') !== false && function_exists('gzencode')) {
        header('Content-Encoding: gzip');
        $json = gzencode($json, 6);
    }
    header('Content-Length: ' . strlen($json));
    echo $json;
    exit;
}

/**
 * Anti-rejeu : chaque nonce n'est accepté qu'une fois.
 * Les nonces récents sont gardés 10 minutes dans un petit fichier du dossier temporaire.
 */
function dg_nonce_accept($nonce)
{
    $dir = sys_get_temp_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        $dir = __DIR__; // repli : le fichier commence par un point et n'est pas un .php
    }
    $file = rtrim($dir, '/\\') . '/.dgagent-' . substr(hash('sha256', DGAGENT_KEY), 0, 16) . '.nonces';
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return false;
    }
    @chmod($file, 0600);
    flock($fp, LOCK_EX);
    $list = json_decode((string) stream_get_contents($fp), true);
    if (!is_array($list)) {
        $list = [];
    }
    $now = time();
    foreach ($list as $n => $t) {
        if ($t < $now - 2 * DGAGENT_MAX_SKEW) {
            unset($list[$n]);
        }
    }
    $ok = !isset($list[$nonce]);
    if ($ok) {
        $list[$nonce] = $now;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($list));
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return $ok;
}

// ============================================================================
//  Outils communs
// ============================================================================

/** Racine du site : le parent de public/ pour Laravel, sinon le dossier de l'agent. */
function dg_site_root()
{
    $parent = dirname(__DIR__);
    if (is_file($parent . '/artisan') && is_dir($parent . '/app')) {
        return $parent;
    }
    return __DIR__;
}

/** Détecte le CMS / framework et sa version. */
function dg_detect_cms()
{
    $root = dg_site_root();
    if (is_file(__DIR__ . '/wp-includes/version.php')) {
        $src = (string) @file_get_contents(__DIR__ . '/wp-includes/version.php');
        $v = preg_match('/\$wp_version\s*=\s*[\'"]([^\'"]+)/', $src, $m) ? $m[1] : null;
        return ['name' => 'wordpress', 'version' => $v];
    }
    if (is_file($root . '/artisan')) {
        $f = $root . '/vendor/laravel/framework/src/Illuminate/Foundation/Application.php';
        $src = is_file($f) ? (string) @file_get_contents($f) : '';
        $v = preg_match('/const VERSION\s*=\s*[\'"]([^\'"]+)/', $src, $m) ? $m[1] : null;
        return ['name' => 'laravel', 'version' => $v];
    }
    // Build front-end (React, Vite…) : un index.html sans index.php
    if (is_file(__DIR__ . '/index.html') && !is_file(__DIR__ . '/index.php')) {
        $html = (string) @file_get_contents(__DIR__ . '/index.html', false, null, 0, 65536);
        $react = preg_match('/id=["\']root["\']|\/static\/js\/main\.|\/assets\/index-[\w-]+\.js|react/i', $html);
        return ['name' => $react ? 'react' : 'static', 'version' => null];
    }
    return ['name' => 'php', 'version' => null];
}

/** Vrai si exec()/popen() sont utilisables (souvent désactivés sur les mutualisés). */
function dg_exec_available()
{
    $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
    foreach (['exec', 'popen', 'pclose'] as $fn) {
        if (!function_exists($fn) || in_array($fn, $disabled, true)) {
            return false;
        }
    }
    return true;
}

/** Chemin de mysqldump s'il est disponible, sinon null. */
function dg_find_mysqldump()
{
    if (!dg_exec_available()) {
        return null;
    }
    $out = [];
    @exec('command -v mysqldump 2>/dev/null', $out);
    $path = isset($out[0]) ? trim($out[0]) : '';
    return ($path !== '' && is_executable($path)) ? $path : null;
}

/**
 * Identifiants de la base : constantes ci-dessus, sinon wp-config.php, sinon .env Laravel.
 * Renvoie null si rien n'est trouvé.
 */
function dg_db_config()
{
    if (DGAGENT_DB_NAME !== '') {
        return [
            'host' => DGAGENT_DB_HOST !== '' ? DGAGENT_DB_HOST : 'localhost',
            'port' => DGAGENT_DB_PORT !== '' ? (int) DGAGENT_DB_PORT : 3306,
            'name' => DGAGENT_DB_NAME, 'user' => DGAGENT_DB_USER, 'pass' => DGAGENT_DB_PASS,
            'source' => 'agent',
        ];
    }
    $root = dg_site_root();

    // WordPress : wp-config.php dans le dossier de l'agent ou juste au-dessus
    foreach ([__DIR__ . '/wp-config.php', dirname(__DIR__) . '/wp-config.php'] as $f) {
        if (!is_file($f)) {
            continue;
        }
        $src = (string) @file_get_contents($f);
        $c = [];
        if (preg_match_all('/define\(\s*[\'"]DB_(NAME|USER|PASSWORD|HOST)[\'"]\s*,\s*([\'"])(.*?)\2\s*\)/s', $src, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $c[$m[1]] = stripslashes($m[3]);
            }
        }
        if (!empty($c['NAME'])) {
            $host = isset($c['HOST']) ? $c['HOST'] : 'localhost';
            $port = 3306;
            if (preg_match('/^(.+):(\d+)$/', $host, $hm)) {
                $host = $hm[1];
                $port = (int) $hm[2];
            }
            return [
                'host' => $host, 'port' => $port, 'name' => $c['NAME'],
                'user' => isset($c['USER']) ? $c['USER'] : '', 'pass' => isset($c['PASSWORD']) ? $c['PASSWORD'] : '',
                'source' => 'wp-config',
            ];
        }
    }

    // Laravel (ou tout projet avec un .env au format DB_*)
    $envFile = $root . '/.env';
    if (is_file($envFile)) {
        $env = [];
        foreach ((array) @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (preg_match('/^\s*(DB_[A-Z]+)\s*=\s*(.*)\s*$/', $line, $m)) {
                $v = trim($m[2]);
                if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
                    $v = substr($v, 1, -1);
                }
                $env[$m[1]] = $v;
            }
        }
        $conn = isset($env['DB_CONNECTION']) ? $env['DB_CONNECTION'] : 'mysql';
        if (!empty($env['DB_DATABASE']) && in_array($conn, ['mysql', 'mariadb'], true)) {
            return [
                'host' => !empty($env['DB_HOST']) ? $env['DB_HOST'] : 'localhost',
                'port' => !empty($env['DB_PORT']) ? (int) $env['DB_PORT'] : 3306,
                'name' => $env['DB_DATABASE'],
                'user' => isset($env['DB_USERNAME']) ? $env['DB_USERNAME'] : '',
                'pass' => isset($env['DB_PASSWORD']) ? $env['DB_PASSWORD'] : '',
                'source' => '.env',
            ];
        }
    }
    return null;
}

function dg_pdo(array $c)
{
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . (int) $c['port'] . ';dbname=' . $c['name'] . ';charset=utf8mb4';
    return new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
}

/** Liste des exclusions à partir d'une constante « a,b,c ». */
function dg_excludes($csv)
{
    return array_values(array_filter(array_map(function ($s) {
        return trim(str_replace('\\', '/', $s), " /");
    }, explode(',', $csv))));
}

/**
 * Vrai si le chemin relatif est exclu.
 * « cache » (sans slash) exclut tout dossier nommé cache ; « storage/logs » exclut ce chemin précis.
 */
function dg_is_excluded($rel, array $excludes)
{
    $segments = explode('/', $rel);
    foreach ($excludes as $ex) {
        if (strpos($ex, '/') === false) {
            if (in_array($ex, $segments, true)) {
                return true;
            }
        } elseif ($rel === $ex || strpos($rel, $ex . '/') === 0) {
            return true;
        }
    }
    return false;
}

/**
 * Parcourt les fichiers du site (sans suivre les liens symboliques) et renvoie les chemins relatifs triés.
 * $filter($rel, $path) permet de ne garder que certains fichiers.
 */
function dg_list_files($root, array $excludes, $filter = null)
{
    $files = [];
    $stack = [''];
    while ($stack) {
        $relDir = array_pop($stack);
        $dir = $relDir === '' ? $root : $root . '/' . $relDir;
        $items = @scandir($dir);
        if ($items === false) {
            continue;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $rel  = $relDir === '' ? $item : $relDir . '/' . $item;
            $path = $root . '/' . $rel;
            if (is_link($path) || dg_is_excluded($rel, $excludes)) {
                continue;
            }
            if (is_dir($path)) {
                $stack[] = $rel;
            } elseif (is_file($path) && ($filter === null || $filter($rel, $path))) {
                $files[] = $rel;
            }
        }
    }
    sort($files, SORT_STRING);
    return $files;
}

/** Lit les N dernières lignes d'un fichier sans le charger entièrement (512 Ko lus au maximum). */
function dg_tail($file, $lines)
{
    $fp = @fopen($file, 'rb');
    if ($fp === false) {
        return [];
    }
    fseek($fp, 0, SEEK_END);
    $pos = ftell($fp);
    $buffer = '';
    $read = 0;
    while ($pos > 0 && substr_count($buffer, "\n") <= $lines && $read < 524288) {
        $chunk = min(8192, $pos);
        $pos -= $chunk;
        fseek($fp, $pos);
        $buffer = fread($fp, $chunk) . $buffer;
        $read += $chunk;
    }
    fclose($fp);
    $all = preg_split('/\r?\n/', rtrim($buffer));
    $out = array_slice($all, -$lines);
    return array_map(function ($l) {
        return dg_substr($l, 2000);
    }, $out);
}

/** Entier borné à partir d'un paramètre. */
function dg_int($params, $key, $default, $min, $max)
{
    $v = isset($params[$key]) && is_numeric($params[$key]) ? (int) $params[$key] : $default;
    return max($min, min($max, $v));
}

/** Tronque une chaîne UTF-8 sans la couper au milieu d'un caractère (mbstring n'est pas toujours installé). */
function dg_substr($s, $max)
{
    $s = (string) $s;
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $max, 'UTF-8');
    }
    if (strlen($s) <= $max) {
        return $s;
    }
    // Retire le dernier caractère multi-octets, éventuellement coupé en deux
    return preg_replace('/[\xC0-\xFF][\x80-\xBF]*$/', '', substr($s, 0, $max));
}

function dg_rel_path($path)
{
    $root = dg_site_root();
    return strpos($path, $root) === 0 ? ltrim(substr($path, strlen($root)), '/\\') : basename($path);
}

// ============================================================================
//  Actions
// ============================================================================

/** ping : simple test de connexion. */
function dg_action_ping(array $params)
{
    dg_json(['ok' => true, 'data' => ['pong' => true, 'time' => time(), 'site_id' => DGAGENT_SITE_ID]]);
}

/** status : informations sur le serveur, PHP, le CMS et la base. */
function dg_action_status(array $params)
{
    $root = dg_site_root();

    $extensions = [];
    foreach (['pdo_mysql', 'mysqli', 'curl', 'openssl', 'mbstring', 'zip', 'zlib', 'gd', 'imagick', 'intl', 'sodium', 'json', 'xml', 'fileinfo', 'bcmath', 'exif', 'Zend OPcache'] as $ext) {
        $extensions[$ext] = extension_loaded($ext);
    }

    $db = ['configured' => false];
    $cfg = dg_db_config();
    if ($cfg !== null) {
        $db = ['configured' => true, 'source' => $cfg['source'], 'name' => $cfg['name']];
        try {
            $pdo = dg_pdo($cfg);
            $row = $pdo->query('SELECT COUNT(*) AS tables_count, COALESCE(SUM(data_length + index_length), 0) AS size_bytes
                                FROM information_schema.TABLES WHERE table_schema = DATABASE()')->fetch();
            $db['tables'] = (int) $row['tables_count'];
            $db['size_bytes'] = (int) $row['size_bytes'];
            $db['server_version'] = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        } catch (Throwable $e) {
            $db['error'] = 'Connexion impossible : ' . $e->getMessage();
        }
    }

    dg_json(['ok' => true, 'data' => [
        'php_version'         => PHP_VERSION,
        'php_sapi'            => PHP_SAPI,
        'os'                  => PHP_OS,
        'server_software'     => isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '',
        'cms'                 => dg_detect_cms(),
        'disk_free_bytes'     => @disk_free_space($root) ?: null,
        'disk_total_bytes'    => @disk_total_space($root) ?: null,
        'db'                  => $db,
        'extensions'          => $extensions,
        'memory_limit'        => ini_get('memory_limit'),
        'max_execution_time'  => (int) ini_get('max_execution_time'),
        'upload_max_filesize' => ini_get('upload_max_filesize'),
        'post_max_size'       => ini_get('post_max_size'),
        'exec_available'      => dg_exec_available(),
        'mysqldump_available' => dg_find_mysqldump() !== null,
        'zip_available'       => class_exists('ZipArchive'),
        'maintenance'         => dg_maintenance_active(),
        'server_time'         => time(),
    ]]);
}

/** errors : dernières lignes des logs d'erreurs PHP trouvés. Paramètre : lines (1 à 500, défaut 100). */
function dg_action_errors(array $params)
{
    $lines = dg_int($params, 'lines', 100, 1, 500);
    $root = dg_site_root();

    $candidates = [];
    if (DGAGENT_ERROR_LOG !== '') {
        $candidates[] = DGAGENT_ERROR_LOG;
    }
    $ini = (string) ini_get('error_log');
    if ($ini !== '' && $ini !== 'syslog' && strpos($ini, '/') !== false) {
        $candidates[] = $ini;
    }
    $candidates[] = __DIR__ . '/error_log';            // log par défaut de cPanel
    $candidates[] = $root . '/error_log';
    $candidates[] = __DIR__ . '/wp-content/debug.log'; // WordPress (WP_DEBUG_LOG)
    $candidates[] = $root . '/storage/logs/laravel.log';
    $daily = glob($root . '/storage/logs/laravel-*.log') ?: [];
    rsort($daily, SORT_STRING);
    if ($daily) {
        $candidates[] = $daily[0];                      // log journalier le plus récent
    }

    $logs = [];
    foreach (array_unique($candidates) as $file) {
        if (is_file($file) && is_readable($file)) {
            $logs[] = [
                'file'     => dg_rel_path($file),
                'size'     => filesize($file),
                'modified' => filemtime($file),
                'lines'    => dg_tail($file, $lines),
            ];
        }
    }
    dg_json(['ok' => true, 'data' => ['logs' => $logs, 'found' => count($logs)]]);
}

/**
 * integrity : empreinte SHA-256 des fichiers PHP, JS et .htaccess.
 * Le dashboard compare avec le relevé précédent (ajouts, modifications, suppressions).
 */
function dg_action_integrity(array $params)
{
    $start = microtime(true);
    $root = dg_site_root();
    $list = dg_list_files($root, dg_excludes(DGAGENT_INTEGRITY_EXCLUDES), function ($rel) {
        $name = strtolower(basename($rel));
        return $name === '.htaccess' || $name === '.user.ini'
            || preg_match('/\.(php\d?|phtml|phar|inc|js|mjs)$/', $name);
    });

    $hashes = [];
    $truncated = false;
    foreach ($list as $rel) {
        if (microtime(true) - $start > DGAGENT_TIME_BUDGET) {
            $truncated = true;
            break;
        }
        $h = @hash_file('sha256', $root . '/' . $rel);
        if ($h !== false) {
            $hashes[$rel] = $h;
        }
    }
    dg_json(['ok' => true, 'data' => [
        'count'     => count($hashes),
        'total'     => count($list),
        'truncated' => $truncated, // vrai si le temps imparti a été dépassé (relevé incomplet)
        'files'     => $hashes,
    ]]);
}

/**
 * backup_db : dump SQL compressé en gzip, renvoyé en streaming.
 *
 * - Avec mysqldump (si exec est autorisé) : un seul envoi.
 * - Sinon, dump en PHP pur par lots. Pour respecter le temps maximal d'exécution du mutualisé,
 *   le dump est découpé en parties : l'en-tête X-DG-Cursor contient le curseur à renvoyer
 *   pour obtenir la partie suivante, ou « done » quand c'est terminé.
 *   Les parties sont des membres gzip qui se concatènent en un seul fichier .sql.gz valide.
 *
 * Paramètres : mode (« auto » ou « php »), cursor ({"t": index de table, "r": ligne}).
 */
function dg_action_backup_db(array $params)
{
    $cfg = dg_db_config();
    if ($cfg === null) {
        dg_json(['ok' => false, 'error' => 'Identifiants de base introuvables : renseignez DGAGENT_DB_* en haut de l\'agent.'], 500);
    }
    @set_time_limit(0);
    $mode = (isset($params['mode']) && $params['mode'] === 'php') ? 'php' : 'auto';
    $cursor = isset($params['cursor']) && is_array($params['cursor']) ? $params['cursor'] : null;

    $mysqldump = ($mode === 'auto' && $cursor === null) ? dg_find_mysqldump() : null;
    if ($mysqldump !== null) {
        dg_backup_db_mysqldump($cfg, $mysqldump);
    }
    dg_backup_db_php($cfg, $cursor);
}

/** Dump via mysqldump, compressé à la volée. Le mot de passe passe par un fichier temporaire (pas visible dans ps). */
function dg_backup_db_mysqldump(array $cfg, $bin)
{
    $cnf = tempnam(sys_get_temp_dir(), 'dgc');
    file_put_contents($cnf, "[client]\nuser=\"" . addcslashes($cfg['user'], "\"\\") . "\"\npassword=\""
        . addcslashes($cfg['pass'], "\"\\") . "\"\nhost=\"" . addcslashes($cfg['host'], "\"\\") . "\"\nport=" . (int) $cfg['port'] . "\n");
    @chmod($cnf, 0600);
    register_shutdown_function(function () use ($cnf) {
        @unlink($cnf);
    });

    $cmd = escapeshellarg($bin) . ' --defaults-extra-file=' . escapeshellarg($cnf)
        . ' --single-transaction --quick --routines --triggers --no-tablespaces --default-character-set=utf8mb4 '
        . escapeshellarg($cfg['name']) . ' 2>/dev/null';
    $pipe = popen($cmd, 'r');
    if ($pipe === false) {
        dg_backup_db_php($cfg, null);
    }

    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="db.sql.gz"');
    header('X-DG-Mode: mysqldump');
    header('X-DG-Cursor: done');
    header('X-Accel-Buffering: no');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $gz = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
    while (!feof($pipe)) {
        $data = fread($pipe, 262144);
        if ($data === false || $data === '') {
            continue;
        }
        echo deflate_add($gz, $data, ZLIB_NO_FLUSH);
        flush();
    }
    pclose($pipe);
    // Le dashboard vérifie la présence de « -- Dump completed » à la fin pour valider le dump.
    echo deflate_add($gz, '', ZLIB_FINISH);
    exit;
}

/** Dump en PHP pur, par lots de lignes, dans la limite du budget de temps. */
function dg_backup_db_php(array $cfg, $cursor)
{
    $pdo = dg_pdo($cfg);

    // Tables réelles d'abord, vues à la fin (elles dépendent des tables)
    $tables = [];
    $views = [];
    foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
        if ($row[1] === 'VIEW') {
            $views[] = $row[0];
        } else {
            $tables[] = $row[0];
        }
    }
    sort($tables, SORT_STRING);

    $t = $cursor !== null && isset($cursor['t']) ? max(0, (int) $cursor['t']) : 0;
    $r = $cursor !== null && isset($cursor['r']) ? max(0, (int) $cursor['r']) : 0;

    $out = fopen('php://temp/maxmemory:4194304', 'w+b'); // au-delà de 4 Mo, PHP passe sur disque
    $gz = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
    $write = function ($sql) use ($out, $gz) {
        fwrite($out, deflate_add($gz, $sql, ZLIB_NO_FLUSH));
    };

    if ($t === 0 && $r === 0) {
        $write("-- Dump DG-Web Agent " . DGAGENT_VERSION . " — base `" . $cfg['name'] . "` — " . date('Y-m-d H:i:s') . "\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
    }

    $start = microtime(true);
    $batch = 500;
    $next = null;
    while ($t < count($tables)) {
        $q = '`' . str_replace('`', '``', $tables[$t]) . '`';
        if ($r === 0) {
            $create = $pdo->query('SHOW CREATE TABLE ' . $q)->fetch(PDO::FETCH_NUM);
            $write("DROP TABLE IF EXISTS $q;\n" . $create[1] . ";\n\n");
        }
        while (true) {
            $rows = $pdo->query('SELECT * FROM ' . $q . ' LIMIT ' . (int) $r . ', ' . $batch)->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                break;
            }
            $cols = '(`' . implode('`, `', array_map(function ($c) {
                return str_replace('`', '``', $c);
            }, array_keys($rows[0]))) . '`)';
            $values = [];
            foreach ($rows as $row) {
                $vals = [];
                foreach ($row as $v) {
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } elseif (!preg_match('//u', (string) $v)) {
                        $vals[] = '0x' . bin2hex($v); // données binaires
                    } else {
                        $vals[] = $pdo->quote((string) $v);
                    }
                }
                $values[] = '(' . implode(',', $vals) . ')';
            }
            $write("INSERT INTO $q $cols VALUES\n" . implode(",\n", $values) . ";\n");
            $r += count($rows);
            if (count($rows) < $batch) {
                break;
            }
            if (microtime(true) - $start > DGAGENT_TIME_BUDGET) {
                $next = ['t' => $t, 'r' => $r];
                break 2;
            }
        }
        $write("\n");
        $t++;
        $r = 0;
        if (microtime(true) - $start > DGAGENT_TIME_BUDGET && $t < count($tables)) {
            $next = ['t' => $t, 'r' => 0];
            break;
        }
    }

    if ($next === null) {
        foreach ($views as $view) {
            $q = '`' . str_replace('`', '``', $view) . '`';
            $create = $pdo->query('SHOW CREATE VIEW ' . $q)->fetch(PDO::FETCH_NUM);
            $write("DROP VIEW IF EXISTS $q;\n" . $create[1] . ";\n\n");
        }
        $write("SET FOREIGN_KEY_CHECKS=1;\n-- Dump completed " . date('Y-m-d H:i:s') . "\n");
    }
    fwrite($out, deflate_add($gz, '', ZLIB_FINISH));

    $size = ftell($out);
    rewind($out);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="db.sql.gz"');
    header('Content-Length: ' . $size);
    header('X-DG-Mode: php');
    header('X-DG-Cursor: ' . ($next === null ? 'done' : json_encode($next)));
    header('X-DG-Tables: ' . count($tables));
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    fpassthru($out);
    fclose($out);
    exit;
}

/**
 * backup_files : archive zip des fichiers du site, découpée en parties.
 * Paramètres : offset (index du premier fichier, défaut 0), max_mb (taille cible d'une partie, 10 à 1024, défaut 200).
 * En-têtes de réponse : X-DG-Next-Offset (offset suivant, ou « done »), X-DG-Total-Files.
 */
function dg_action_backup_files(array $params)
{
    if (!class_exists('ZipArchive')) {
        dg_json(['ok' => false, 'error' => 'Extension zip absente sur ce serveur.'], 500);
    }
    @set_time_limit(0);
    $offset = dg_int($params, 'offset', 0, 0, PHP_INT_MAX);
    $maxBytes = dg_int($params, 'max_mb', 200, 10, 1024) * 1048576;

    $root = dg_site_root();
    $self = basename(__FILE__);
    $files = dg_list_files($root, dg_excludes(DGAGENT_BACKUP_EXCLUDES), function ($rel) use ($self) {
        $name = basename($rel);
        // On n'archive ni l'agent (il contient la clé), ni les archives/sauvegardes existantes
        return $name !== $self && !preg_match('/\.(zip|tar|gz|tgz|sql|bak|wpress)$/i', $name);
    });
    $total = count($files);

    $tmp = tempnam(sys_get_temp_dir(), 'dgz');
    register_shutdown_function(function () use ($tmp) {
        @unlink($tmp);
    });
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        dg_json(['ok' => false, 'error' => 'Impossible de créer l\'archive temporaire.'], 500);
    }

    $start = microtime(true);
    $bytes = 0;
    $i = $offset;
    for (; $i < $total; $i++) {
        $path = $root . '/' . $files[$i];
        $size = (int) @filesize($path);
        // Partie pleine (taille ou temps) : on s'arrête, sauf si la partie est encore vide
        if ($i > $offset && ($bytes + $size > $maxBytes || microtime(true) - $start > DGAGENT_TIME_BUDGET / 2)) {
            break;
        }
        if (!is_readable($path)) {
            continue;
        }
        $zip->addFile($path, $files[$i]);
        // Inutile de recompresser ce qui l'est déjà (images, vidéos, PDF…)
        if (method_exists($zip, 'setCompressionName') && preg_match('/\.(jpe?g|png|gif|webp|avif|mp4|webm|mp3|pdf|woff2?|7z|rar)$/i', $files[$i])) {
            $zip->setCompressionName($files[$i], ZipArchive::CM_STORE);
        }
        $bytes += $size;
    }
    if ($zip->numFiles === 0) {
        $zip->addFromString('.dg-empty', ''); // ZipArchive refuse d'écrire une archive vide
    }
    $zip->close();

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="files-' . $offset . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    header('X-DG-Next-Offset: ' . ($i >= $total ? 'done' : $i));
    header('X-DG-Total-Files: ' . $total);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    readfile($tmp);
    exit;
}

// ---------------------------------------------------------------- maintenance

function dg_htaccess_path()
{
    return __DIR__ . '/.htaccess';
}

function dg_maintenance_active()
{
    $f = dg_htaccess_path();
    return is_file($f) && strpos((string) @file_get_contents($f), '# BEGIN DG-MAINTENANCE') !== false;
}

/** Retire le bloc de maintenance d'un contenu .htaccess. */
function dg_strip_maintenance_block($content)
{
    return (string) preg_replace('/# BEGIN DG-MAINTENANCE.*?# END DG-MAINTENANCE\R*/s', '', $content);
}

/**
 * maintenance_on : page de maintenance (503 + Retry-After) pour tout le monde sauf l'IP de l'administrateur.
 * Fonctionne en ajoutant un bloc balisé en tête du .htaccess (une copie de l'original est conservée).
 * Paramètres : ip (IP supplémentaire autorisée), retry_after (secondes, défaut 3600), message (texte affiché).
 */
function dg_action_maintenance_on(array $params)
{
    $ips = array_filter(array_map('trim', explode(',', DGAGENT_ADMIN_IP)));
    if (!empty($params['ip']) && is_string($params['ip'])) {
        $ips[] = trim($params['ip']);
    }
    $ips = array_values(array_unique(array_filter($ips, function ($ip) {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    })));
    $retry = dg_int($params, 'retry_after', 3600, 60, 86400);
    $message = isset($params['message']) && is_string($params['message']) && trim($params['message']) !== ''
        ? dg_substr(trim($params['message']), 500)
        : 'Le site fait l\'objet d\'une maintenance. Il sera de retour très bientôt.';

    // Page affichée aux visiteurs
    $html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>Maintenance en cours</title><style>'
        . 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#F6F7F9;color:#1F2933;'
        . 'font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;padding:24px}'
        . 'main{max-width:520px;text-align:center}h1{font-size:26px;margin:0 0 12px}p{margin:0;color:#52606D}'
        . '</style></head><body><main><h1>Maintenance en cours</h1><p>'
        . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></main></body></html>';
    if (@file_put_contents(__DIR__ . '/dg-maintenance.html', $html) === false) {
        dg_json(['ok' => false, 'error' => 'Impossible d\'écrire la page de maintenance (droits d\'écriture).'], 500);
    }

    // Chemin web du dossier de l'agent (utile si le site est dans un sous-dossier)
    $base = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/')), '/');
    $agent = preg_quote(basename(__FILE__), '/');

    $block = "# BEGIN DG-MAINTENANCE\n"
        . "# Ajouté par DG-Web Agent le " . date('Y-m-d H:i') . ". Ne pas modifier : retiré automatiquement.\n"
        . "<IfModule mod_rewrite.c>\nRewriteEngine On\n";
    foreach ($ips as $ip) {
        $block .= 'RewriteCond %{REMOTE_ADDR} !^' . preg_quote($ip, '/') . "$\n";
    }
    $block .= "RewriteCond %{REQUEST_URI} !/" . $agent . "$\n"
        . "RewriteCond %{REQUEST_URI} !/dg-maintenance\\.html$\n"
        . "RewriteRule ^ - [R=503,L]\n</IfModule>\n"
        . "ErrorDocument 503 " . $base . "/dg-maintenance.html\n"
        . "<IfModule mod_headers.c>\nHeader always set Retry-After \"" . $retry . "\"\n</IfModule>\n"
        . "# END DG-MAINTENANCE\n\n";

    $file = dg_htaccess_path();
    $current = is_file($file) ? (string) file_get_contents($file) : '';
    if (!is_file($file . '.dg-backup')) {
        @file_put_contents($file . '.dg-backup', $current); // copie de sécurité de l'original
    }
    if (@file_put_contents($file, $block . dg_strip_maintenance_block($current), LOCK_EX) === false) {
        dg_json(['ok' => false, 'error' => 'Impossible de modifier le .htaccess (droits d\'écriture).'], 500);
    }
    dg_json(['ok' => true, 'data' => ['maintenance' => true, 'allowed_ips' => $ips, 'retry_after' => $retry]]);
}

/** maintenance_off : retire le bloc du .htaccess et la page de maintenance. */
function dg_action_maintenance_off(array $params)
{
    $file = dg_htaccess_path();
    if (is_file($file)) {
        $content = dg_strip_maintenance_block((string) file_get_contents($file));
        if (trim($content) === '') {
            @unlink($file); // le .htaccess n'existait pas avant la maintenance : on ne laisse pas de fichier vide
        } elseif (@file_put_contents($file, $content, LOCK_EX) === false) {
            dg_json(['ok' => false, 'error' => 'Impossible de modifier le .htaccess (droits d\'écriture).'], 500);
        }
    }
    @unlink(__DIR__ . '/dg-maintenance.html');
    @unlink($file . '.dg-backup');
    dg_json(['ok' => true, 'data' => ['maintenance' => false]]);
}

// ---------------------------------------------------------------- cache

/**
 * cache_clear : vide les dossiers de cache connus (Laravel, WordPress, dossier cache/ générique).
 * Seuls les fichiers sont supprimés ; les dossiers et les fichiers de garde (.gitignore, index.php…) restent.
 */
function dg_action_cache_clear(array $params)
{
    $root = dg_site_root();
    $targets = [
        'storage/framework/cache/data', // Laravel : cache applicatif
        'storage/framework/views',      // Laravel : vues Blade compilées
        'bootstrap/cache',              // Laravel : config/routes en cache (régénérés automatiquement)
        'wp-content/cache',             // WordPress : plugins de cache
        'cache',                        // dossier générique
    ];
    $keep = ['.gitignore', '.htaccess', 'index.php', 'index.html'];

    $result = [];
    foreach ($targets as $rel) {
        $base = $root . '/' . $rel;
        if (!is_dir($base) && $root !== __DIR__) {
            $base = __DIR__ . '/' . $rel;
        }
        if (!is_dir($base) || is_link($base)) {
            continue;
        }
        $deleted = 0;
        $failed = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            /** @var SplFileInfo $item */
            if ($item->isLink() || in_array($item->getFilename(), $keep, true)) {
                continue;
            }
            if ($item->isFile()) {
                @unlink($item->getPathname()) ? $deleted++ : $failed++;
            } elseif ($item->isDir()) {
                @rmdir($item->getPathname()); // échoue sans conséquence si le dossier n'est pas vide
            }
        }
        $result[] = ['path' => $rel, 'deleted' => $deleted, 'failed' => $failed];
    }
    $opcache = function_exists('opcache_reset') ? @opcache_reset() : false;
    dg_json(['ok' => true, 'data' => ['cleared' => $result, 'opcache_reset' => (bool) $opcache]]);
}
