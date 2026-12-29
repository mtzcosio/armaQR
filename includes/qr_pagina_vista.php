<?php
/**
 * Página pública de un QR dinámico de tipo página (la muestra r.php al escanearlo) y su vista
 * previa en vivo dentro del teléfono de app/crear.php (app/vista-pagina.php). Usa los colores
 * elegidos para la página (campos.estilo); las páginas guardadas antes toman el color del QR. Todo dato del cliente se escapa con e(); los enlaces
 * ya vienen validados como http(s) desde qr_pagina_contenido().
 */

declare(strict_types=1);

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/qr_paginas.php';

/** Texto con saltos de línea. */
function qr_pagina_parrafo(string $s): string
{
    return nl2br(e($s), false);
}

/** "sábado 1 de noviembre de 2026, 18:00" */
function qr_pagina_fecha_larga(string $fecha, bool $conHora = true): string
{
    $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $t = strtotime($fecha);
    return $dias[(int) date('w', $t)] . ' ' . date('j', $t) . ' de ' . $meses[(int) date('n', $t) - 1] . ' de ' . date('Y', $t)
        . ($conHora ? ', ' . date('H:i', $t) : '');
}

/** Precio de un platillo: si es número, con formato de dinero; si no, tal cual ("Desde 80"). */
function qr_pagina_precio(string $precio): string
{
    $n = str_replace([',', '$', ' '], '', $precio);
    return is_numeric($n) ? dinero((float) $n, floor((float) $n) !== (float) $n) : $precio;
}

function qr_pagina_mapa(string $direccion): string
{
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($direccion);
}

/** Color del texto sobre el acento: blanco sobre colores oscuros, tinta sobre claros. */
function qr_pagina_sobre_acento(string $hex): string
{
    [$r, $g, $b] = array_map(fn($x) => hexdec($x) / 255, str_split(ltrim($hex, '#'), 2));
    $lin = fn($c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    return 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b) > 0.4 ? '#172036' : '#ffffff';
}

/**
 * Índice de la actividad en curso de un día del itinerario, o null. Solo cuenta si el día tiene
 * fecha y es hoy (o ayer, para lo que pasa de madrugada). Las actividades van en el orden capturado:
 * una hora menor que la anterior es del día siguiente. Sin hora de fin, una actividad dura hasta que
 * empieza la siguiente; la última, dos horas.
 */
function qr_pagina_actividad_actual(array $dia, ?DateTimeImmutable $ahora = null): ?int
{
    $ahora ??= new DateTimeImmutable();
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($dia['fecha'] ?? ''));
    if ($fecha === false) {
        return null;
    }
    $diasDespues = (int) $fecha->diff($ahora->setTime(0, 0))->format('%r%a');
    if ($diasDespues < 0 || $diasDespues > 1) {
        return null;
    }
    $minutos = fn(string $h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
    $ahoraMin = $diasDespues * 1440 + $minutos($ahora->format('H:i'));

    $actual = null;
    $finActual = null;
    $previo = -1;
    foreach ($dia['actividades'] as $i => $a) {
        if ($a['hora'] === '') {
            continue;
        }
        $inicio = $minutos($a['hora']);
        while ($inicio < $previo) {
            $inicio += 1440; // pasó la medianoche
        }
        $previo = $inicio;
        if ($inicio > $ahoraMin) {
            if ($actual !== null && $dia['actividades'][$actual]['fin'] === '') {
                $finActual = $inicio; // dura hasta que empieza la siguiente
            }
            break;
        }
        $actual = $i;
        $finActual = $inicio + 120; // si no hay siguiente ni hora de fin
        if ($a['fin'] !== '') {
            $finActual = $minutos($a['fin']);
            while ($finActual <= $inicio) {
                $finActual += 1440;
            }
        }
    }
    return $actual !== null && $ahoraMin < $finActual ? $actual : null;
}

/** Título visible de la página (el nombre del QR es privado: nunca se muestra). */
function qr_pagina_titulo(string $tipo, array $c): string
{
    return ($c['titulo'] ?? '') ?: (($c['nombre'] ?? '') ?: match ($tipo) {
        'pdf' => 'Documento PDF',
        'wifi' => 'Red Wi-Fi',
        'email' => 'Escríbenos',
        'imagenes' => 'Galería',
        default => qr_tipo_nombre($tipo),
    });
}

/** URL de un archivo de la página: la ruta guardada o, en la vista previa, la URL blob: del navegador. */
function qr_pagina_url_archivo(string $ruta): string
{
    return qr_pagina_es_blob($ruta) ? $ruta : url($ruta);
}

/** Espacio en la vista previa para lo que todavía falta capturar. */
function qr_pagina_vacio(string $texto, string $icono): string
{
    return '<p class="micrositio-vacio">' . icono($icono, 22) . '<span>' . e($texto) . '</span></p>';
}

/** Colores de la página: los elegidos o, en páginas guardadas antes de las paletas, el color del QR. */
function qr_pagina_colores(array $qr, array $c): array
{
    $hex = fn($x) => is_string($x) && preg_match('/^#[0-9a-f]{6}$/i', $x);
    if ($hex($c['estilo']['primario'] ?? null) && $hex($c['estilo']['secundario'] ?? null)) {
        return [$c['estilo']['primario'], $c['estilo']['secundario']];
    }
    return [qr_diseno(json_decode((string) ($qr['diseno'] ?? ''), true) ?: [])['color'], QR_PAGINA_PALETAS[0][1]];
}

/** Galería en cuadrícula; al tocar una foto, el JS la abre en grande ([data-visor]) con anterior y siguiente. */
function qr_pagina_galeria_html(array $imagenes): string
{
    $total = count($imagenes);
    $html = '<div class="micrositio-galeria" data-visor>';
    foreach (array_values($imagenes) as $i => $img) {
        $src = e(qr_pagina_url_archivo((string) $img));
        $html .= '<a href="' . $src . '" target="_blank" rel="noopener"><img src="' . $src . '" alt="Imagen ' . ($i + 1) . ' de ' . $total . '" loading="lazy"></a>';
    }
    return $html . '</div>';
}

/** Ícono de cada red de QR_PAGINA_REDES. */
const QR_PAGINA_REDES_ICONO = ['facebook' => 'facebook', 'instagram' => 'instagram', 'tiktok' => 'tiktok', 'x' => 'red-x', 'youtube' => 'youtube', 'linkedin' => 'linkedin'];

/** Emoji de cada etiqueta de platillo (QR_PAGINA_ETIQUETAS_PLATILLO). */
const QR_PAGINA_ETIQUETAS_EMOJI = ['recomendado' => '⭐', 'nuevo' => '✨', 'picante' => '🌶️', 'vegetariano' => '🥦', 'vegano' => '🌱', 'sin_gluten' => '🌾'];

/**
 * ¿Está abierto según el horario del menú (qr_pagina_horario())? Devuelve null si no hay horario o
 * ['abierto' => bool, 'texto' => "cierra a las 23:00" | "abre mañana a las 13:00"]. Un horario que
 * cierra antes de abrir termina al día siguiente (también de domingo a lunes).
 */
function qr_pagina_menu_estado(array $horario, ?DateTimeImmutable $ahora = null): ?array
{
    if (!$horario) {
        return null;
    }
    $ahora ??= new DateTimeImmutable();
    $semana = 7 * 1440;
    $minutos = fn(string $h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
    $hoy = (int) $ahora->format('N');
    $actual = ($hoy - 1) * 1440 + $minutos($ahora->format('H:i'));

    $siguiente = null;
    foreach ($horario as $dia => $h) {
        $inicio = ((int) $dia - 1) * 1440 + $minutos($h['abre']);
        $fin = ((int) $dia - 1) * 1440 + $minutos($h['cierra']) + ($h['cierra'] < $h['abre'] ? 1440 : 0);
        // La semana pasada cuenta para lo que abrió el domingo y cierra el lunes de madrugada.
        foreach ([$inicio - $semana, $inicio, $inicio + $semana] as $desplazado) {
            if ($actual >= $desplazado && $actual < $desplazado + ($fin - $inicio)) {
                return ['abierto' => true, 'texto' => 'cierra a las ' . $h['cierra']];
            }
            if ($desplazado > $actual && ($siguiente === null || $desplazado < $siguiente[0])) {
                $siguiente = [$desplazado, $h['abre']];
            }
        }
    }
    $dias = intdiv($siguiente[0], 1440) - intdiv($actual, 1440);
    $cuando = match ($dias) {
        0 => 'hoy',
        1 => 'mañana',
        default => 'el ' . mb_strtolower(QR_PAGINA_DIAS_SEMANA[(intdiv($siguiente[0], 1440) % 7) + 1]),
    };
    return ['abierto' => false, 'texto' => "abre {$cuando} a las {$siguiente[1]}"];
}

/**
 * Encabezado de la vCard y del menú: foto de fondo (o el color de la página), foto o logo en
 * círculo encima, nombre y puesto. En la vCard lleva también las redes y las acciones
 * (qr_pagina_vcard_contacto()); el menú las muestra al final, después de los platillos.
 * $estado: HTML bajo el título (el «Abierto ahora» del menú).
 */
function qr_pagina_vcard_cabeza(array $c, string $titulo, string $base, Closure $enlace, string $modo, bool $conContacto = true, string $estado = ''): string
{
    $html = '<header class="vcard-cabeza"><div class="vcard-fondo">';
    if (!empty($c['portada'])) {
        $html .= '<img src="' . e(qr_pagina_url_archivo($c['portada'])) . '" alt="">';
    }
    $html .= '</div>';
    $html .= !empty($c['imagen'])
        ? '<img class="vcard-foto" src="' . e(qr_pagina_url_archivo($c['imagen'])) . '" alt="">'
        : '<span class="vcard-foto vcard-iniciales" aria-hidden="true">' . e(iniciales($titulo)) . '</span>';
    $html .= '<h1>' . e($titulo) . '</h1>';
    $sub = implode(' · ', array_filter([(string) ($c['cargo'] ?? ''), (string) ($c['empresa'] ?? '')]));
    if ($sub !== '') {
        $html .= '<p class="vcard-sub">' . e($sub) . '</p>';
    }
    $html .= $estado;
    if ($conContacto) {
        $html .= qr_pagina_vcard_contacto($c, $titulo, $base, $enlace, $modo, true);
    }
    return $html . '</header>';
}

/**
 * Redes en íconos y fila de acciones (guardar, WhatsApp, llamar, correo, ubicación y compartir).
 * Solo aparecen las acciones con dato capturado. $guardar: el botón de guardar contacto (.vcf),
 * solo en la vCard; sin él, WhatsApp es el botón principal.
 */
function qr_pagina_vcard_contacto(array $c, string $titulo, string $base, Closure $enlace, string $modo, bool $guardar): string
{
    $html = '';
    $redes = '';
    foreach ((array) ($c['redes'] ?? []) as $red => $url) {
        if (isset(QR_PAGINA_REDES[$red]) && is_string($url)) {
            $redes .= $enlace($url, icono(QR_PAGINA_REDES_ICONO[$red], 20) . '<span class="oculto-visual">' . e(QR_PAGINA_REDES[$red]) . '</span>', 'vcard-red');
        }
    }
    if ($redes !== '') {
        $html .= '<nav class="vcard-redes" aria-label="Redes sociales">' . $redes . '</nav>';
    }

    $accion = fn(string $href, string $icono, string $texto, string $clase = 'vcard-accion') => $enlace($href, '<span class="vcard-accion-icono">' . icono($icono, 22) . '</span>' . e($texto), $clase);
    $acciones = $guardar ? $accion($base . '?descargar=vcf', 'descargar', 'Guardar', 'vcard-accion principal') : '';
    if (($c['whatsapp'] ?? '') !== '') {
        $acciones .= $accion(qr_pagina_whatsapp_url($c['whatsapp'], (string) ($c['whatsapp_mensaje'] ?? '')), 'whatsapp', 'WhatsApp', $guardar ? 'vcard-accion' : 'vcard-accion principal');
    }
    if (($c['telefono'] ?? '') !== '') {
        $acciones .= $accion('tel:' . preg_replace('/[^\d+]/', '', $c['telefono']), 'telefono', 'Llamar');
    }
    if (($c['email'] ?? '') !== '') {
        $acciones .= $accion('mailto:' . $c['email'], 'correo', 'Correo');
    }
    if (($c['direccion'] ?? '') !== '') {
        $acciones .= $accion(qr_pagina_mapa($c['direccion']), 'ubicacion', 'Ubicación');
    }
    // Compartir: el JS usa el menú de compartir del celular o, si no hay, copia el enlace.
    $acciones .= '<button class="vcard-accion" type="button"' . ($modo === 'telefono' ? ' aria-disabled="true"' : ' data-compartir data-compartir-titulo="' . e($titulo) . '"') . '>'
        . '<span class="vcard-accion-icono">' . icono('compartir', 22) . '</span>Compartir</button>';

    return $html . '<div class="vcard-acciones">' . $acciones . '</div>';
}

/**
 * Muestra la página completa. $modo:
 *  - 'publico': la ve quien escanea el QR.
 *  - 'vista_previa': la abre su dueño o un admin desde el panel (no cuenta como escaneo y se ve
 *    aunque el QR esté pausado).
 *  - 'telefono': vista previa en vivo del formulario; $qr['campos'] trae lo capturado sin guardar.
 */
function qr_pagina_mostrar(array $qr, string $modo = 'publico'): void
{
    $tipo = (string) $qr['tipo_contenido'];
    $c = $qr['campos'] ?? qr_contenido_guardado($qr['contenido'])['campos'];
    [$acento, $fondo] = qr_pagina_colores($qr, $c);
    $titulo = qr_pagina_titulo($tipo, $c);
    $base = ($qr['codigo_corto'] ?? '') !== '' ? url('r/' . $qr['codigo_corto']) : '#';
    $marca = $qr['marca_agua'] === null || (int) $qr['marca_agua'] === 1;
    $portada = in_array($tipo, ['cupon', 'evento', 'itinerario', 'mp3'], true);
    // En el teléfono (vista previa y ejemplos) los botones no salen de la página: solo se muestran.
    $enlace = fn(string $href, string $texto, string $clase = 'micrositio-boton', string $extra = '') => $modo === 'telefono'
        ? '<a class="' . $clase . '" href="#" role="button" aria-disabled="true" onclick="return false">' . $texto . '</a>'
        : '<a class="' . $clase . '" href="' . e($href) . '" rel="noopener nofollow ugc"' . $extra . '>' . $texto . '</a>';

    pagina_inicio($titulo, 'pagina-qr');
    ?>
<main id="contenido" class="micrositio<?= $modo === 'telefono' ? ' micrositio-telefono' : '' ?>" style="--acento: <?= e($acento) ?>; --sobre-acento-pagina: <?= qr_pagina_sobre_acento($acento) ?>; --fondo-pagina: <?= e($fondo) ?>">
  <?php if ($modo === 'vista_previa'): ?>
    <p class="micrositio-aviso"><?= icono('ojo', 16) ?> Vista previa: así la ve quien escanea tu QR. Esta visita no cuenta como escaneo<?= (int) $qr['activo'] !== 1 ? ' y el QR está pausado' : '' ?>.</p>
  <?php endif; ?>
  <article class="micrositio-tarjeta">
    <?php if (qr_tipo_usa_url($tipo)): $destino = (string) ($c['destino'] ?? ''); ?>
      <header class="micrositio-cabeza">
        <span class="micrositio-icono"><?= icono(QR_TIPOS_DINAMICOS[$tipo]['icono'] ?? 'externo', 34) ?></span>
        <h1><?= e(qr_tipo_nombre($tipo)) ?></h1>
        <p class="micrositio-sub">Al escanear, el QR abre directamente:</p>
      </header>
      <div class="micrositio-cuerpo">
        <?= $destino !== ''
            ? '<p class="micrositio-destino">' . e($destino) . '</p>'
            : qr_pagina_vacio('Escribe el destino para verlo aquí.', 'externo') ?>
      </div>
    <?php else: ?>
    <?php if ($tipo === 'vcard'): ?>
      <?= qr_pagina_vcard_cabeza($c, $titulo, $base, $enlace, $modo) ?>
    <?php elseif ($tipo === 'menu'):
      $estado = qr_pagina_menu_estado((array) ($c['horario'] ?? []));
      $estadoHtml = $estado === null ? '' : '<p class="menu-estado' . ($estado['abierto'] ? ' abierto' : '') . '"><span aria-hidden="true"></span><strong>'
          . ($estado['abierto'] ? 'Abierto ahora' : 'Cerrado') . '</strong> · ' . e($estado['texto']) . '</p>'; ?>
      <?= qr_pagina_vcard_cabeza($c, $titulo, $base, $enlace, $modo, false, $estadoHtml) ?>
    <?php else: ?>
    <?php if (!empty($c['imagen']) && $portada): ?>
      <img class="micrositio-portada" src="<?= e(qr_pagina_url_archivo($c['imagen'])) ?>" alt="">
    <?php endif; ?>
    <header class="micrositio-cabeza">
      <?php if (!empty($c['imagen']) && !$portada): ?>
        <img class="micrositio-imagen" src="<?= e(qr_pagina_url_archivo($c['imagen'])) ?>" alt="">
      <?php endif; ?>
      <?php if ($tipo === 'cupon' && ($c['descuento'] ?? '') !== ''): ?><p class="micrositio-descuento"><?= e($c['descuento']) ?></p><?php endif; ?>
      <h1><?= e($titulo) ?></h1>
      <?php if ($tipo === 'evento' && $c['inicio'] !== ''): ?><p class="micrositio-sub"><?= e(qr_pagina_fecha_larga($c['inicio'])) ?></p><?php endif; ?>
    </header>
    <?php endif; ?>

    <div class="micrositio-cuerpo">
    <?php if (($c['descripcion'] ?? '') !== ''): ?><p class="micrositio-texto micrositio-centro"><?= qr_pagina_parrafo($c['descripcion']) ?></p><?php endif; ?>
    <?php switch ($tipo):
        case 'pdf':
          if (empty($c['archivo'])) { echo qr_pagina_vacio('Aquí aparecerá tu PDF.', 'archivo'); break; }
          $archivo = qr_pagina_url_archivo($c['archivo']); ?>
          <iframe class="micrositio-pdf" src="<?= e($archivo) ?>#view=FitH" title="<?= e($titulo) ?>"></iframe>
          <?= $enlace($archivo, icono('archivo', 18) . ' Ver PDF', 'micrositio-boton', ' target="_blank"') ?>
          <?= $enlace($archivo, icono('descargar', 18) . ' Descargar', 'micrositio-boton secundario', ' download') ?>
        <?php break;

        case 'enlaces':
          foreach ($c['enlaces'] as $e) echo $enlace($e['url'], e($e['texto']));
          if (!$c['enlaces']) echo qr_pagina_vacio('Agrega tus enlaces para verlos aquí.', 'enlace');
          break;

        case 'vcard':
          $cifras = (array) ($c['cifras'] ?? []);
          $servicios = (array) ($c['servicios'] ?? []);
          $galeria = (array) ($c['imagenes'] ?? []); ?>
          <?php if ($cifras): ?>
            <ul class="vcard-cifras">
              <?php foreach ($cifras as $x): ?><li><strong><?= e($x['valor']) ?></strong><span><?= e($x['texto']) ?></span></li><?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if ($servicios): ?>
            <section class="micrositio-seccion">
              <h2>Servicios</h2>
              <ul class="vcard-servicios">
                <?php foreach ($servicios as $x): ?>
                  <li><span class="vcard-servicio-icono"><?= icono('check', 18) ?></span><div><strong><?= e($x['titulo']) ?></strong><?php if ($x['descripcion'] !== ''): ?><p><?= qr_pagina_parrafo($x['descripcion']) ?></p><?php endif; ?></div></li>
                <?php endforeach; ?>
              </ul>
            </section>
          <?php endif; ?>
          <?php if ($galeria): ?>
            <section class="micrositio-seccion">
              <h2>Galería</h2>
              <?= qr_pagina_galeria_html($galeria) ?>
            </section>
          <?php endif; ?>
          <?php if ($cifras || $servicios || $galeria): ?><h2 class="vcard-titulo-contacto">Contacto</h2><?php endif; ?>
          <ul class="micrositio-datos">
            <?php if ($c['telefono'] !== ''): ?><li><span>Teléfono</span><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $c['telefono'])) ?>"><?= e($c['telefono']) ?></a></li><?php endif; ?>
            <?php if ($c['email'] !== ''): ?><li><span>Correo</span><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></li><?php endif; ?>
            <?php if ($c['web'] !== ''): ?><li><span>Sitio web</span><a href="<?= e($c['web']) ?>" rel="noopener nofollow ugc"><?= e(qr_pagina_dominio($c['web'])) ?></a></li><?php endif; ?>
            <?php if ($c['direccion'] !== ''): ?><li><span>Dirección</span><a href="<?= e(qr_pagina_mapa($c['direccion'])) ?>" rel="noopener"><?= e($c['direccion']) ?></a></li><?php endif; ?>
            <?php if ($c['nota'] !== ''): ?><li><span>Nota</span><p><?= qr_pagina_parrafo($c['nota']) ?></p></li><?php endif; ?>
          </ul>
          <?php if (!empty($c['mostrar_qr'])):
            $urlTarjeta = ($qr['codigo_corto'] ?? '') !== '' ? url_absoluta('r/' . $qr['codigo_corto']) : url_absoluta(); ?>
            <section class="vcard-compartir">
              <h2>Comparte mi tarjeta</h2>
              <div class="vcard-qr" data-qr="<?= e($urlTarjeta) ?>" data-qr-tam="180" data-qr-color="<?= e(qr_diseno(json_decode((string) ($qr['diseno'] ?? ''), true) ?: [])['color']) ?>" role="img" aria-label="Código QR de esta tarjeta"></div>
              <p class="micrositio-letra-chica">Muéstralo en tu pantalla: quien lo escanee con su celular abre esta tarjeta.</p>
            </section>
          <?php endif; ?>
        <?php break;

        case 'menu':
          if (!$c['secciones']) echo qr_pagina_vacio('Agrega platillos para ver tu menú.', 'comida');
          // Índice fijo arriba para saltar entre secciones (el JS desplaza la página y marca la sección visible).
          if (count($c['secciones']) > 1): ?>
            <nav class="menu-indice" aria-label="Secciones del menú" data-menu-indice>
              <?php foreach ($c['secciones'] as $i => $s): ?><a href="#menu-seccion-<?= $i + 1 ?>"><?= e($s['nombre']) ?></a><?php endforeach; ?>
            </nav>
          <?php endif;
          foreach ($c['secciones'] as $i => $s): ?>
            <section class="micrositio-seccion" id="menu-seccion-<?= $i + 1 ?>">
              <h2><?= e($s['nombre']) ?></h2>
              <ul class="micrositio-menu">
                <?php foreach ($s['platillos'] as $p): $agotado = !empty($p['agotado']); ?>
                  <li<?= $agotado ? ' class="agotado"' : '' ?>>
                    <div>
                      <strong><?= e($p['nombre']) ?></strong>
                      <?php if ($p['descripcion'] !== ''): ?><p><?= e($p['descripcion']) ?></p><?php endif; ?>
                      <?php if (!empty($p['etiquetas']) || $agotado): ?>
                        <ul class="menu-etiquetas">
                          <?php if ($agotado): ?><li class="menu-etiqueta-agotado">Agotado</li><?php endif; ?>
                          <?php foreach ((array) ($p['etiquetas'] ?? []) as $et): if (!isset(QR_PAGINA_ETIQUETAS_PLATILLO[$et])) continue; ?>
                            <li class="menu-etiqueta-<?= e($et) ?>"><span aria-hidden="true"><?= QR_PAGINA_ETIQUETAS_EMOJI[$et] ?></span> <?= e(QR_PAGINA_ETIQUETAS_PLATILLO[$et]) ?></li>
                          <?php endforeach; ?>
                        </ul>
                      <?php endif; ?>
                    </div>
                    <?php if ($p['precio'] !== ''): ?><span class="micrositio-precio"><?= e(qr_pagina_precio($p['precio'])) ?></span><?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            </section>
          <?php endforeach;
          if (!empty($c['imagenes'])): ?>
            <section class="micrositio-seccion">
              <h2>Galería</h2>
              <?= qr_pagina_galeria_html((array) $c['imagenes']) ?>
            </section>
          <?php endif;
          if (!empty($c['horario'])): $hoy = (int) date('N'); ?>
            <section class="micrositio-seccion">
              <h2>Horario</h2>
              <ul class="menu-horario">
                <?php foreach (QR_PAGINA_DIAS_SEMANA as $dia => $nombre): $h = $c['horario'][$dia] ?? null; ?>
                  <li<?= $dia === $hoy ? ' class="hoy"' : '' ?>><span><?= e($nombre) ?><?= $dia === $hoy ? ' <small>(hoy)</small>' : '' ?></span><span><?= $h ? e($h['abre'] . ' a ' . $h['cierra']) : 'Cerrado' ?></span></li>
                <?php endforeach; ?>
              </ul>
            </section>
          <?php endif;
          if (($c['resena'] ?? '') !== ''): ?>
            <section class="menu-resena">
              <span class="menu-resena-estrellas" aria-hidden="true"><?= str_repeat(icono('estrella', 22), 5) ?></span>
              <h2>¿Te gustó? Califícanos en Google</h2>
              <p class="micrositio-letra-chica">Tu opinión nos ayuda a que más personas nos encuentren.</p>
              <?= $enlace($c['resena'], icono('estrella', 18) . ' Calificar en Google Maps', 'micrositio-boton', ' target="_blank"') ?>
            </section>
          <?php endif;
          // Contacto al final, después del menú: acciones, redes, dirección y teléfono. ?>
            <section class="micrositio-seccion menu-contacto">
              <h2>Contacto</h2>
              <?= qr_pagina_vcard_contacto($c, $titulo, $base, $enlace, $modo, false) ?>
          <?php if (($c['direccion'] ?? '') !== '' || ($c['telefono'] ?? '') !== ''): ?>
            <ul class="micrositio-datos">
              <?php if (($c['direccion'] ?? '') !== ''): ?><li><span>Dirección</span><a href="<?= e(qr_pagina_mapa($c['direccion'])) ?>" rel="noopener"><?= e($c['direccion']) ?></a></li><?php endif; ?>
              <?php if (($c['telefono'] ?? '') !== ''): ?><li><span>Teléfono</span><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $c['telefono'])) ?>"><?= e($c['telefono']) ?></a></li><?php endif; ?>
            </ul>
          <?php endif; ?>
            </section>
          <?php break;

        case 'cupon':
          $vencido = $c['vigencia'] !== '' && $c['vigencia'] < date('Y-m-d'); ?>
          <?php if ($c['codigo'] !== ''): ?>
            <div class="micrositio-codigo">
              <span>Tu código</span>
              <strong><?= e($c['codigo']) ?></strong>
              <button class="micrositio-boton secundario" type="button" data-copiar="<?= e($c['codigo']) ?>" data-copiar-mensaje="Copiaste el código"><?= icono('copiar', 18) ?> Copiar código</button>
            </div>
          <?php endif; ?>
          <?php if ($c['vigencia'] !== ''): ?>
            <p class="micrositio-vigencia <?= $vencido ? 'vencido' : '' ?>"><?= $vencido ? 'Este cupón venció el ' : 'Válido hasta el ' ?><?= e(qr_pagina_fecha_larga($c['vigencia'], false)) ?></p>
          <?php endif; ?>
          <?php if ($c['boton_url'] !== '' && !$vencido) echo $enlace($c['boton_url'], e($c['boton_texto'] !== '' ? $c['boton_texto'] : 'Usar cupón')); ?>
          <?php if ($c['condiciones'] !== ''): ?><p class="micrositio-letra-chica"><?= qr_pagina_parrafo($c['condiciones']) ?></p><?php endif; ?>
        <?php break;

        case 'wifi': ?>
          <ul class="micrositio-datos">
            <li><span>Red</span><strong><?= e($c['red']) ?></strong></li>
            <?php if ($c['seguridad'] !== 'nopass'): ?><li><span>Contraseña</span><strong class="micrositio-clave"><?= e($c['clave']) ?></strong></li><?php endif; ?>
          </ul>
          <?php if ($c['seguridad'] !== 'nopass'): ?>
            <button class="micrositio-boton" type="button" data-copiar="<?= e($c['clave']) ?>" data-copiar-mensaje="Copiaste la contraseña"><?= icono('copiar', 18) ?> Copiar contraseña</button>
          <?php else: ?>
            <p class="micrositio-texto">Esta red no tiene contraseña.</p>
          <?php endif; ?>
          <p class="micrositio-letra-chica">Abre la configuración de Wi-Fi de tu celular, elige la red «<?= e($c['red']) ?>»<?= $c['seguridad'] !== 'nopass' ? ' y pega la contraseña' : '' ?>.</p>
        <?php break;

        case 'evento': ?>
          <ul class="micrositio-datos">
            <?php if ($c['inicio'] !== ''): ?><li><span>Empieza</span><strong><?= e(qr_pagina_fecha_larga($c['inicio'])) ?></strong></li><?php endif; ?>
            <?php if ($c['fin'] !== ''): ?><li><span>Termina</span><strong><?= e(qr_pagina_fecha_larga($c['fin'])) ?></strong></li><?php endif; ?>
            <?php if ($c['lugar'] !== '' || $c['direccion'] !== ''): ?>
              <li><span>Lugar</span><?php if ($c['direccion'] !== ''): ?><a href="<?= e(qr_pagina_mapa(trim($c['lugar'] . ' ' . $c['direccion']))) ?>" rel="noopener"><?= e(implode(', ', array_filter([$c['lugar'], $c['direccion']]))) ?></a><?php else: ?><strong><?= e($c['lugar']) ?></strong><?php endif; ?></li>
            <?php endif; ?>
          </ul>
          <?php if ($c['boton_url'] !== '') echo $enlace($c['boton_url'], e($c['boton_texto'] !== '' ? $c['boton_texto'] : 'Boletos y registro')); ?>
          <?= $enlace($base . '?descargar=ics', icono('descargar', 18) . ' Agregar a mi calendario', $c['boton_url'] !== '' ? 'micrositio-boton secundario' : 'micrositio-boton') ?>
        <?php break;

        case 'itinerario':
          if ($c['lugar'] !== '' || $c['direccion'] !== ''): ?>
            <ul class="micrositio-datos">
              <li><span>Lugar</span><?php if ($c['direccion'] !== ''): ?><a href="<?= e(qr_pagina_mapa(trim($c['lugar'] . ' ' . $c['direccion']))) ?>" rel="noopener"><?= e(implode(', ', array_filter([$c['lugar'], $c['direccion']]))) ?></a><?php else: ?><strong><?= e($c['lugar']) ?></strong><?php endif; ?></li>
            </ul>
          <?php endif;
          if (!$c['dias']) echo qr_pagina_vacio('Agrega actividades para ver el programa.', 'reloj');
          foreach ($c['dias'] as $dia):
            $actual = qr_pagina_actividad_actual($dia); ?>
            <section class="micrositio-seccion">
              <?php if ($dia['nombre'] !== '' || $dia['fecha'] !== ''): ?>
                <h2><?= e($dia['nombre'] !== '' ? $dia['nombre'] : ucfirst(qr_pagina_fecha_larga($dia['fecha'], false))) ?></h2>
                <?php if ($dia['nombre'] !== '' && $dia['fecha'] !== ''): ?><p class="micrositio-dia-fecha"><?= e(ucfirst(qr_pagina_fecha_larga($dia['fecha'], false))) ?></p><?php endif; ?>
              <?php endif; ?>
              <ol class="micrositio-itinerario">
                <?php foreach ($dia['actividades'] as $i => $a): ?>
                  <li<?= $i === $actual ? ' class="ahora" aria-current="time"' : '' ?>>
                    <span class="micrositio-hora"><?= e($a['hora']) ?><?php if ($a['fin'] !== ''): ?><small><?= e($a['fin']) ?></small><?php endif; ?></span>
                    <div>
                      <strong><?= e($a['titulo']) ?></strong><?php if ($i === $actual): ?> <span class="micrositio-ahora">Ahora</span><?php endif; ?>
                      <?php if ($a['descripcion'] !== ''): ?><p><?= e($a['descripcion']) ?></p><?php endif; ?>
                      <?php if ($a['lugar'] !== ''): ?><p class="micrositio-lugar"><?= icono('ubicacion', 14) ?> <?= e($a['lugar']) ?></p><?php endif; ?>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ol>
            </section>
          <?php endforeach;
          break;

        case 'empresa': ?>
          <?php if ($c['telefono'] !== '') echo $enlace('tel:' . preg_replace('/[^\d+]/', '', $c['telefono']), icono('telefono', 18) . ' Llamar'); ?>
          <?php if ($c['web'] !== '') echo $enlace($c['web'], icono('externo', 18) . ' Sitio web', $c['telefono'] !== '' ? 'micrositio-boton secundario' : 'micrositio-boton'); ?>
          <ul class="micrositio-datos">
            <?php if ($c['horario'] !== ''): ?><li><span>Horario</span><p><?= qr_pagina_parrafo($c['horario']) ?></p></li><?php endif; ?>
            <?php if ($c['direccion'] !== ''): ?><li><span>Dirección</span><a href="<?= e(qr_pagina_mapa($c['direccion'])) ?>" rel="noopener"><?= e($c['direccion']) ?></a></li><?php endif; ?>
            <?php if ($c['telefono'] !== ''): ?><li><span>Teléfono</span><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $c['telefono'])) ?>"><?= e($c['telefono']) ?></a></li><?php endif; ?>
            <?php if ($c['email'] !== ''): ?><li><span>Correo</span><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></li><?php endif; ?>
          </ul>
          <?php if ($c['redes']): ?>
            <div class="micrositio-redes">
              <?php foreach ($c['redes'] as $red => $url) echo $enlace($url, e(QR_PAGINA_REDES[$red] ?? $red), 'micrositio-boton secundario'); ?>
            </div>
          <?php endif; ?>
        <?php break;

        case 'video':
          if (qr_pagina_video_incrustado($c['url']) === null) { echo qr_pagina_vacio('Pega el enlace de YouTube o Vimeo para ver tu video.', 'video'); break; } ?>
          <div class="micrositio-video">
            <iframe src="<?= e((string) qr_pagina_video_incrustado($c['url'])) ?>" title="<?= e($titulo) ?>" loading="lazy" allowfullscreen
                    allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin"></iframe>
          </div>
        <?php break;

        case 'imagenes':
          if (!$c['imagenes']) { echo qr_pagina_vacio('Sube tus imágenes para ver la galería.', 'imagen'); break; }
          echo qr_pagina_galeria_html($c['imagenes']);
          break;

        case 'redes':
          foreach ($c['redes'] as $red => $url) echo $enlace($url, e(QR_PAGINA_REDES[$red] ?? $red));
          if ($c['web'] !== '') echo $enlace($c['web'], icono('externo', 18) . ' Sitio web');
          if (!$c['redes'] && $c['web'] === '') echo qr_pagina_vacio('Agrega tus redes sociales para verlas aquí.', 'compartir');
          break;

        case 'mp3':
          if (empty($c['audio'])) { echo qr_pagina_vacio('Sube tu audio para escucharlo aquí.', 'musica'); break; }
          $audio = qr_pagina_url_archivo($c['audio']); ?>
          <audio class="micrositio-audio" controls preload="metadata" src="<?= e($audio) ?>"></audio>
          <?= $enlace($audio, icono('descargar', 18) . ' Descargar audio', 'micrositio-boton secundario', ' download') ?>
        <?php break;

        case 'apps':
          if ($c['ios'] !== '') echo $enlace($c['ios'], 'Descargar en App Store');
          if ($c['android'] !== '') echo $enlace($c['android'], 'Descargar en Google Play', $c['ios'] !== '' ? 'micrositio-boton secundario' : 'micrositio-boton');
          if ($c['ios'] === '' && $c['android'] === '') echo qr_pagina_vacio('Pega el enlace de tu app en las tiendas.', 'celular');
          break;

        case 'email':
          $consulta = http_build_query(array_filter(['subject' => $c['asunto'], 'body' => $c['mensaje']]), '', '&', PHP_QUERY_RFC3986); ?>
          <?= $enlace('mailto:' . $c['email'] . ($consulta !== '' ? '?' . $consulta : ''), icono('correo', 18) . ' Escribir correo') ?>
          <p class="micrositio-texto micrositio-centro"><?= e($c['email']) ?></p>
        <?php break;
    endswitch; ?>
    </div>
    <?php endif; ?>
  </article>
  <?php if ($marca): ?>
    <p class="micrositio-marca">Creado con <a href="<?= e(url('index.php')) ?>"><?= e(nombre_portal()) ?></a></p>
  <?php endif; ?>
  <?php if ($modo === 'telefono'): ?>
    <script>document.addEventListener('click', function (ev) { if (ev.target.closest('a')) ev.preventDefault(); });</script>
  <?php endif; ?>
</main>
<?php
    pagina_fin('publico', $tipo === 'vcard' && !empty($c['mostrar_qr']) ? [CDN_QR] : []);
}
