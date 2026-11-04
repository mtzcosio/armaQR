<?php
/**
 * robots.txt (la regla de .htaccess manda /robots.txt aquí): deja fuera de los buscadores los
 * paneles, las acciones y las ligas cortas de los QR, y avisa dónde está el sitemap.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

$privadas = ['app/', 'admin/', 'auth/', 'webhooks/', 'r/', 'r.php', 'ejemplo.php'];
echo "User-agent: *\n";
foreach ($privadas as $ruta) {
    echo 'Disallow: ' . url($ruta) . "\n";
}
echo "\nSitemap: " . url_absoluta('sitemap.xml') . "\n";
