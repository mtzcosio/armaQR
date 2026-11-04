<?php

declare(strict_types=1);

// Buscadores: robots.txt, sitemap.xml, liga canónica y noindex de las páginas que no deben salir.
$_SERVER['HTTP_HOST'] = 'www.armaqr.com';
$_SERVER['HTTPS'] = 'on';

require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/sitemap.php';

$fallas = [];
$prueba = function (string $nombre, bool $ok) use (&$fallas) {
    if (!$ok) $fallas[] = $nombre;
};
$raiz = dirname(__DIR__);

$prueba('url_absoluta quita el www', str_starts_with(url_absoluta('tipo.php'), 'https://armaqr.com/'));

// robots.txt
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($raiz . '/robots.php'), $salida);
$robots = implode("\n", $salida);
foreach (['app/', 'admin/', 'auth/', 'r/'] as $ruta) {
    $prueba("robots: bloquea $ruta", str_contains($robots, 'Disallow: ' . url($ruta)));
}
$prueba('robots: no bloquea assets (Google necesita CSS y JS)', !str_contains($robots, 'assets'));
$prueba('robots: anuncia el sitemap', str_contains($robots, 'Sitemap: ') && str_contains($robots, 'sitemap.xml'));

// sitemap.xml
$rutas = array_column(sitemap_paginas(), 0);
$prueba('sitemap: incluye la portada', in_array('', $rutas, true));
foreach (array_keys(QR_TIPOS_DINAMICOS) as $tipo) {
    $prueba("sitemap: incluye tipo.php?t=$tipo", in_array('tipo.php?t=' . $tipo, $rutas, true));
}
foreach (sitemap_paginas() as [$ruta, $archivo]) {
    $prueba("sitemap: existe $archivo", is_file($raiz . '/' . $archivo));
}

// <head>: las páginas con descripción llevan canónica; las demás, noindex.
$cabeza = function (array $argumentos): string {
    ob_start();
    pagina_inicio(...$argumentos);
    return (string) ob_get_clean();
};
$conDescripcion = $cabeza(['Menú', 'publico', '', [], 'Descripción', 'tipo.php?t=menu']);
$prueba('canónica en página con descripción', str_contains($conDescripcion, '<link rel="canonical" href="https://armaqr.com/' . ltrim(url('tipo.php?t=menu'), '/') . '">'));
$prueba('página con descripción no lleva noindex', !str_contains($conDescripcion, 'noindex'));
$sinDescripcion = $cabeza(['Iniciar sesión']);
$prueba('página sin descripción lleva noindex', str_contains($sinDescripcion, '<meta name="robots" content="noindex, follow">'));
$prueba('página sin descripción no lleva canónica', !str_contains($sinDescripcion, 'canonical'));

if ($fallas) {
    fwrite(STDERR, "Fallas:\n  " . implode("\n  ", $fallas) . "\n");
    exit(1);
}
echo "SEO: robots, sitemap, canónica y noindex correctos.\n";
