<?php
/**
 * Páginas de gracias de los formularios (petición del cliente, 25/11/2026,
 * para medir conversiones con GTM y Google Ads).
 *
 *   /consultar-disponibilidad/gracias/?ref=SOL-…            alquiler sin máquina
 *   /consultar-disponibilidad/gracias/?ref=SOL-…&m=slug,…   alquiler con máquinas
 *   /formacion/solicitar/gracias/?ref=FOR-…                 formación
 *
 * · Al enviar con máquinas, el plugin añade «&m=…» a la redirección del
 *   formulario (lo que haya en Elementor → Acciones → Redirigir se respeta).
 * · [jm_gracias_maquinas] pinta «Lo que has pedido» con foto y nombre; sin
 *   «m» no pinta nada.
 * · En las dos páginas se envía al dataLayer de GTM el evento
 *   «solicitud_enviada» con formulario, referencia y máquinas.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* Antes de que 50-formularios.php cambie los slugs por nombres (prioridad 5). */
add_action('elementor_pro/forms/process', function ($record) {
    $campos = $record->get('fields');
    $slugs = jm_cat_slugs((string) ($campos['maquinas']['value'] ?? ''), 20);
    if (!$slugs) {
        return;
    }
    $ajustes = $record->get('form_settings');
    $destino = (string) ($ajustes['redirect_to'] ?? '');
    if ($destino === '' || !str_contains($destino, '/gracias')) {
        return;
    }
    $ajustes['redirect_to'] = $destino . (str_contains($destino, '?') ? '&' : '?') . 'm=' . rawurlencode(implode(',', $slugs));
    $record->set('form_settings', $ajustes);
}, 4);

/** Máquinas de «?m=» (las que existan). */
function jm_gracias_maquinas_lista(): array
{
    $lista = [];
    foreach (jm_cat_slugs((string) ($_GET['m'] ?? ''), 20) as $s) {
        $id = jm_maquina_por_slug($s);
        $m = $id ? jm_maquina($id) : [];
        if ($m) {
            $lista[] = $m;
        }
    }
    return $lista;
}

/** [jm_gracias_maquinas titulo="Lo que has pedido"] */
add_shortcode('jm_gracias_maquinas', function ($atts) {
    $a = shortcode_atts(['titulo' => 'Lo que has pedido'], $atts, 'jm_gracias_maquinas');
    $lista = jm_gracias_maquinas_lista();
    if (!$lista) {
        return '';
    }
    $html = '<div class="jm-gracias-maquinas"><p class="jm-label-sm jm-gracias-maquinas__titulo">' . esc_html($a['titulo']) . '</p><ul class="jm-solicitud-maquinas__lista">';
    foreach ($lista as $m) {
        $html .= '<li class="jm-solicitud-maquinas__item"><a class="jm-gracias-maquinas__enlace" href="' . esc_url($m['url']) . '">'
            . '<span class="jm-solicitud-maquinas__foto">' . jm_cat_imagen($m, 'thumbnail', true) . '</span>'
            . '<span class="jm-solicitud-maquinas__nombre"><span class="jm-label-sm jm-solicitud-maquinas__marca">' . esc_html($m['marca']) . '</span>'
            . '<span class="jm-solicitud-maquinas__modelo">' . esc_html($m['modelo']) . '</span></span></a></li>';
    }
    return $html . '</ul></div>';
});

/* Evento para GTM. Va antes que el contenedor (08-medicion.php, prioridad 1). */
add_action('wp_head', function () {
    if (is_admin() || !is_page()) {
        return;
    }
    $ruta = trim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
    $formulario = ['consultar-disponibilidad/gracias' => 'alquiler', 'formacion/solicitar/gracias' => 'formacion'][$ruta] ?? '';
    if ($formulario === '') {
        return;
    }
    $ref = strtoupper((string) ($_GET['ref'] ?? ''));
    $maquinas = jm_gracias_maquinas_lista();
    $datos = [
        'event'       => 'solicitud_enviada',
        'formulario'  => $formulario,
        'referencia'  => preg_match('/^[A-Z]{3}-\d{4}-\d{3,6}$/', $ref) ? $ref : '',
        'maquinas'    => implode(', ', array_map(static fn ($m) => trim($m['marca'] . ' ' . $m['modelo']), $maquinas)),
        'maquinas_id' => implode(',', array_column($maquinas, 'slug')),
        'familia'     => $maquinas ? (string) $maquinas[0]['familia'] : '',
    ];
    echo '<script>window.dataLayer=window.dataLayer||[];window.dataLayer.push(' . wp_json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ");</script>\n";
}, 0);

/* ------------------------------------------------------------
   Webhook de Make: bloque «datos» en texto plano (02/12/2026)
   ------------------------------------------------------------ */

/**
 * Con «Datos avanzados», Elementor manda cada campo como un paquete
 * (id, type, title, value, raw_value, required) y, si en Make se mapea el
 * paquete y no su «value», al Sheet llega el JSON entero. Además de eso,
 * el plugin añade «datos»: cada campo por su ID con su valor ya en texto
 * («datos → provincia» = «Asturias»), sin los textos de ayuda ni el campo
 * trampa, más la fecha del envío y la página.
 */
add_filter('elementor_pro/forms/webhooks/request_args', function ($args, $record) {
    if (!is_array($args['body'] ?? null)) {
        return $args;
    }
    $datos = [];
    foreach ((array) $record->get('fields') as $id => $campo) {
        if (in_array($campo['type'] ?? '', ['html', 'honeypot', 'step', 'recaptcha', 'recaptcha_v3'], true)) {
            continue;
        }
        $datos[$id] = is_array($campo['value'] ?? '') ? implode(', ', $campo['value']) : (string) ($campo['value'] ?? '');
    }
    $meta = (array) $record->get('meta');
    $datos['fecha_envio'] = wp_date('d/m/Y H:i');
    $datos['pagina'] = (string) ($meta['page_url']['value'] ?? '');
    $datos['formulario'] = (string) ($record->get_form_settings('form_name') ?? '');
    $args['body']['datos'] = $datos;
    return $args;
}, 10, 2);
