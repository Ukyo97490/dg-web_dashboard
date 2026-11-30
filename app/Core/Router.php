<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Routeur minimal : associe « MÉTHODE /chemin/{param} » à [Contrôleur, méthode].
 * Les paramètres {id} n'acceptent que des chiffres, {slug} des lettres/chiffres/tirets.
 */
final class Router
{
    /** @var array<int, array{method:string, regex:string, handler:array, auth:bool}> */
    private array $routes = [];

    public function get(string $path, array $handler, bool $auth = true): void
    {
        $this->add('GET', $path, $handler, $auth);
    }

    public function post(string $path, array $handler, bool $auth = true): void
    {
        $this->add('POST', $path, $handler, $auth);
    }

    private function add(string $method, string $path, array $handler, bool $auth): void
    {
        $regex = preg_replace(
            ['#\{id\}#', '#\{slug\}#'],
            ['(\d+)', '([a-z0-9-]+)'],
            rtrim($path, '/') ?: '/'
        );
        $this->routes[] = [
            'method'  => $method,
            'regex'   => '#^' . $regex . '$#',
            'handler' => $handler,
            'auth'    => $auth,
        ];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $base = rtrim((string) Config::get('base_path', ''), '/');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $path = rtrim($path, '/') ?: '/';

        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }
            if ($route['auth'] && !Auth::check()) {
                if (self::wantsJson()) {
                    Response::json(['error' => 'Session expirée'], 401);
                }
                redirect('/login');
            }
            array_shift($m);
            [$class, $action] = $route['handler'];
            (new $class())->$action(...array_map('intval', $m));
            return;
        }

        if ($pathMatched) {
            Response::error(405, 'Méthode non autorisée');
        }
        Response::error(404, 'Page introuvable');
    }

    public static function wantsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }
}
