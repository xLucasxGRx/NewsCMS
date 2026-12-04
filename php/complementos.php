<?php
/**
 * Gestor sencillo de complementos ZIP para NewsCMS.
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/seguridad.php';

header('Content-Type: application/json; charset=utf-8');

if (!$conexionActiva || !$pdo) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'mensaje' => 'Base de datos no disponible.']);
    exit;
}

if (($_GET['canal'] ?? '') === 'patrocinios' || ($_POST['canal'] ?? '') === 'patrocinios') {
    require __DIR__ . '/publicidad.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $modo = $_GET['modo'] ?? 'activos';

    if ($modo === 'activos') {
        listarComplementosActivos($pdo);
    } elseif ($modo === 'admin_lista') {
        listarComplementosAdmin($pdo);
    } elseif ($modo === 'config_publica') {
        obtenerConfigPublicaComplemento($pdo);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Modo no válido.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    procesarAccionComplemento($pdo);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'mensaje' => 'Método no permitido.']);

/**
 * Devuelve únicamente los complementos activos para el portal público.
 */
function listarComplementosActivos(PDO $pdo): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $consulta = $pdo->query(
        'SELECT identificador, nombre, zona, archivo_js, archivo_css
         FROM complementos
         WHERE activo = 1
         ORDER BY id ASC'
    );

    $filas = $consulta->fetchAll();
    $activos = array_values(array_filter($filas, static function (array $fila): bool {
        $id = trim((string) ($fila['identificador'] ?? ''));
        return $id !== '' && preg_match('/^[a-z][a-z0-9_]{1,50}$/', $id) && is_dir(__DIR__ . '/../plugins/' . $id);
    }));

    echo json_encode([
        'ok'           => true,
        'complementos' => $activos,
    ]);
}

/**
 * Garantiza la columna es_predeterminado en complementos (Fase 5.11: todos los complementos son opcionales con es_predeterminado = 0).
 */
function asegurarColumnaOrigenComplementos(PDO $pdo): void
{
    static $verificado = false;
    if ($verificado) {
        return;
    }
    $verificado = true;

    $stmt = $pdo->query("SHOW COLUMNS FROM complementos LIKE 'es_predeterminado'");
    if (!$stmt->fetch()) {
        $pdo->exec('ALTER TABLE complementos ADD COLUMN es_predeterminado TINYINT(1) NOT NULL DEFAULT 0');
    }
}

/**
 * Devuelve configuración pública opcional de un complemento instalado (clave plugin_cfg_<id>).
 */
function obtenerConfigPublicaComplemento(PDO $pdo): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $identificador = trim((string) ($_GET['identificador'] ?? ''));
    if (!preg_match('/^[a-z][a-z0-9_]{1,50}$/', $identificador)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Identificador no válido.']);
        return;
    }

    $clave = 'plugin_cfg_' . $identificador;
    $stmt = $pdo->prepare('SELECT valor FROM configuracion WHERE clave = ? LIMIT 1');
    $stmt->execute([$clave]);
    $fila = $stmt->fetch();
    $cfg = $fila ? json_decode((string) $fila['valor'], true) : null;

    echo json_encode([
        'ok'            => true,
        'identificador' => $identificador,
        'config'        => is_array($cfg) ? $cfg : [],
    ]);
}

/**
 * Lista todos los complementos instalados (solo administrador).
 */
function listarComplementosAdmin(PDO $pdo): void
{
    iniciarSesionSegura();

    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador']) || !tienePermiso('gestionar_complementos')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Solo el administrador puede gestionar complementos.']);
        return;
    }

    asegurarColumnaOrigenComplementos($pdo);

    $consulta = $pdo->query(
        'SELECT id, nombre, identificador, descripcion, version, zona, activo, es_predeterminado, fecha_instalacion
         FROM complementos
         ORDER BY fecha_instalacion DESC, id DESC'
    );

    echo json_encode([
        'ok'           => true,
        'complementos' => $consulta->fetchAll(),
    ]);
}

/**
 * Procesa instalación, activación o desactivación de complementos (solo administrador).
 */
function procesarAccionComplemento(PDO $pdo): void
{
    iniciarSesionSegura();

    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador']) || !tienePermiso('gestionar_complementos')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Solo el administrador puede gestionar complementos.']);
        return;
    }

    if (!validarTokenCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Token CSRF inválido. Recarga la página.']);
        return;
    }

    asegurarColumnaOrigenComplementos($pdo);
    $accion = trim($_POST['accion'] ?? '');

    if ($accion === 'instalar') {
        instalarComplementoZip($pdo);
    } elseif ($accion === 'activar') {
        cambiarEstadoComplemento($pdo, 1);
    } elseif ($accion === 'desactivar') {
        cambiarEstadoComplemento($pdo, 0);
    } elseif ($accion === 'eliminar') {
        eliminarComplementoPersonalizado($pdo);
    } elseif ($accion === 'guardar_config') {
        guardarConfigComplemento($pdo);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Acción no válida.']);
    }
}

/**
 * Valida, extrae de forma segura e instala un paquete ZIP de complemento.
 */
function instalarComplementoZip(PDO $pdo): void
{
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'ZipArchive no está disponible en PHP.']);
        return;
    }

    if (!isset($_FILES['archivo_zip']) || $_FILES['archivo_zip']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Selecciona un archivo ZIP válido.']);
        return;
    }

    $archivo = $_FILES['archivo_zip'];
    $maxZipBytes = 5 * 1024 * 1024; // 5 MB
    if ($archivo['size'] <= 0 || $archivo['size'] > $maxZipBytes) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'El archivo ZIP no debe superar los 5 MB.']);
        return;
    }

    $zip = new ZipArchive();
    if ($zip->open($archivo['tmp_name']) !== true) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'El archivo recibido no es un paquete ZIP válido.']);
        return;
    }

    $validacion = validarEntradasZip($zip);
    if (!$validacion['ok']) {
        $zip->close();
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => $validacion['mensaje']]);
        return;
    }

    $contenidoJson = $zip->getFromName('plugin.json');
    if ($contenidoJson === false) {
        $zip->close();
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'El paquete ZIP debe incluir plugin.json en su raíz.']);
        return;
    }

    $manifiesto = json_decode($contenidoJson, true);
    if (!is_array($manifiesto)) {
        $zip->close();
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'El archivo plugin.json no tiene formato JSON válido.']);
        return;
    }

    $datosPlugin = validarManifiestoPlugin($manifiesto, $validacion['archivos']);
    if (!$datosPlugin['ok']) {
        $zip->close();
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => $datosPlugin['mensaje']]);
        return;
    }

    $meta = $datosPlugin['datos'];
    $identificador = $meta['identificador'];

    // Comprobar si ya existe en MySQL (permitir actualización segura si la versión es superior)
    $stmtExiste = $pdo->prepare('SELECT id, version, activo FROM complementos WHERE identificador = ? LIMIT 1');
    $stmtExiste->execute([$identificador]);
    $existente = $stmtExiste->fetch();

    $directorioDestino = __DIR__ . '/../plugins/' . $identificador;

    if ($existente) {
        $versionActual = (string) ($existente['version'] ?? '0.0.0');
        if (!version_compare($meta['version'], $versionActual, '>')) {
            $zip->close();
            http_response_code(409);
            echo json_encode([
                'ok'      => false,
                'mensaje' => "Ya existe una versión igual o superior (v{$versionActual}) instalada para este complemento.",
            ]);
            return;
        }

        $sufijo = bin2hex(random_bytes(4));
        $dirStaging = __DIR__ . '/../plugins/.tmp_upd_' . $identificador . '_' . $sufijo;
        $dirBackup = __DIR__ . '/../plugins/.bak_upd_' . $identificador . '_' . $sufijo;

        if (!mkdir($dirStaging, 0755, true)) {
            $zip->close();
            http_response_code(500);
            echo json_encode(['ok' => false, 'mensaje' => 'No se pudo preparar el directorio temporal de actualización.']);
            return;
        }

        foreach ($validacion['archivos'] as $rutaRelativa) {
            $contenido = $zip->getFromName($rutaRelativa);
            if ($contenido === false) {
                $zip->close();
                eliminarDirectorioRecursivo($dirStaging);
                http_response_code(500);
                echo json_encode(['ok' => false, 'mensaje' => 'Error al leer un archivo del paquete ZIP.']);
                return;
            }
            $rutaDestino = $dirStaging . '/' . $rutaRelativa;
            $subcarpeta = dirname($rutaDestino);
            if (!is_dir($subcarpeta) && !mkdir($subcarpeta, 0755, true)) {
                $zip->close();
                eliminarDirectorioRecursivo($dirStaging);
                http_response_code(500);
                echo json_encode(['ok' => false, 'mensaje' => 'No se pudo crear una subcarpeta del complemento.']);
                return;
            }
            if (file_put_contents($rutaDestino, $contenido) === false) {
                $zip->close();
                eliminarDirectorioRecursivo($dirStaging);
                http_response_code(500);
                echo json_encode(['ok' => false, 'mensaje' => 'No se pudo escribir un archivo de actualización.']);
                return;
            }
        }
        $zip->close();

        $teniaCarpeta = is_dir($directorioDestino);
        if ($teniaCarpeta && !@rename($directorioDestino, $dirBackup)) {
            eliminarDirectorioRecursivo($dirStaging);
            http_response_code(500);
            echo json_encode(['ok' => false, 'mensaje' => 'No se pudo reemplazar la carpeta anterior del complemento.']);
            return;
        }

        if (!@rename($dirStaging, $directorioDestino)) {
            if ($teniaCarpeta && is_dir($dirBackup)) {
                @rename($dirBackup, $directorioDestino);
            }
            eliminarDirectorioRecursivo($dirStaging);
            http_response_code(500);
            echo json_encode(['ok' => false, 'mensaje' => 'No se pudo activar la nueva versión del complemento.']);
            return;
        }

        try {
            $stmtUpd = $pdo->prepare(
                'UPDATE complementos
                 SET nombre = ?, descripcion = ?, version = ?, zona = ?, archivo_js = ?, archivo_css = ?
                 WHERE id = ?'
            );
            $stmtUpd->execute([
                $meta['nombre'],
                $meta['descripcion'],
                $meta['version'],
                $meta['zona'],
                $meta['archivo_js'],
                $meta['archivo_css'],
                (int) $existente['id'],
            ]);

            if ($teniaCarpeta && is_dir($dirBackup)) {
                eliminarDirectorioRecursivo($dirBackup);
            }

            echo json_encode([
                'ok'          => true,
                'actualizado' => true,
                'id'          => (int) $existente['id'],
                'mensaje'     => "Complemento «{$meta['nombre']}» actualizado correctamente de v{$versionActual} a v{$meta['version']} (se conservó su estado y configuración).",
            ]);
            return;
        } catch (Throwable $e) {
            eliminarDirectorioRecursivo($directorioDestino);
            if ($teniaCarpeta && is_dir($dirBackup)) {
                @rename($dirBackup, $directorioDestino);
            }
            error_log('NewsCMS - Error al actualizar complemento: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['ok' => false, 'mensaje' => 'No se pudo actualizar el registro del complemento en MySQL.']);
            return;
        }
    }

    if (file_exists($directorioDestino)) {
        // Si no existe registro en BD, verificar si es una carpeta residual verificada del mismo complemento
        $dirPluginsBase = realpath(__DIR__ . '/../plugins');
        $destinoReal = realpath($directorioDestino);
        $esResidualVerificado = false;

        if (
            is_dir($directorioDestino)
            && $dirPluginsBase !== false
            && $destinoReal !== false
            && stripos($destinoReal, $dirPluginsBase . DIRECTORY_SEPARATOR) === 0
        ) {
            $rutaManifestResidual = $destinoReal . DIRECTORY_SEPARATOR . 'plugin.json';
            if (is_file($rutaManifestResidual) && is_readable($rutaManifestResidual)) {
                $manifestResidual = json_decode((string) @file_get_contents($rutaManifestResidual), true);
                if (
                    is_array($manifestResidual)
                    && trim((string) ($manifestResidual['identificador'] ?? '')) === $identificador
                ) {
                    $esResidualVerificado = true;
                }
            }
        }

        if ($esResidualVerificado) {
            eliminarDirectorioRecursivo($directorioDestino);
        } else {
            $zip->close();
            http_response_code(409);
            echo json_encode([
                'ok'      => false,
                'mensaje' => 'Se detectó una carpeta residual de origen no verificado en plugins/. Revísala manualmente antes de instalar.',
            ]);
            return;
        }
    }

    if (!mkdir($directorioDestino, 0755, true)) {
        $zip->close();
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo crear la carpeta del complemento.']);
        return;
    }

    // Extraer únicamente los archivos ya validados sin usar rutas peligrosas
    foreach ($validacion['archivos'] as $rutaRelativa) {
        $contenido = $zip->getFromName($rutaRelativa);
        if ($contenido === false) {
            $zip->close();
            eliminarDirectorioRecursivo($directorioDestino);
            http_response_code(500);
            echo json_encode(['ok' => false, 'mensaje' => 'Error al leer un archivo del paquete ZIP.']);
            return;
        }

        $rutaDestino = $directorioDestino . '/' . $rutaRelativa;
        $subcarpeta = dirname($rutaDestino);
        if (!is_dir($subcarpeta) && !mkdir($subcarpeta, 0755, true)) {
            $zip->close();
            eliminarDirectorioRecursivo($directorioDestino);
            http_response_code(500);
            echo json_encode(['ok' => false, 'mensaje' => 'No se pudo crear una subcarpeta del complemento.']);
            return;
        }

        if (file_put_contents($rutaDestino, $contenido) === false) {
            $zip->close();
            eliminarDirectorioRecursivo($directorioDestino);
            http_response_code(500);
            echo json_encode(['ok' => false, 'mensaje' => 'No se pudo escribir un archivo del complemento.']);
            return;
        }
    }

    $zip->close();

    try {
        $stmtInsert = $pdo->prepare(
            'INSERT INTO complementos (nombre, identificador, descripcion, version, zona, archivo_js, archivo_css, activo, es_predeterminado)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0)'
        );
        $stmtInsert->execute([
            $meta['nombre'],
            $identificador,
            $meta['descripcion'],
            $meta['version'],
            $meta['zona'],
            $meta['archivo_js'],
            $meta['archivo_css'],
        ]);

        echo json_encode([
            'ok'      => true,
            'id'      => (int) $pdo->lastInsertId(),
            'mensaje' => 'Complemento instalado correctamente en estado inactivo.',
        ]);
    } catch (Throwable $e) {
        eliminarDirectorioRecursivo($directorioDestino);
        error_log('NewsCMS - Error al registrar complemento: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo registrar el complemento en MySQL.']);
    }
}

/**
 * Inspecciona todas las entradas del ZIP antes de extraerlas.
 */
function validarEntradasZip(ZipArchive $zip): array
{
    $maxArchivos = 30;
    $maxDescomprimido = 10 * 1024 * 1024; // 10 MB

    if ($zip->numFiles <= 0 || $zip->numFiles > $maxArchivos) {
        return ['ok' => false, 'mensaje' => 'El paquete ZIP excede el límite de archivos permitido (máximo 30).'];
    }

    $extensionesSeguras = ['json', 'js', 'css', 'png', 'jpg', 'jpeg', 'webp', 'woff2', 'txt'];
    $extensionesProhibidas = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phps', 'exe', 'bat', 'cmd', 'sh', 'ps1', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp'];
    $archivosValidados = [];
    $tamanoAcumulado = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if (!$stat) {
            return ['ok' => false, 'mensaje' => 'No se pudo inspeccionar una entrada del ZIP.'];
        }

        $nombre = $stat['name'];

        // Rechazar rutas absolutas, traversals o caracteres nulos
        if (
            strpos($nombre, "\0") !== false ||
            strpos($nombre, '..') !== false ||
            strpos($nombre, '\\') !== false ||
            strpos($nombre, ':') !== false ||
            strpos($nombre, '/') === 0
        ) {
            return ['ok' => false, 'mensaje' => 'El paquete ZIP contiene rutas peligrosas o no permitidas.'];
        }

        // Rechazar enlaces simbólicos (modo POSIX 0120000)
        $modoPosix = (($stat['external_attributes'] ?? 0) >> 16) & 0170000;
        if ($modoPosix === 0120000) {
            return ['ok' => false, 'mensaje' => 'El paquete ZIP contiene enlaces simbólicos no permitidos.'];
        }

        // Omitir entradas de directorio
        if (substr($nombre, -1) === '/') {
            continue;
        }

        $nombreBase = strtolower(basename($nombre));
        if ($nombreBase === '.htaccess' || strpos($nombreBase, '.php') !== false) {
            return ['ok' => false, 'mensaje' => 'El paquete ZIP contiene archivos ejecutables o de configuración prohibidos.'];
        }

        $ext = strtolower(pathinfo($nombreBase, PATHINFO_EXTENSION));
        if (in_array($ext, $extensionesProhibidas, true) || !in_array($ext, $extensionesSeguras, true)) {
            return ['ok' => false, 'mensaje' => "Tipo de archivo no permitido dentro del ZIP: {$nombreBase}"];
        }

        $tamanoAcumulado += (int) $stat['size'];
        if ($tamanoAcumulado > $maxDescomprimido) {
            return ['ok' => false, 'mensaje' => 'El tamaño descomprimido del paquete supera el límite de 10 MB.'];
        }

        $archivosValidados[] = $nombre;
    }

    return ['ok' => true, 'archivos' => $archivosValidados];
}

/**
 * Valida las propiedades obligatorias del archivo plugin.json.
 */
function validarManifiestoPlugin(array $manifiesto, array $archivosZip): array
{
    $identificador = trim((string) ($manifiesto['identificador'] ?? ''));
    $nombre = trim((string) ($manifiesto['nombre'] ?? ''));
    $descripcion = trim((string) ($manifiesto['descripcion'] ?? ''));
    $version = trim((string) ($manifiesto['version'] ?? ''));
    $zona = trim((string) ($manifiesto['zona'] ?? 'portada_inferior'));
    $archivoJs = trim((string) ($manifiesto['archivo_js'] ?? 'principal.js'));
    $archivoCss = trim((string) ($manifiesto['archivo_css'] ?? ''));

    if (!preg_match('/^[a-z][a-z0-9_]{1,50}$/', $identificador)) {
        return ['ok' => false, 'mensaje' => 'El identificador del complemento no es válido.'];
    }

    if ($nombre === '' || mb_strlen($nombre) > 120) {
        return ['ok' => false, 'mensaje' => 'El nombre del complemento es obligatorio (máximo 120 caracteres).'];
    }

    if (mb_strlen($descripcion) > 255) {
        return ['ok' => false, 'mensaje' => 'La descripción del complemento supera los 255 caracteres.'];
    }

    if ($version === '' || mb_strlen($version) > 30) {
        return ['ok' => false, 'mensaje' => 'La versión del complemento es obligatoria.'];
    }

    if (!preg_match('/^[a-z][a-z0-9_]{1,50}$/', $zona)) {
        return ['ok' => false, 'mensaje' => 'La zona indicada en plugin.json no es válida.'];
    }

    if (!preg_match('/^[a-zA-Z0-9._-]+\.js$/', $archivoJs) || !in_array($archivoJs, $archivosZip, true)) {
        return ['ok' => false, 'mensaje' => 'El archivo JavaScript principal indicado en plugin.json no existe o no es válido.'];
    }

    if ($archivoCss !== '') {
        if (!preg_match('/^[a-zA-Z0-9._-]+\.css$/', $archivoCss) || !in_array($archivoCss, $archivosZip, true)) {
            return ['ok' => false, 'mensaje' => 'El archivo CSS indicado en plugin.json no existe o no es válido.'];
        }
    }

    if (array_key_exists('dependencias', $manifiesto)) {
        if (!is_array($manifiesto['dependencias'])) {
            return ['ok' => false, 'mensaje' => 'El campo dependencias de plugin.json debe ser una lista.'];
        }
        foreach ($manifiesto['dependencias'] as $dep) {
            if (!is_string($dep) || !preg_match('/^[a-z][a-z0-9_]{1,50}$/', $dep)) {
                return ['ok' => false, 'mensaje' => 'Una dependencia declarada en plugin.json no tiene un identificador válido.'];
            }
        }
    }

    return [
        'ok'    => true,
        'datos' => [
            'identificador' => $identificador,
            'nombre'        => $nombre,
            'descripcion'   => $descripcion !== '' ? $descripcion : null,
            'version'       => $version,
            'zona'          => $zona,
            'archivo_js'    => $archivoJs,
            'archivo_css'   => $archivoCss !== '' ? $archivoCss : null,
        ],
    ];
}

/**
 * Activa (1) o desactiva (0) un complemento existente en MySQL.
 */
function cambiarEstadoComplemento(PDO $pdo, int $nuevoEstado): void
{
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Complemento no válido.']);
        return;
    }

    $stmt = $pdo->prepare('SELECT id FROM complementos WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Complemento no encontrado.']);
        return;
    }

    $upd = $pdo->prepare('UPDATE complementos SET activo = ? WHERE id = ?');
    $upd->execute([$nuevoEstado, $id]);

    echo json_encode([
        'ok'      => true,
        'mensaje' => $nuevoEstado === 1 ? 'Complemento activado.' : 'Complemento desactivado.',
    ]);
}

/**
 * Guarda configuración personalizada (JSON) para un complemento instalado mediante ZIP.
 */
function guardarConfigComplemento(PDO $pdo): void
{
    $identificador = trim((string) ($_POST['identificador'] ?? ''));
    if (!preg_match('/^[a-z][a-z0-9_]{1,50}$/', $identificador)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Identificador de complemento no válido.']);
        return;
    }

    $stmt = $pdo->prepare('SELECT id, es_predeterminado FROM complementos WHERE identificador = ? LIMIT 1');
    $stmt->execute([$identificador]);
    $plugin = $stmt->fetch();
    if (!$plugin) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Complemento no encontrado.']);
        return;
    }

    $titulo = trim((string) ($_POST['titulo'] ?? 'Aviso institucional'));
    $mensaje = trim((string) ($_POST['mensaje'] ?? ''));
    if ($mensaje === '' || mb_strlen($mensaje) > 400) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'El mensaje es obligatorio y no debe superar los 400 caracteres.']);
        return;
    }
    if (mb_strlen($titulo) > 120) {
        $titulo = mb_substr($titulo, 0, 120);
    }

    $payload = json_encode([
        'titulo'  => $titulo !== '' ? $titulo : 'Aviso institucional',
        'mensaje' => $mensaje,
    ], JSON_UNESCAPED_UNICODE);

    $clave = 'plugin_cfg_' . $identificador;
    $upd = $pdo->prepare(
        'INSERT INTO configuracion (clave, valor) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
    );
    $upd->execute([$clave, $payload]);

    echo json_encode([
        'ok'      => true,
        'mensaje' => 'Configuración del complemento guardada correctamente.',
    ]);
}

/**
 * Comprueba si algún otro complemento instalado declara dependencia sobre $identificador.
 *
 * @return string[] Nombres de los complementos dependientes encontrados.
 */
function verificarDependenciasComplemento(PDO $pdo, string $identificador): array
{
    $dependientes = [];
    $basePlugins = realpath(__DIR__ . '/../plugins');
    if ($basePlugins === false) {
        return $dependientes;
    }

    $stmt = $pdo->prepare('SELECT nombre, identificador FROM complementos WHERE identificador <> ?');
    $stmt->execute([$identificador]);
    $otros = $stmt->fetchAll();

    foreach ($otros as $otro) {
        $otroId = (string) ($otro['identificador'] ?? '');
        if (!preg_match('/^[a-z][a-z0-9_]{1,50}$/', $otroId)) {
            continue;
        }
        $rutaJson = $basePlugins . DIRECTORY_SEPARATOR . $otroId . DIRECTORY_SEPARATOR . 'plugin.json';
        if (!is_file($rutaJson) || !is_readable($rutaJson)) {
            continue;
        }
        $manifiesto = json_decode((string) file_get_contents($rutaJson), true);
        if (is_array($manifiesto) && !empty($manifiesto['dependencias']) && is_array($manifiesto['dependencias'])) {
            if (in_array($identificador, $manifiesto['dependencias'], true)) {
                $dependientes[] = (string) ($otro['nombre'] ?? $otroId);
            }
        }
    }

    return $dependientes;
}

/**
 * Elimina de forma segura cualquier complemento opcional instalado (solo si está inactivo y sin dependencias).
 */
function eliminarComplementoPersonalizado(PDO $pdo): void
{
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Complemento no válido.']);
        return;
    }

    $stmt = $pdo->prepare('SELECT id, nombre, identificador, activo FROM complementos WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $plugin = $stmt->fetch();
    if (!$plugin) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Complemento no encontrado.']);
        return;
    }

    $identificador = (string) $plugin['identificador'];

    if ((int) $plugin['activo'] === 1) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'mensaje' => 'Desactiva el complemento antes de eliminarlo.']);
        return;
    }

    if (!preg_match('/^[a-z][a-z0-9_]{1,50}$/', $identificador)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Identificador de complemento no válido.']);
        return;
    }

    $dependientes = verificarDependenciasComplemento($pdo, $identificador);
    if (count($dependientes) > 0) {
        http_response_code(409);
        echo json_encode([
            'ok'           => false,
            'dependencias' => $dependientes,
            'mensaje'      => 'No se puede eliminar este complemento porque es requerido por: ' . implode(', ', $dependientes) . '.',
        ]);
        return;
    }

    $basePlugins = realpath(__DIR__ . '/../plugins');
    $rutaDestino = $basePlugins ? realpath($basePlugins . DIRECTORY_SEPARATOR . $identificador) : false;

    if ($rutaDestino !== false && $basePlugins !== false) {
        $prefijo = rtrim($basePlugins, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($rutaDestino, $prefijo) || $rutaDestino === $basePlugins) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'mensaje' => 'Ruta de complemento fuera del directorio permitido.']);
            return;
        }
        eliminarDirectorioRecursivo($rutaDestino);
    }

    $pdo->prepare('DELETE FROM complementos WHERE id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM configuracion WHERE clave = ?')->execute(['plugin_cfg_' . $identificador]);

    echo json_encode([
        'ok'      => true,
        'mensaje' => "Complemento «{$plugin['nombre']}» eliminado correctamente.",
    ]);
}

/**
 * Limpia una carpeta si falla la instalación del ZIP.
 */
function eliminarDirectorioRecursivo(string $ruta): void
{
    if (!is_dir($ruta)) {
        return;
    }
    $elementos = scandir($ruta);
    if ($elementos === false) {
        return;
    }
    foreach ($elementos as $elemento) {
        if ($elemento === '.' || $elemento === '..') {
            continue;
        }
        $subruta = $ruta . '/' . $elemento;
        if (is_dir($subruta)) {
            eliminarDirectorioRecursivo($subruta);
        } else {
            @unlink($subruta);
        }
    }
    @rmdir($ruta);
}
