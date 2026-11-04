<?php
/**
 * sitemap.xml (la regla de .htaccess manda /sitemap.xml aquí): las páginas públicas que deben salir
 * en buscadores. Son las mismas que llevan liga canónica en pagina_inicio().
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/qr_tipos.php';

/** Páginas del sitemap: [ruta, archivo del que sale la fecha de modificación, prioridad]. */
function sitemap_paginas(): array
{
    $paginas = [['', 'index.php', '1.0']];
    foreach (array_keys(QR_TIPOS_DINAMICOS) as $tipo) {
        $paginas[] = ['tipo.php?t=' . $tipo, 'includes/qr_tipos_info.php', '0.8'];
    }
    $paginas[] = ['registro.php', 'registro.php', '0.6'];
    $paginas[] = ['privacidad.php', 'privacidad.php', '0.3'];
    $paginas[] = ['terminos.php', 'terminos.php', '0.3'];
    return $paginas;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach (sitemap_paginas() as [$ruta, $archivo, $prioridad]) {
    $fecha = date('Y-m-d', (int) filemtime(__DIR__ . '/' . $archivo));
    echo '  <url><loc>' . e(url_absoluta($ruta)) . '</loc><lastmod>' . $fecha . '</lastmod><priority>' . $prioridad . "</priority></url>\n";
}
echo "</urlset>\n";
