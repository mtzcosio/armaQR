<?php

declare(strict_types=1);

// Páginas de los QR dinámicos (includes/qr_paginas.php): validación, destinos y archivos .vcf/.ics.
// No escribe en la BD ni sube archivos.
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/qr_paginas_form.php';
require_once dirname(__DIR__) . '/includes/qr_pagina_vista.php';

$fallas = [];
$prueba = function (string $nombre, bool $ok, string $detalle = '') use (&$fallas) {
    if (!$ok) $fallas[] = $nombre . ($detalle !== '' ? "  [{$detalle}]" : '');
};
$pagina = fn(string $tipo, array $v, array $anterior = []) => qr_pagina_contenido($tipo, ['pg' => [$tipo => $v]], [], $anterior);
$falla = function (string $tipo, array $v) use ($pagina) {
    try { $pagina($tipo, $v); return null; } catch (QrInvalido $e) { return $e->getMessage(); }
};

// --- Redirecciones ---
$prueba('Sitio web usa los campos del estático', qr_pagina_contenido('url', ['url' => 'tunegocio.mx'], [])['texto'] === 'https://tunegocio.mx');
$prueba('Facebook: nombre de página', $pagina('facebook', ['url' => 'cafeluna'])['texto'] === 'https://www.facebook.com/cafeluna');
$prueba('Facebook: enlace completo', $pagina('facebook', ['url' => 'https://m.facebook.com/cafeluna'])['texto'] === 'https://m.facebook.com/cafeluna');
$prueba('Facebook: otro dominio no', $falla('facebook', ['url' => 'https://evil.com/facebook.com']) !== null);
$prueba('Instagram: @usuario', $pagina('instagram', ['url' => '@cafe.luna'])['texto'] === 'https://www.instagram.com/cafe.luna/');
$prueba('Instagram: otro dominio no', $falla('instagram', ['url' => 'https://instagram.com.evil.mx/x']) !== null);

// --- Páginas: 'texto' vacío (r.php muestra la página) ---
$enlaces = $pagina('enlaces', ['titulo' => ' Café Luna ', 'enlaces' => [
    ['texto' => 'Tienda', 'url' => 'tienda.cafeluna.mx'], ['texto' => '', 'url' => ''], ['texto' => '', 'url' => 'https://cafeluna.mx/blog'],
]]);
$prueba('Enlaces: sin URL de destino', $enlaces['texto'] === '');
$prueba('Enlaces: título recortado', $enlaces['campos']['titulo'] === 'Café Luna');
$prueba('Enlaces: ignora filas vacías y completa https', $enlaces['campos']['enlaces'] === [
    ['texto' => 'Tienda', 'url' => 'https://tienda.cafeluna.mx'], ['texto' => 'cafeluna.mx', 'url' => 'https://cafeluna.mx/blog'],
], json_encode($enlaces['campos']['enlaces']));
$prueba('Enlaces: sin enlaces', $falla('enlaces', ['titulo' => 'X', 'enlaces' => [['texto' => '', 'url' => '']]]) !== null);
$prueba('Enlaces: texto sin URL', $falla('enlaces', ['titulo' => 'X', 'enlaces' => [['texto' => 'Tienda', 'url' => '']]]) !== null);
$prueba('Enlaces: javascript: no', $falla('enlaces', ['titulo' => 'X', 'enlaces' => [['texto' => 'a', 'url' => 'javascript:alert(1)']]]) !== null);
$prueba('Enlaces: máximo ' . QR_PAGINA_MAX_ENLACES, count($pagina('enlaces', ['titulo' => 'X', 'enlaces' => array_fill(0, 30, ['texto' => 'a', 'url' => 'a.mx'])])['campos']['enlaces']) === QR_PAGINA_MAX_ENLACES);

$menu = $pagina('menu', ['titulo' => 'Taquería', 'secciones' => [
    ['nombre' => 'Tacos', 'platillos' => [['nombre' => 'Pastor', 'precio' => '95', 'descripcion' => ''], ['nombre' => '', 'precio' => '', 'descripcion' => '']]],
    ['nombre' => '', 'platillos' => [['nombre' => '', 'precio' => '', 'descripcion' => '']]],
]]);
$prueba('Menú: secciones y platillos vacíos se ignoran', count($menu['campos']['secciones']) === 1 && count($menu['campos']['secciones'][0]['platillos']) === 1);
$prueba('Menú: sin platillos', $falla('menu', ['titulo' => 'X', 'secciones' => [['nombre' => 'Tacos', 'platillos' => []]]]) !== null);
$prueba('Menú: platillo sin nombre', $falla('menu', ['titulo' => 'X', 'secciones' => [['nombre' => 'T', 'platillos' => [['precio' => '10']]]]]) !== null);
$prueba('Menú: sección sin nombre', $falla('menu', ['titulo' => 'X', 'secciones' => [['nombre' => '', 'platillos' => [['nombre' => 'A']]]]]) !== null);

// Menú: etiquetas, agotado, horario, cabecera y galería
$menuMas = $pagina('menu', ['titulo' => 'Don Chuy', 'whatsapp' => '55 1234 5678', 'direccion' => 'Centro 1', 'resena' => 'g.page/r/abc123/review',
    'redes' => ['instagram' => 'instagram.com/donchuy'],
    'horario' => ['2' => ['abre' => '13:00', 'cierra' => '23:00'], '5' => ['abre' => '18:00', 'cierra' => '02:00'], '7' => ['abre' => '', 'cierra' => '']],
    'secciones' => [
        ['nombre' => 'Tacos', 'platillos' => [['nombre' => 'Pastor', 'etiquetas' => ['picante', 'inventada', 'recomendado'], 'agotado' => '1'], ['nombre' => 'Suadero']]],
        ['nombre' => 'Bebidas <b>', 'platillos' => [['nombre' => 'Horchata']]],
    ]], ['imagenes' => ['assets/uploads/paginas/' . str_repeat('c', 32) . '.png']])['campos'];
$pastor = $menuMas['secciones'][0]['platillos'][0];
$prueba('Menú: etiquetas válidas y en orden', $pastor['etiquetas'] === ['recomendado', 'picante'], json_encode($pastor['etiquetas']));
$prueba('Menú: agotado', $pastor['agotado'] === true && $menuMas['secciones'][0]['platillos'][1]['agotado'] === false && $menuMas['secciones'][0]['platillos'][1]['etiquetas'] === []);
$prueba('Menú: horario sin los días vacíos', $menuMas['horario'] === [2 => ['abre' => '13:00', 'cierra' => '23:00'], 5 => ['abre' => '18:00', 'cierra' => '02:00']], json_encode($menuMas['horario']));
$prueba('Menú: día con una sola hora', $falla('menu', ['titulo' => 'X', 'horario' => ['1' => ['abre' => '13:00', 'cierra' => '']], 'secciones' => [['nombre' => 'T', 'platillos' => [['nombre' => 'A']]]]]) !== null);
$prueba('Menú: abre y cierra a la misma hora', $falla('menu', ['titulo' => 'X', 'horario' => ['1' => ['abre' => '13:00', 'cierra' => '13:00']], 'secciones' => [['nombre' => 'T', 'platillos' => [['nombre' => 'A']]]]]) !== null);
$prueba('Menú: hora inválida', $falla('menu', ['titulo' => 'X', 'horario' => ['1' => ['abre' => '25:00', 'cierra' => '13:00']], 'secciones' => [['nombre' => 'T', 'platillos' => [['nombre' => 'A']]]]]) !== null);
$prueba('Menú: WhatsApp, redes y galería conservada', $menuMas['whatsapp'] === '5512345678' && isset($menuMas['redes']['instagram']) && count($menuMas['imagenes']) === 1 && $menu['campos']['imagenes'] === [] && $menu['campos']['horario'] === []);

$prueba('Menú: enlace para calificar en Google', $menuMas['resena'] === 'https://g.page/r/abc123/review' && $menu['campos']['resena'] === ''
    && $pagina('menu', ['titulo' => 'X', 'resena' => 'https://maps.app.goo.gl/AbC', 'secciones' => [['nombre' => 'T', 'platillos' => [['nombre' => 'A']]]]])['campos']['resena'] === 'https://maps.app.goo.gl/AbC'
    && $pagina('menu', ['titulo' => 'X', 'resena' => 'https://search.google.com/local/writereview?placeid=ChIJ', 'secciones' => [['nombre' => 'T', 'platillos' => [['nombre' => 'A']]]]])['campos']['resena'] !== '');
$prueba('Menú: calificar solo con enlaces de Google', $falla('menu', ['titulo' => 'X', 'resena' => 'https://google.com.evil.mx/review', 'secciones' => [['nombre' => 'T', 'platillos' => [['nombre' => 'A']]]]]) !== null
    && $falla('menu', ['titulo' => 'X', 'resena' => 'javascript:alert(1)', 'secciones' => [['nombre' => 'T', 'platillos' => [['nombre' => 'A']]]]]) !== null);

// Abierto ahora (2026-12-29 es martes; 2027-01-01, viernes)
$estado = fn(string $momento) => qr_pagina_menu_estado($menuMas['horario'], new DateTimeImmutable($momento));
$prueba('Menú: abierto en horario', $estado('2026-12-29 14:00') === ['abierto' => true, 'texto' => 'cierra a las 23:00']);
$prueba('Menú: antes de abrir', $estado('2026-12-29 09:00') === ['abierto' => false, 'texto' => 'abre hoy a las 13:00']);
$prueba('Menú: al cerrar, el siguiente día que abre', $estado('2026-12-29 23:00') === ['abierto' => false, 'texto' => 'abre el viernes a las 18:00'], json_encode($estado('2026-12-29 23:00')));
$prueba('Menú: después de medianoche sigue abierto', $estado('2027-01-02 01:30') === ['abierto' => true, 'texto' => 'cierra a las 02:00']);
$prueba('Menú: mañana', $estado('2027-01-01 03:00')['texto'] === 'abre hoy a las 18:00' && $estado('2026-12-28 20:00')['texto'] === 'abre mañana a las 13:00');
$prueba('Menú: domingo a lunes de madrugada', qr_pagina_menu_estado([7 => ['abre' => '20:00', 'cierra' => '03:00']], new DateTimeImmutable('2026-12-28 02:00'))['abierto'] === true);
$prueba('Menú: sin horario no hay estado', qr_pagina_menu_estado([]) === null);

ob_start();
qr_pagina_mostrar(['tipo_contenido' => 'menu', 'campos' => $menuMas, 'codigo_corto' => 'abc234', 'diseno' => '{}', 'marca_agua' => 0, 'activo' => 1]);
$paginaMenu = ob_get_clean();
$prueba('Menú: contacto al final, sin «Guardar»', str_contains($paginaMenu, 'class="vcard-cabeza"') && strpos($paginaMenu, 'class="vcard-acciones"') > strpos($paginaMenu, 'id="menu-seccion-2"') && strpos($paginaMenu, 'class="vcard-redes"') > strpos($paginaMenu, 'id="menu-seccion-2"') && str_contains($paginaMenu, 'class="vcard-accion principal" href="https://wa.me/525512345678"')
    && str_contains($paginaMenu, '>Instagram</span></a>') && !str_contains($paginaMenu, 'descargar=vcf'));
$prueba('Menú: índice de secciones escapado', str_contains($paginaMenu, 'data-menu-indice') && str_contains($paginaMenu, 'href="#menu-seccion-2">Bebidas &lt;b&gt;</a>') && str_contains($paginaMenu, 'id="menu-seccion-2"'));
$prueba('Menú: etiquetas y agotado en la página', str_contains($paginaMenu, '<li class="agotado">') && str_contains($paginaMenu, 'menu-etiqueta-picante') && str_contains($paginaMenu, '>Agotado</li>'));
$prueba('Menú: botón para calificar en Google', str_contains($paginaMenu, 'class="menu-resena"') && str_contains($paginaMenu, 'href="https://g.page/r/abc123/review"')
    && strpos($paginaMenu, 'class="menu-resena"') < strpos($paginaMenu, 'class="vcard-acciones"'));
$prueba('Menú: horario, estado y galería', str_contains($paginaMenu, 'class="menu-estado') && str_contains($paginaMenu, '<h2>Horario</h2>') && substr_count($paginaMenu, '>Cerrado</span>') === 5 && str_contains($paginaMenu, 'data-visor'));
ob_start();
qr_pagina_mostrar(['tipo_contenido' => 'menu', 'campos' => $menu['campos'], 'codigo_corto' => 'abc234', 'diseno' => '{}', 'marca_agua' => 0, 'activo' => 1]);
$paginaMenu = ob_get_clean();
$prueba('Menú: sin horario, galería ni índice con una sección', !str_contains($paginaMenu, 'menu-estado') && !str_contains($paginaMenu, '<h2>Horario</h2>') && !str_contains($paginaMenu, 'data-visor') && !str_contains($paginaMenu, 'data-menu-indice') && !str_contains($paginaMenu, 'menu-resena'));
$prueba('Precio numérico con formato', qr_pagina_precio('95') === '$95' && qr_pagina_precio('1,250.5') === '$1,250.50');
$prueba('Precio en texto se respeta', qr_pagina_precio('Desde 80') === 'Desde 80');

$cupon = $pagina('cupon', ['titulo' => '2x1', 'codigo' => 'LUNA20', 'vigencia' => '2026-12-31']);
$prueba('Cupón: vigencia', $cupon['campos']['vigencia'] === '2026-12-31');
$prueba('Cupón: fecha inválida', $falla('cupon', ['titulo' => 'X', 'vigencia' => '2026-02-30']) !== null);

$evento = $pagina('evento', ['titulo' => 'Jazz', 'inicio' => '2026-11-07T20:00', 'fin' => '', 'lugar' => 'Foro', 'direccion' => 'Centro']);
$prueba('Evento: fecha de datetime-local', $evento['campos']['inicio'] === '2026-11-07 20:00');
$prueba('Evento: sin inicio', $falla('evento', ['titulo' => 'Jazz']) !== null);
$prueba('Evento: termina antes de empezar', $falla('evento', ['titulo' => 'J', 'inicio' => '2026-11-07T20:00', 'fin' => '2026-11-07T19:00']) !== null);

$wifi = $pagina('wifi', ['red' => 'Clientes', 'clave' => 'secreta', 'seguridad' => 'WPA']);
$prueba('Wi-Fi: página con red y clave', $wifi['texto'] === '' && $wifi['campos']['red'] === 'Clientes' && $wifi['campos']['clave'] === 'secreta');
$prueba('Wi-Fi: sin clave', $falla('wifi', ['red' => 'R', 'seguridad' => 'WPA']) !== null);

$prueba('Video: YouTube', qr_pagina_video_incrustado('https://youtu.be/dQw4w9WgXcQ') === 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
$prueba('Video: YouTube con parámetros', qr_pagina_video_incrustado('https://www.youtube.com/watch?si=x&v=dQw4w9WgXcQ&t=3') === 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
$prueba('Video: Vimeo', qr_pagina_video_incrustado('https://vimeo.com/76979871') === 'https://player.vimeo.com/video/76979871');
$prueba('Video: otro sitio no', $falla('video', ['url' => 'https://example.com/video.mp4']) !== null);

$redes = $pagina('redes', ['titulo' => 'Café', 'redes' => ['instagram' => 'instagram.com/cafe', 'tiktok' => '', 'otra' => 'https://x.mx']]);
$prueba('Redes: solo las conocidas', $redes['campos']['redes'] === ['instagram' => 'https://instagram.com/cafe']);
$prueba('Redes: sin ninguna', $falla('redes', ['titulo' => 'Café', 'redes' => []]) !== null);

$prueba('Empresa: correo inválido', $falla('empresa', ['nombre' => 'X', 'email' => 'no']) !== null);
$prueba('vCard: sin nombre', $falla('vcard', ['nombre' => '']) !== null);
$vcardWa = $pagina('vcard', ['nombre' => 'Ana', 'whatsapp' => '55 1234-5678', 'whatsapp_mensaje' => 'Hola, ¿qué tal?',
    'redes' => ['linkedin' => 'linkedin.com/in/ana', 'x' => 'https://x.com/ana', 'facebook' => '']])['campos'];
$prueba('vCard: WhatsApp solo dígitos', $vcardWa['whatsapp'] === '5512345678');
$prueba('vCard: enlace de WhatsApp', qr_pagina_whatsapp_url($vcardWa['whatsapp'], $vcardWa['whatsapp_mensaje']) === 'https://wa.me/525512345678?text=Hola%2C%20%C2%BFqu%C3%A9%20tal%3F');
$prueba('vCard: redes opcionales', $vcardWa['redes'] === ['x' => 'https://x.com/ana', 'linkedin' => 'https://linkedin.com/in/ana'], json_encode($vcardWa['redes']));
$prueba('vCard: sin WhatsApp ni redes', ($v0 = $pagina('vcard', ['nombre' => 'Ana', 'whatsapp_mensaje' => 'Hola'])['campos'])['whatsapp'] === '' && $v0['whatsapp_mensaje'] === '' && $v0['redes'] === []);
$prueba('vCard: WhatsApp inválido', $falla('vcard', ['nombre' => 'Ana', 'whatsapp' => '12345']) !== null);
$prueba('vCard: red inválida', $falla('vcard', ['nombre' => 'Ana', 'redes' => ['linkedin' => 'javascript:alert(1)']]) !== null);
$prueba('vCard: perfiles en el .vcf', str_contains(qr_pagina_vcard($vcardWa), 'X-SOCIALPROFILE;TYPE=linkedin:https://linkedin.com/in/ana') && str_contains(qr_pagina_vcard($vcardWa), 'X-SOCIALPROFILE;TYPE=twitter:'));
ob_start();
qr_pagina_mostrar(['tipo_contenido' => 'vcard', 'campos' => $vcardWa, 'codigo_corto' => 'abc234', 'diseno' => '{}', 'marca_agua' => 0, 'activo' => 1]);
$paginaVcard = ob_get_clean();
$prueba('vCard: botón de WhatsApp y redes en íconos', str_contains($paginaVcard, 'href="https://wa.me/525512345678?text=') && str_contains($paginaVcard, '>LinkedIn</span></a>') && str_contains($paginaVcard, '>X (Twitter)</span></a>') && substr_count($paginaVcard, 'class="vcard-red"') === 2);
$prueba('vCard: acciones en íconos', str_contains($paginaVcard, 'class="vcard-accion principal" href="' . url('r/abc234') . '?descargar=vcf"') && str_contains($paginaVcard, 'data-compartir') && !str_contains($paginaVcard, '>Llamar<'));
$prueba('vCard: sin foto, iniciales y fondo de color', str_contains($paginaVcard, 'vcard-iniciales') && str_contains($paginaVcard, '<div class="vcard-fondo"></div>'));
$portadaPrevia = 'assets/uploads/paginas/' . str_repeat('a', 32) . '.jpg';
$vcardFondo = $pagina('vcard', ['nombre' => 'Ana', 'telefono' => '55 1234 5678'], ['portada' => $portadaPrevia])['campos'];
$prueba('vCard: conserva la foto de fondo al editar', $vcardFondo['portada'] === $portadaPrevia && in_array($portadaPrevia, qr_pagina_rutas($vcardFondo), true));
$prueba('vCard: quitar la foto de fondo', $pagina('vcard', ['nombre' => 'Ana', 'quitar_portada' => '1'], ['portada' => $portadaPrevia])['campos']['portada'] === null);
ob_start();
qr_pagina_mostrar(['tipo_contenido' => 'vcard', 'campos' => $vcardFondo, 'codigo_corto' => 'abc234', 'diseno' => '{}', 'marca_agua' => 0, 'activo' => 1]);
$paginaFondo = ob_get_clean();
$prueba('vCard: foto de fondo y botón Llamar', str_contains($paginaFondo, '<div class="vcard-fondo"><img src="' . url($portadaPrevia) . '"') && str_contains($paginaFondo, 'href="tel:5512345678"'));
ob_start();
qr_pagina_mostrar(['tipo_contenido' => 'vcard', 'campos' => ['nombre' => 'Ana', 'cargo' => '', 'empresa' => '', 'telefono' => '', 'email' => '', 'web' => '', 'direccion' => '', 'nota' => '', 'imagen' => null], 'codigo_corto' => 'abc234', 'diseno' => '{}', 'marca_agua' => 0, 'activo' => 1]);
$prueba('vCard: las guardadas antes siguen funcionando', !str_contains(ob_get_clean(), 'wa.me'));
// vCard: cifras, servicios, galería y QR para compartir
$vcardMas = $pagina('vcard', ['nombre' => 'Ana', 'mostrar_qr' => '1',
    'cifras' => [['valor' => '+15', 'texto' => 'Años'], ['valor' => '', 'texto' => ''], ['valor' => '+120', 'texto' => 'Proyectos']],
    'servicios' => [['titulo' => 'Avalúos', 'descripcion' => 'Valor real'], ['titulo' => '', 'descripcion' => ''], ['titulo' => 'Créditos', 'descripcion' => '']]],
    ['imagenes' => ['assets/uploads/paginas/' . str_repeat('b', 32) . '.jpg', 'assets/uploads/paginas/' . str_repeat('c', 32) . '.png']])['campos'];
$prueba('vCard: cifras sin las vacías', $vcardMas['cifras'] === [['valor' => '+15', 'texto' => 'Años'], ['valor' => '+120', 'texto' => 'Proyectos']], json_encode($vcardMas['cifras']));
$prueba('vCard: servicios sin los vacíos', count($vcardMas['servicios']) === 2 && $vcardMas['servicios'][1] === ['titulo' => 'Créditos', 'descripcion' => '']);
$prueba('vCard: cifra incompleta', $falla('vcard', ['nombre' => 'Ana', 'cifras' => [['valor' => '+15', 'texto' => '']]]) !== null);
$prueba('vCard: servicio sin nombre', $falla('vcard', ['nombre' => 'Ana', 'servicios' => [['titulo' => '', 'descripcion' => 'Algo']]]) !== null);
$prueba('vCard: máximo de cifras', count($pagina('vcard', ['nombre' => 'Ana', 'cifras' => array_fill(0, 9, ['valor' => '1', 'texto' => 'x'])])['campos']['cifras']) === QR_PAGINA_MAX_CIFRAS);
$prueba('vCard: galería conservada y opcional', count($vcardMas['imagenes']) === 2 && $v0['imagenes'] === [] && count(qr_pagina_rutas($vcardMas)) === 2);
$prueba('vCard: quitar una foto de la galería', count($pagina('vcard', ['nombre' => 'Ana', 'quitar_imagenes' => [$vcardMas['imagenes'][0]]], $vcardMas)['campos']['imagenes']) === 1);
$prueba('vCard: QR para compartir', $vcardMas['mostrar_qr'] === true && $v0['mostrar_qr'] === false);
ob_start();
qr_pagina_mostrar(['tipo_contenido' => 'vcard', 'campos' => $vcardMas, 'codigo_corto' => 'abc234', 'diseno' => '{}', 'marca_agua' => 0, 'activo' => 1]);
$paginaMas = ob_get_clean();
$prueba('vCard: secciones nuevas en la página', str_contains($paginaMas, 'class="vcard-cifras"') && str_contains($paginaMas, '<strong>+120</strong>')
    && str_contains($paginaMas, '<h2>Servicios</h2>') && str_contains($paginaMas, 'class="micrositio-galeria" data-visor')
    && str_contains($paginaMas, 'data-qr="' . url_absoluta('r/abc234') . '"') && str_contains($paginaMas, CDN_QR));
$prueba('vCard: sin secciones nuevas no hay QR ni encabezado Contacto', !str_contains($paginaVcard, 'data-qr=') && !str_contains($paginaVcard, 'vcard-titulo-contacto') && !str_contains($paginaVcard, CDN_QR));
$prueba('E-mail: obligatorio', $falla('email', ['email' => '']) !== null);

// --- Archivos obligatorios y conservados al editar ---
$prueba('PDF: sin archivo', $falla('pdf', ['titulo' => 'Catálogo']) === 'Sube el archivo PDF.');
$prueba('MP3: sin audio', $falla('mp3', ['titulo' => 'Episodio']) !== null);
$prueba('Imágenes: sin imágenes', $falla('imagenes', []) !== null);
$pdf = 'assets/uploads/paginas/' . str_repeat('a', 32) . '.pdf';
$prueba('PDF: conserva el archivo al editar', $pagina('pdf', ['titulo' => 'Nuevo'], ['archivo' => $pdf])['campos']['archivo'] === $pdf);
$logo = 'assets/uploads/paginas/' . str_repeat('b', 32) . '.png';
$prueba('Imagen opcional: se conserva', $pagina('redes', ['titulo' => 'C', 'web' => 'c.mx'], ['imagen' => $logo])['campos']['imagen'] === $logo);
$prueba('Imagen opcional: se quita', $pagina('redes', ['titulo' => 'C', 'web' => 'c.mx', 'quitar_imagen' => '1'], ['imagen' => $logo])['campos']['imagen'] === null);
$galeria = ['assets/uploads/paginas/' . str_repeat('c', 32) . '.jpg', 'assets/uploads/paginas/' . str_repeat('d', 32) . '.jpg'];
$prueba('Imágenes: quita solo las marcadas', $pagina('imagenes', ['quitar_imagenes' => [$galeria[0], 'assets/uploads/otro.jpg']], ['imagenes' => $galeria])['campos']['imagenes'] === [$galeria[1]]);
$prueba('Rutas: solo de las claves de archivo', qr_pagina_rutas(['imagen' => $logo, 'descripcion' => $pdf, 'imagenes' => $galeria]) === [$logo, ...$galeria]);

// --- Aplicaciones: tienda según el celular ---
$apps = $pagina('apps', ['titulo' => 'Luna', 'ios' => 'https://apps.apple.com/mx/app/id1', 'android' => 'https://play.google.com/store/apps/details?id=mx.luna']);
$iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';
$android = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36';
$prueba('Apps: iPhone va a App Store', qr_pagina_destino_app($apps['campos'], $iphone) === 'https://apps.apple.com/mx/app/id1');
$prueba('Apps: Android va a Google Play', qr_pagina_destino_app($apps['campos'], $android) === 'https://play.google.com/store/apps/details?id=mx.luna');
$prueba('Apps: computadora ve la página', qr_pagina_destino_app($apps['campos'], 'Mozilla/5.0 (Windows NT 10.0)') === null);
$prueba('Apps: enlace que no es de la tienda', $falla('apps', ['titulo' => 'L', 'ios' => 'https://apple.com.evil.mx/app']) !== null);

// --- Archivos .vcf e .ics ---
$vcard = $pagina('vcard', ['nombre' => 'Ana López', 'empresa' => 'Tacos, S.A.', 'telefono' => '55 1234 5678', 'direccion' => 'Reforma 1; CDMX'])['campos'];
$vcf = qr_pagina_vcard($vcard);
$prueba('vCard: CRLF y escapes', str_contains($vcf, "FN:Ana López\r\n") && str_contains($vcf, 'ORG:Tacos\\, S.A.') && str_contains($vcf, 'ADR;TYPE=WORK:;;Reforma 1\\; CDMX;;;;'), $vcf);
$prueba('Nombre del archivo sin acentos', qr_pagina_nombre_archivo('Ana López Ñúñez') === 'ana-lopez-nunez');
$prueba('Líneas de máximo 75 bytes', !array_filter(explode("\r\n", qr_pagina_doblar(str_repeat('ñ', 100))), fn($l) => strlen($l) > 75));
$ics = qr_pagina_ics($evento['campos'], 'abc123@armaqr.mx');
$prueba('Evento: hora de CDMX a UTC', str_contains($ics, 'DTSTART:20261108T020000Z') && str_contains($ics, 'DTEND:20261108T040000Z'), $ics);
$prueba('Evento: lugar', str_contains($ics, 'LOCATION:Foro\\, Centro'));

// --- Formularios: un panel por tipo con página y sin campos fuera de pg[tipo] ---
ob_start();
qr_pagina_formularios(['menu' => ['secciones' => ['5' => ['nombre' => 'Tacos <b>', 'platillos' => [['nombre' => 'Pastor']]]]]], []);
$html = ob_get_clean();
$prueba('Un panel por cada tipo con campos propios', substr_count($html, 'data-panel-pagina') === count(QR_TIPOS_DINAMICOS) - 2);
$prueba('Paneles ocultos y deshabilitados al cargar', substr_count($html, 'hidden disabled') === count(QR_TIPOS_DINAMICOS) - 2);
$prueba('Lo capturado se escapa', str_contains($html, 'value="Tacos &lt;b&gt;"') && !str_contains($html, 'Tacos <b>'));
preg_match_all('/name="([^"]+)"/', $html, $nombres);
$prueba('Todos los campos van en pg[tipo]', !array_filter($nombres[1], fn($n) => !str_starts_with($n, 'pg[')));

// --- Página pública: se escapa lo del cliente ---
$qr = ['tipo_contenido' => 'enlaces', 'codigo_corto' => 'abc234', 'activo' => 1, 'marca_agua' => 1, 'diseno' => '{"color":"#e4007c"}',
       'contenido' => json_encode(['tipo' => 'enlaces', 'campos' => ['titulo' => '<script>x</script>', 'descripcion' => '', 'enlaces' => [['texto' => 'Uno', 'url' => 'https://a.mx/"x']], 'imagen' => null]])];
ob_start();
qr_pagina_mostrar($qr);
$publica = ob_get_clean();
$prueba('Página: título escapado', str_contains($publica, '&lt;script&gt;x&lt;/script&gt;') && !str_contains($publica, '<script>x'));
$prueba('Página: enlace escapado', str_contains($publica, 'href="https://a.mx/&quot;x"'));
$prueba('Página: color del QR como acento', str_contains($publica, '--acento: #e4007c'));
$prueba('Texto sobre acento oscuro es blanco', qr_pagina_sobre_acento('#172036') === '#ffffff' && qr_pagina_sobre_acento('#ffe680') === '#172036');

// --- Itinerario ---
$actividad = fn(string $hora, string $titulo, string $fin = '') => ['hora' => $hora, 'fin' => $fin, 'titulo' => $titulo, 'descripcion' => '', 'lugar' => ''];
$itinerario = $pagina('itinerario', ['titulo' => 'Boda', 'dias' => [
    ['nombre' => 'La boda', 'fecha' => '2026-11-07', 'actividades' => [$actividad('17:00', 'Ceremonia'), $actividad('', ''), $actividad('21:00', 'Fiesta', '03:00'), $actividad('02:00:00', 'Camiones')]],
    ['nombre' => '', 'fecha' => '', 'actividades' => [$actividad('', '')]],
]])['campos'];
$prueba('Itinerario: ignora días y actividades vacíos', count($itinerario['dias']) === 1 && count($itinerario['dias'][0]['actividades']) === 3);
$prueba('Itinerario: respeta el orden y quita segundos', array_column($itinerario['dias'][0]['actividades'], 'hora') === ['17:00', '21:00', '02:00']);
$prueba('Itinerario: termina después de medianoche', $itinerario['dias'][0]['actividades'][1]['fin'] === '03:00');
$prueba('Itinerario: sin actividades', $falla('itinerario', ['titulo' => 'Boda', 'dias' => [['nombre' => 'Día 1']]]) !== null);
$prueba('Itinerario: actividad sin hora', $falla('itinerario', ['titulo' => 'Boda', 'dias' => [['actividades' => [$actividad('', 'Cena')]]]]) !== null);
$prueba('Itinerario: hora inválida', $falla('itinerario', ['titulo' => 'Boda', 'dias' => [['actividades' => [$actividad('25:00', 'Cena')]]]]) !== null);
$prueba('Itinerario: sin título', $falla('itinerario', ['dias' => [['actividades' => [$actividad('20:00', 'Cena')]]]]) !== null);
$dia = $itinerario['dias'][0];
$en = fn(string $momento) => qr_pagina_actividad_actual($dia, new DateTimeImmutable($momento));
$prueba('Itinerario: antes de empezar no hay actividad en curso', $en('2026-11-07 16:00') === null);
$prueba('Itinerario: en curso', $en('2026-11-07 18:30') === 0 && $en('2026-11-07 23:00') === 1);
$prueba('Itinerario: de madrugada es del día siguiente', $en('2026-11-08 02:30') === 2);
$prueba('Itinerario: la última sin fin dura dos horas', $en('2026-11-08 04:30') === null);
$prueba('Itinerario: otro día no marca nada', $en('2026-11-10 18:30') === null);

// --- Colores de la página (paletas) ---
$prueba('Estilo: colores válidos', qr_pagina_estilo(['pagina_estilo' => ['primario' => '#2563EB', 'secundario' => '#eaf0fd']]) === ['primario' => '#2563eb', 'secundario' => '#eaf0fd']);
$prueba('Estilo: inválido usa la paleta predeterminada', qr_pagina_estilo(['pagina_estilo' => ['primario' => 'red;x', 'secundario' => ['#fff']]]) === ['primario' => QR_PAGINA_PALETAS[0][0], 'secundario' => QR_PAGINA_PALETAS[0][1]]);
$conEstilo = qr_pagina_contenido('cupon', ['pg' => ['cupon' => ['titulo' => '2x1']], 'pagina_estilo' => ['primario' => '#0f766e', 'secundario' => '#e7f5f2']], []);
$prueba('Estilo: se guarda en las páginas', ($conEstilo['campos']['estilo']['primario'] ?? '') === '#0f766e');
$prueba('Estilo: no en los que redirigen', !isset(qr_pagina_contenido('facebook', ['pg' => ['facebook' => ['url' => 'cafeluna']], 'pagina_estilo' => ['primario' => '#0f766e']], [])['campos']['estilo']));
$qr['contenido'] = json_encode(['tipo' => 'cupon', 'campos' => $conEstilo['campos']]);
$qr['tipo_contenido'] = 'cupon';
ob_start();
qr_pagina_mostrar($qr);
$publica = ob_get_clean();
$prueba('Página: usa los colores elegidos', str_contains($publica, '--acento: #0f766e') && str_contains($publica, '--fondo-pagina: #e7f5f2'));

// --- Vista previa en vivo (modo borrador) ---
$prueba('Borrador: faltan datos y no falla', qr_pagina_vista_previa('menu', ['pg' => ['menu' => []]])['secciones'] === []);
$prueba('Borrador: URL inválida queda vacía', qr_pagina_vista_previa('cupon', ['pg' => ['cupon' => ['titulo' => 'X', 'boton_url' => 'no es url']]])['boton_url'] === '');
$prueba('Borrador: se apaga al terminar', !qr_pagina_borrador() && $falla('menu', []) !== null);
$prueba('Borrador: destino de los que redirigen', qr_pagina_vista_previa('instagram', ['pg' => ['instagram' => ['url' => '@cafeluna']]]) === ['destino' => 'https://www.instagram.com/cafeluna/']);
$blob = 'blob:http://localhost:8012/0b8f7a2e-1c3d-4e5f-9a8b-7c6d5e4f3a2b';
$prueba('Blob: solo URL blob: del navegador', qr_pagina_es_blob($blob) && !qr_pagina_es_blob('javascript:alert(1)') && !qr_pagina_es_blob('blob:http://x/"><script>'));
$vistaMp3 = qr_pagina_vista_previa('mp3', ['pg' => ['mp3' => ['titulo' => 'E1', 'vista_audio' => $blob, 'vista_imagen' => 'assets/uploads/paginas/ajeno.png']]]);
$prueba('Blob: el archivo elegido se ve en la vista previa', $vistaMp3['audio'] === $blob && $vistaMp3['imagen'] === null);
$prueba('Blob: nunca al guardar', $falla('mp3', ['titulo' => 'E1', 'vista_audio' => $blob]) !== null);
$prueba('Blob: galería con máximo de imágenes', count(qr_pagina_vista_previa('imagenes', ['pg' => ['imagenes' => ['vista_imagenes' => array_fill(0, 15, $blob)]]])['imagenes']) === QR_PAGINA_MAX_IMAGENES);
ob_start();
qr_pagina_mostrar(['tipo_contenido' => 'video', 'campos' => qr_pagina_vista_previa('video', ['pg' => ['video' => []]]), 'codigo_corto' => '', 'diseno' => '{}', 'marca_agua' => 0, 'activo' => 1], 'telefono');
$telefono = ob_get_clean();
$prueba('Teléfono: lo que falta se señala', str_contains($telefono, 'micrositio-vacio') && !str_contains($telefono, 'micrositio-aviso') && !str_contains($telefono, 'micrositio-marca'));

// --- Formulario: secciones plegables y diseño de la página ---
$prueba('Secciones plegables en cada panel', substr_count($html, '<details class="acordeon"') >= count(QR_TIPOS_DINAMICOS) - 2);
$diseno = qr_pagina_grupo_diseno(['primario' => '#2563eb', 'secundario' => '#eaf0fd']);
$prueba('Diseño: marca la paleta elegida', substr_count($diseno, 'aria-pressed="true"') === 1 && str_contains($diseno, 'name="pagina_estilo[primario]"'));

if ($fallas) {
    fwrite(STDERR, "Fallaron:\n  - " . implode("\n  - ", $fallas) . "\n");
    exit(1);
}
echo "Páginas de QR: validación de los " . count(QR_TIPOS_DINAMICOS) . " tipos, archivos, tiendas de apps, .vcf/.ics, formularios y escape: OK\n";
