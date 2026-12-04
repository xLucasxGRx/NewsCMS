<?php
/**
 * Comprueba el estado de la sesión actual y devuelve JSON.
 * También entrega el token CSRF para formularios HTML.
 */

require_once __DIR__ . '/../instalar/servicios/EstadoServicio.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$estadoInstalacion = new EstadoServicio(__DIR__ . '/../config');
$instalacionMalformada = is_file($estadoInstalacion->obtenerRutaInstalacion())
    && !$estadoInstalacion->estaInstalado();
$estadoActual = $estadoInstalacion->obtenerEstadoActual();

if (
    $instalacionMalformada ||
    !in_array($estadoActual, [EstadoServicio::ESTADO_FINALIZADA, EstadoServicio::ESTADO_LEGACY], true)
) {
    http_response_code(503);
    echo json_encode([
        'ok'          => false,
        'autenticado' => false,
        'mensaje'     => 'NewsCMS no está disponible hasta completar o verificar la instalación.',
    ]);
    exit;
}

require_once __DIR__ . '/../config/conexion.php';

if (
    !$conexionActiva ||
    !$pdo ||
    ($estadoActual === EstadoServicio::ESTADO_FINALIZADA && ($modoConexion ?? '') !== 'instalada')
) {
    http_response_code(503);
    echo json_encode([
        'ok'          => false,
        'autenticado' => false,
        'mensaje'     => 'NewsCMS no está disponible hasta completar o verificar la instalación.',
    ]);
    exit;
}

require_once __DIR__ . '/../config/seguridad.php';

iniciarSesionSegura();
$tokenCsrf = generarTokenCsrf();

if (!estaAutenticado()) {
    echo json_encode([
        'autenticado' => false,
        'csrf_token'  => $tokenCsrf,
    ]);
    exit;
}

$usuario = obtenerUsuarioActual();
$rol = $usuario['rol'];
$permisos = obtenerPermisosPorRol($rol);

$modulosPermitidos = [];
if (!empty($permisos['ver_dashboard'])) {
    $modulosPermitidos[] = 'Dashboard';
}
if (
    !empty($permisos['crear_noticias']) ||
    !empty($permisos['consultar_noticias_propias']) ||
    !empty($permisos['consultar_noticias_ajenas'])
) {
    $modulosPermitidos[] = 'Noticias';
}
if (!empty($permisos['gestionar_categorias'])) {
    $modulosPermitidos[] = 'Categorías';
}
if (!empty($permisos['gestionar_etiquetas'])) {
    $modulosPermitidos[] = 'Etiquetas';
}
if (!empty($permisos['consultar_revision'])) {
    $modulosPermitidos[] = 'Revisión editorial';
}
if (!empty($permisos['administrar_usuarios'])) {
    $modulosPermitidos[] = 'Usuarios';
}
if (!empty($permisos['gestionar_complementos'])) {
    $modulosPermitidos[] = 'Complementos';
}
if (!empty($permisos['gestionar_temas'])) {
    $modulosPermitidos[] = 'Temas';
}
if (!empty($permisos['configurar_sistema'])) {
    $modulosPermitidos[] = 'Configuración';
}

$complementosActivos = [];
try {
    $stmtComp = $pdo->query('SELECT identificador FROM complementos WHERE activo = 1 ORDER BY id ASC');
    foreach ($stmtComp->fetchAll(PDO::FETCH_COLUMN) as $idComp) {
        $idLimpio = trim((string) $idComp);
        if ($idLimpio !== '' && preg_match('/^[a-z][a-z0-9_]{1,50}$/', $idLimpio) && is_dir(__DIR__ . '/../plugins/' . $idLimpio)) {
            $complementosActivos[] = $idLimpio;
        }
    }
} catch (Throwable) {
    $complementosActivos = [];
}

echo json_encode([
    'autenticado'          => true,
    'usuario'              => [
        'id'      => $usuario['id'],
        'nombre'  => $usuario['nombre'],
        'usuario' => $usuario['usuario'],
        'rol'     => $rol,
    ],
    'modulos_permitidos'   => $modulosPermitidos,
    'permisos'             => $permisos,
    'complementos_activos' => $complementosActivos,
    'csrf_token'           => $tokenCsrf,
]);
