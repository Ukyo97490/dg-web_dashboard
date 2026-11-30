<?php
/**
 * Icônes SVG de la maquette. Usage : View::partial('icon', ['name' => 'sites']).
 * @var string $name
 */
$size = $size ?? 16;
$paths = [
    'overview' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    'sites'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
    'backups'  => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    'alerts'   => '<path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2zM10 21h4"/>',
    'reports'  => '<path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6"/>',
    'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
    'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
    'plus'     => '<path d="M12 5v14M5 12h14"/>',
];
$stroke = ['search' => 2, 'plus' => 2.4][$name] ?? 1.8;
?>
<svg width="<?= (int) $size ?>" height="<?= (int) $size ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="<?= $stroke ?>" aria-hidden="true"><?= $paths[$name] ?? '' ?></svg>
