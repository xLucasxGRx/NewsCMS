<?php
declare(strict_types=1);

/**
 * NewsCMS — Controlador PHP de vistas parciales para navegación dinámica (PJAX / Fetch)
 *
 * - Solicitud AJAX (X-Requested-With: XMLHttpRequest): devuelve JSON estructurado con
 *   el contenido central (<main>), clase de <main>, <title> y scripts específicos del módulo,
 *   sin duplicar layout, sidebar ni cabecera.
 * - Solicitud normal de navegador: redirige a la página completa en admin/<vista>.
 */

require_once __DIR__ . '/../instalar/servicios/EstadoServicio.php';

$esAjax = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

$responderAdminVista503 = static function (bool $peticionAjax): void {
    http_response_code(503);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    if ($peticionAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'ok'      => false,
            'message' => 'NewsCMS no está disponible hasta completar o verificar la instalación.',
        ]);
        exit;
    }

    header('Content-Type: text/html; charset=UTF-8');
    echo "<!DOCTYPE html>\n<html lang=\"es\">\n<head>\n"
        . "  <meta charset=\"UTF-8\">\n"
        . "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n"
        . "  <title>Servicio no disponible — NewsCMS</title>\n"
        . "</head>\n<body>\n<main>\n  <h1>Servicio no disponible</h1>\n"
        . "  <p>NewsCMS no está disponible hasta completar o verificar la instalación.</p>\n"
        . "</main>\n</body>\n</html>\n";
    exit;
};

$estadoInstalacion = new EstadoServicio(__DIR__ . '/../config');
$instalacionMalformada = is_file($estadoInstalacion->obtenerRutaInstalacion())
    && !$estadoInstalacion->estaInstalado();
$estadoActual = $estadoInstalacion->obtenerEstadoActual();

if (
    $instalacionMalformada ||
    !in_array($estadoActual, [EstadoServicio::ESTADO_FINALIZADA, EstadoServicio::ESTADO_LEGACY], true)
) {
    $responderAdminVista503($esAjax);
}

require_once __DIR__ . '/../config/conexion.php';

if (
    !$conexionActiva ||
    !$pdo ||
    ($estadoActual === EstadoServicio::ESTADO_FINALIZADA && ($modoConexion ?? '') !== 'instalada')
) {
    $responderAdminVista503($esAjax);
}

require_once __DIR__ . '/../config/seguridad.php';

iniciarSesionSegura();

$vistaRaw = basename((string) ($_GET['vista'] ?? 'index.html'));

$vistasPermitidas = [
    'index.html'          => null,
    'noticias.html'       => 'noticias',
    'editar_noticia.html' => 'noticias',
    'archivo.html'        => 'noticias',
    'revision.html'       => 'revision',
    'categorias.html'     => 'categorias',
    'etiquetas.html'      => 'etiquetas',
    'temas.html'          => 'temas',
    'complementos.html'   => 'complementos',
    'redes_sociales.html' => 'complementos',
    'comentarios.html'    => 'complementos',
    'newsletter.html'     => 'complementos',
    'publicidad.html'     => 'complementos',
    'configuracion.html'  => 'configuracion',
    'usuarios.html'       => 'usuarios',
    'rss.html'            => null,
];

if (!array_key_exists($vistaRaw, $vistasPermitidas)) {
    if (!$esAjax) {
        header('Location: ../admin/index.html');
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'ok'      => false,
        'message' => 'La vista administrativa solicitada no existe.',
    ]);
    exit;
}

if (!$esAjax) {
    header('Location: ../admin/' . $vistaRaw);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!estaAutenticado()) {
    http_response_code(401);
    echo json_encode([
        'success'     => false,
        'ok'          => false,
        'autenticado' => false,
        'message'     => 'Tu sesión ha expirado. Inicia sesión nuevamente.',
        'redirigir'   => '../acceso.html',
    ]);
    exit;
}

$usuario = obtenerUsuarioActual();
$permisos = obtenerPermisosPorRol((string) ($usuario['rol'] ?? ''));
$requisito = $vistasPermitidas[$vistaRaw];

$autorizado = match ($requisito) {
    null            => true,
    'noticias'      => !empty($permisos['crear_noticias'])
                       || !empty($permisos['consultar_noticias_propias'])
                       || !empty($permisos['consultar_noticias_ajenas']),
    'revision'      => !empty($permisos['consultar_revision']),
    'categorias'    => !empty($permisos['gestionar_categorias']),
    'etiquetas'     => !empty($permisos['gestionar_etiquetas']),
    'temas'         => !empty($permisos['gestionar_temas']),
    'complementos'  => !empty($permisos['gestionar_complementos']),
    'configuracion' => !empty($permisos['configurar_sistema']),
    'usuarios'      => !empty($permisos['administrar_usuarios']),
    default         => false,
};

if (!$autorizado) {
    http_response_code(403);
    echo json_encode([
        'success'   => false,
        'ok'        => false,
        'message'   => 'No tienes permisos para acceder a este módulo.',
        'redirigir' => 'index.html',
    ]);
    exit;
}

// Fase 5.13: protección de rutas administrativas de complementos opcionales
$mapaVistasComplementos = [
    'redes_sociales.html' => 'feed_redes_sociales',
    'comentarios.html'    => 'comentarios_sociales',
    'newsletter.html'     => 'newsletter',
    'publicidad.html'     => 'gestor_publicidad',
];

if (isset($mapaVistasComplementos[$vistaRaw])) {
    $idCompReq = $mapaVistasComplementos[$vistaRaw];
    $compActivo = false;
    if (is_dir(__DIR__ . '/../plugins/' . $idCompReq)) {
        $stmtComp = $pdo->prepare('SELECT activo FROM complementos WHERE identificador = ? LIMIT 1');
        $stmtComp->execute([$idCompReq]);
        $filaComp = $stmtComp->fetch();
        $compActivo = ($filaComp && (int) ($filaComp['activo'] ?? 0) === 1);
    }

    if (!$compActivo) {
        http_response_code(403);
        echo json_encode([
            'success'   => false,
            'ok'        => false,
            'message'   => 'Este complemento no está instalado o se encuentra desactivado.',
            'redirigir' => 'complementos.html',
        ]);
        exit;
    }
}

$rutaArchivo = realpath(__DIR__ . '/../admin/' . $vistaRaw);
$dirAdmin = realpath(__DIR__ . '/../admin');

if ($rutaArchivo === false || $dirAdmin === false || !str_starts_with($rutaArchivo, $dirAdmin)) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'ok'      => false,
        'message' => 'Archivo de vista no encontrado.',
    ]);
    exit;
}

$htmlCompleto = file_get_contents($rutaArchivo);
if ($htmlCompleto === false) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'ok'      => false,
        'message' => 'No se pudo leer la vista administrativa.',
    ]);
    exit;
}

$titulo = 'NewsCMS — Administración';
if (preg_match('/<title>(.*?)<\/title>/is', $htmlCompleto, $mTitulo)) {
    $titulo = html_entity_decode(trim($mTitulo[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

$mainClass = 'contenido-admin drupal-contenido';
$mainHtml = '';
if (preg_match('/<main\b([^>]*)>(.*)<\/main>/is', $htmlCompleto, $mMain)) {
    $atributosMain = $mMain[1];
    $mainHtml = trim($mMain[2]);
    if (preg_match('/\bclass\s*=\s*"([^"]*)"/i', $atributosMain, $mClass)) {
        $mainClass = trim($mClass[1]);
    }
}

$scripts = [];
if (preg_match_all('/<script\b[^>]*\bsrc\s*=\s*"([^"]+)"[^>]*>/i', $htmlCompleto, $mScripts)) {
    foreach ($mScripts[1] as $src) {
        $base = strtolower(basename(explode('?', $src)[0]));
        if ($base === 'admin_drupal_shell.js' || $base === 'admin_router.js') {
            continue;
        }
        $scripts[] = $src;
    }
}

echo json_encode([
    'success'    => true,
    'ok'         => true,
    'vista'      => $vistaRaw,
    'titulo'     => $titulo,
    'main_class' => $mainClass,
    'html'       => $mainHtml,
    'scripts'    => $scripts,
], JSON_UNESCAPED_UNICODE);
