<?php
declare(strict_types=1);

/**
 * NewsCMS — Endpoint de Administración Local Post-Instalación (Fase 5.9)
 *
 * Operaciones permitidas únicamente desde localhost (127.0.0.1 / ::1),
 * mediante POST con validación CSRF estricta y cuando NewsCMS está instalado:
 * - abrir_carpeta: abre el Explorador de Windows en la raíz fija del proyecto.
 * - desinstalar: elimina definitivamente la BD de esta instalación y sus archivos
 *   de configuración generados (db_local.php, instalacion.php y checkpoint),
 *   restableciendo el estado a no_iniciada sin crear respaldos.
 */

require_once __DIR__ . '/servicios/EstadoServicio.php';
require_once __DIR__ . '/servicios/BaseDatosServicio.php';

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

/**
 * Comprueba en solo lectura si el usuario MySQL posee privilegio DROP sobre la BD objetivo.
 */
function verificarPrivilegioDropBd(PDO $pdoSrv, string $baseDatos): bool
{
    try {
        $grants = $pdoSrv->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
        if (!is_array($grants) || count($grants) === 0) {
            return true;
        }
        $bdEsc = preg_quote($baseDatos, '/');
        foreach ($grants as $g) {
            $linea = (string) $g;
            if (preg_match('/GRANT\s+(?:ALL\s+PRIVILEGES|[^;]*\bDROP\b)[^;]*\s+ON\s+(?:\*\.\*|`?' . $bdEsc . '`?\.\*)/i', $linea)) {
                return true;
            }
        }
        return false;
    } catch (Throwable) {
        return true;
    }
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

    // Ruta estrictamente fija resuelta en servidor (sin entradas del cliente)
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
// ACCIÓN 2: DESINSTALAR DEFINITIVAMENTE (sin respaldos, verificando pertenencia)
// =============================================================================
if ($accion === 'desinstalar') {
    if (($entrada['confirmado'] ?? false) !== true) {
        responderGestion(400, [
            'ok'      => false,
            'mensaje' => 'Se requiere confirmación explícita para desinstalar NewsCMS.',
        ]);
    }

    $rutaInstalacion = $estadoServicio->obtenerRutaInstalacion();
    $rutaDbLocal = $dirConfig . DIRECTORY_SEPARATOR . 'db_local.php';

    if (!is_file($rutaInstalacion) || !is_file($rutaDbLocal)) {
        responderGestion(409, [
            'ok'      => false,
            'mensaje' => 'No se encontraron ambos archivos de configuración de la instalación actual. Operación detenida.',
        ]);
    }

    if (!is_writable($dirConfig) || !is_writable($rutaDbLocal) || !is_writable($rutaInstalacion)) {
        responderGestion(500, [
            'ok'      => false,
            'mensaje' => 'No hay permisos de escritura suficientes sobre config/ para retirar los archivos de configuración.',
        ]);
    }

    $metaInst = @require $rutaInstalacion;
    $cfgDb = @require $rutaDbLocal;

    if (!is_array($metaInst) || !is_array($cfgDb) || ($metaInst['instalado'] ?? false) !== true) {
        responderGestion(409, [
            'ok'      => false,
            'mensaje' => 'No se pudo verificar con certeza la instalación actual. Operación detenida.',
        ]);
    }

    // Nunca aceptar nombres de BD enviados por el navegador; leer y cruzar exclusivamente ambos archivos del servidor
    $bdInst = trim((string) ($metaInst['base_datos'] ?? ''));
    $bdLocal = trim((string) ($cfgDb['base_datos'] ?? ''));

    $esquemasSistema = ['mysql', 'information_schema', 'performance_schema', 'sys', 'phpmyadmin'];
    if (
        $bdInst === '' ||
        $bdInst !== $bdLocal ||
        !preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $bdInst) ||
        in_array(strtolower($bdInst), $esquemasSistema, true)
    ) {
        responderGestion(409, [
            'ok'      => false,
            'mensaje' => 'La base de datos de la instalación no coincide o no es segura para eliminar. Operación detenida.',
        ]);
    }

    $host = trim((string) ($cfgDb['host'] ?? '127.0.0.1'));
    $puerto = (int) ($cfgDb['puerto'] ?? 3306);
    $usuario = (string) ($cfgDb['usuario'] ?? '');
    $clave = (string) ($cfgDb['clave'] ?? '');

    $baseDatosServicio = new BaseDatosServicio();

    try {
        // 1. Verificar que la base existe y corresponde realmente a NewsCMS antes de eliminarla
        $pdoBd = $baseDatosServicio->conectarTemporal($host, $puerto, $usuario, $clave, $bdInst);
        $firma = $baseDatosServicio->comprobarFirmaNewsCMS($pdoBd, $bdInst);
        if (!($firma['es_firma_valida'] ?? false)) {
            responderGestion(409, [
                'ok'      => false,
                'mensaje' => 'La base de datos configurada no coincide con la estructura verificada de NewsCMS. Operación detenida.',
            ]);
        }
        $pdoBd = null;

        // 2. Comprobar privilegio DROP y eliminar exclusivamente la base de datos de esta instalación (sin respaldos)
        $pdoSrv = $baseDatosServicio->conectarTemporal($host, $puerto, $usuario, $clave, null);
        if (!verificarPrivilegioDropBd($pdoSrv, $bdInst)) {
            responderGestion(403, [
                'ok'      => false,
                'mensaje' => 'El usuario de MariaDB no tiene permisos DROP suficientes para eliminar la base de datos.',
            ]);
        }
        $bdEscapada = str_replace('`', '``', $bdInst);
        $pdoSrv->exec("DROP DATABASE `{$bdEscapada}`");
        $pdoSrv = null;
    } catch (Throwable $e) {
        error_log('NewsCMS gestion_local desinstalar error: ' . $e->getMessage());
        responderGestion(500, [
            'ok'      => false,
            'mensaje' => 'No se pudo eliminar la base de datos de la instalación actual. Verifica el servicio MariaDB y los permisos.',
        ]);
    }

    // 3. Eliminar archivos de configuración generados durante la instalación (conservando todo el código fuente)
    if (is_file($rutaDbLocal) && !@unlink($rutaDbLocal)) {
        responderGestion(500, [
            'ok'      => false,
            'mensaje' => 'La base fue eliminada pero no se pudo retirar config/db_local.php.',
        ]);
    }
    if (is_file($rutaInstalacion) && !@unlink($rutaInstalacion)) {
        responderGestion(500, [
            'ok'      => false,
            'mensaje' => 'La base fue eliminada pero no se pudo retirar config/instalacion.php.',
        ]);
    }

    $rutaCheckpoint = $estadoServicio->obtenerRutaCheckpoint();
    if (is_file($rutaCheckpoint)) {
        $cp = $estadoServicio->leerCheckpoint();
        if ($cp === null || strtolower((string) ($cp['bd_nombre'] ?? '')) === strtolower($bdInst)) {
            @unlink($rutaCheckpoint);
        }
    }

    // 4. Limpiar estados temporales del instalador en sesión PHP
    unset(
        $_SESSION['instalador_bd_temp'],
        $_SESSION['instalador_config_temp'],
        $_SESSION['instalador_csrf'],
        $_SESSION['instalador_gestion_csrf']
    );

    // 5. Confirmar restablecimiento a no_iniciada
    $estadoFinal = $estadoServicio->obtenerEstadoActual();

    responderGestion(200, [
        'ok'        => true,
        'estado'    => $estadoFinal,
        'redirigir' => 'index.php',
        'mensaje'   => 'NewsCMS y su base de datos fueron desinstalados definitivamente.',
    ]);
}

responderGestion(400, [
    'ok'      => false,
    'mensaje' => 'Acción no reconocida.',
]);
