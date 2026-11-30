<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Rendu des templates PHP du dossier views/.
 * Le template est rendu en premier, puis inséré dans le layout via $content.
 */
final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'app'): void
    {
        $content = self::capture($template, $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        echo self::capture('layout/' . $layout, $data + ['content' => $content]);
    }

    /** Rend un template et renvoie le HTML produit. */
    public static function capture(string $template, array $data = []): string
    {
        if (!preg_match('#^[a-z0-9_/-]+$#', $template)) {
            throw new \InvalidArgumentException('Nom de vue invalide');
        }
        $file = BASE_PATH . '/views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Vue introuvable : ' . $template);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    /** Inclut un fragment (views/partials/...) depuis une vue. */
    public static function partial(string $name, array $data = []): void
    {
        echo self::capture('partials/' . $name, $data);
    }
}
