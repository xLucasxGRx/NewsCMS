<?php
declare(strict_types=1);

/**
 * NewsCMS — Endpoint de Administración Local Post-Instalación
 *
 * Operaciones permitidas únicamente desde localhost (127.0.0.1 / ::1),
 * mediante POST con validación CSRF estricta y cuando NewsCMS está instalado:
 * - abrir_carpeta: abre el Explorador de Windows en la raíz fija del proyecto.
 * - desinstalar: elimina definitivamente la BD de esta instalación, complementos opcionales,
 *   temas opcionales, archivos multimedia de usuario y configuración generada,
 *   restableciendo el estado a no_iniciada sin crear respaldos.
 */

require_once __DIR__ . '/servicios/EstadoServicio.php';
require_once __DIR__ . '/servicios/DesinstalacionServicio.php';

ini_set('display_errors', '0');
ob_start();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

function responderGestion(int $codigo, array $payload): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($codigo);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// 1. Solo método POST (prohibido GET)
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    responderGestion(405, [
        'ok'      => false,
        'mensaje' => 'Método no permitido. Utiliza una solicitud POST.',
    ]);
}

// 2. Restringido estrictamente a entorno local XAMPP (localhost)
$ipCliente = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
if (!in_array($ipCliente, ['127.0.0.1', '::1'], true)) {
    responderGestion(403, [
        'ok'      => false,
        'mensaje' => 'Esta operación solo está permitida desde el equipo local.',
    ]);
}

// 3. Iniciar sesión segura para verificar token CSRF
if (session_status() !== PHP_SESSION_ACTIVE) {
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

$rawBody = (string) file_get_contents('php://input');
$entrada = $rawBody !== '' ? json_decode($rawBody, true) : [];
if (!is_array($entrada)) {
    responderGestion(400, [
        'ok'      => false,
        'mensaje' => 'El cuerpo de la solicitud JSON no es válido.',
    ]);
}

$tokenHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
$tokenBody = trim((string) ($entrada['csrf_token'] ?? ''));
$tokenRecibido = $tokenHeader !== '' ? $tokenHeader : $tokenBody;
$tokenSesion = (string) ($_SESSION['instalador_gestion_csrf'] ?? '');

if ($tokenSesion === '' || $tokenRecibido === '' || !hash_equals($tokenSesion, $tokenRecibido)) {
    responderGestion(403, [
        'ok'      => false,
        'mensaje' => 'Token CSRF inválido o expirado. Recarga la página e inténtalo de nuevo.',
    ]);
}

// 4. Verificar que NewsCMS está formalmente instalado
$dirRaiz = realpath(dirname(__DIR__));
if ($dirRaiz === false || !is_dir($dirRaiz)) {
    responderGestion(500, [
        'ok'      => false,
        'mensaje' => 'No se pudo determinar la ruta del proyecto.',
    ]);
}

$dirConfig = $dirRaiz . DIRECTORY_SEPARATOR . 'config';
$estadoServicio = new EstadoServicio($dirConfig);

if (!$estadoServicio->estaInstalado()) {
    responderGestion(409, [
        'ok'      => false,
        'mensaje' => 'NewsCMS no se encuentra en estado instalado.',
    ]);
}

$accion = trim((string) ($entrada['accion'] ?? ''));

// =============================================================================
// ACCIÓN 1: ABRIR CARPETA EN EXPLORADOR DE WINDOWS (ruta fija del proyecto)
// =============================================================================
if ($accion === 'abrir_carpeta') {
    if (PHP_OS_FAMILY !== 'Windows') {
        responderGestion(422, [
            'ok'      => false,
            'ruta'    => $dirRaiz,
            'mensaje' => 'La apertura directa del Explorador solo está disponible en Windows.',
        ]);
    }

    if (!function_exists('popen')) {
        responderGestion(422, [
            'ok'      => false,
            'ruta'    => $dirRaiz,
            'mensaje' => 'PHP tiene deshabilitada la función necesaria para abrir el Explorador de Windows.',
        ]);
    }

    $comando = 'start "" explorer.exe ' . escapeshellarg($dirRaiz);
    $proceso = @popen($comando, 'r');
    if ($proceso === false) {
        responderGestion(500, [
            'ok'      => false,
            'ruta'    => $dirRaiz,
            'mensaje' => 'No se pudo abrir el Explorador de archivos de Windows.',
        ]);
    }
    @pclose($proceso);

    responderGestion(200, [
        'ok'      => true,
        'ruta'    => $dirRaiz,
        'mensaje' => 'Carpeta del proyecto abierta en el Explorador de Windows.',
    ]);
}

// =============================================================================
// ACCIÓN 2: DESINSTALAR DEFINITIVAMENTE (limpieza integral real, sin respaldos)
// =============================================================================
if ($accion === 'desinstalar') {
    if (($entrada['confirmado'] ?? false) !== true) {
        responderGestion(400, [
            'ok'      => false,
            'mensaje' => 'Se requiere confirmación explícita para desinstalar NewsCMS.',
        ]);
    }

    $servicio = new DesinstalacionServicio($dirRaiz);
    $resultado = $servicio->ejecutarDesinstalacionCompleta();
    $codigo = (int) ($resultado['codigo'] ?? ($resultado['ok'] ? 200 : 500));
    unset($resultado['codigo']);

    if (!empty($resultado['ok'])) {
        unset(
            $_SESSION['instalador_bd_temp'],
            $_SESSION['instalador_config_temp'],
            $_SESSION['instalador_csrf'],
            $_SESSION['instalador_gestion_csrf'],
            $_SESSION['usuario_id'],
            $_SESSION['usuario_nombre'],
            $_SESSION['usuario_rol'],
            $_SESSION['csrf_token']
        );
    }

    responderGestion($codigo, $resultado);
}

responderGestion(400, [
    'ok'      => false,
    'mensaje' => 'Acción no reconocida.',
]);
