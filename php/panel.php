<?php
declare(strict_types=1);

/**
 * NewsCMS — Punto de entrada seguro al Panel Administrativo desde el footer público.
 *
 * Reutiliza la sesión PHP y permisos RBAC existentes en config/seguridad.php:
 * - Sin sesión activa -> redirige a ../acceso.html
 * - Sesión activa con permisos administrativos/editoriales -> redirige a ../admin/index.html
 * - Sesión sin permisos administrativos -> impide acceso y redirige a ../index.html
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/seguridad.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

iniciarSesionSegura();

if (!estaAutenticado()) {
    header('Location: ../acceso.html', true, 302);
    exit;
}

$usuario = obtenerUsuarioActual();
$rol = (string) ($usuario['rol'] ?? '');
$permisos = obtenerPermisosPorRol($rol);

$clavesPanel = [
    'ver_dashboard',
    'crear_noticias',
    'consultar_noticias_propias',
    'consultar_noticias_ajenas',
    'gestionar_categorias',
    'gestionar_etiquetas',
    'consultar_revision',
    'administrar_usuarios',
    'gestionar_complementos',
    'gestionar_temas',
    'configurar_sistema',
];

$tieneAccesoPanel = false;
foreach ($clavesPanel as $clave) {
    if (!empty($permisos[$clave])) {
        $tieneAccesoPanel = true;
        break;
    }
}

if (!$tieneAccesoPanel) {
    header('Location: ../index.html', true, 302);
    exit;
}

header('Location: ../admin/index.html', true, 302);
exit;
