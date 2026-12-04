<?php
/**
 * Endpoint del complemento Gestor de Publicidad 2.0 para NewsCMS.
 * Soporta programación automática por fechas, ordenación, estadísticas reales
 * (impresiones, clics, CTR), optimización de imágenes y límite de 3 anuncios activos en portada.
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/seguridad.php';

if (!ini_get('date.timezone')) {
    date_default_timezone_set('America/Lima');
}

const PUBLICIDAD_LIMITE_PORTADA = 3;
const PUBLICIDAD_TAMANO_MAX_BYTES = 3 * 1024 * 1024; // 3 MB
const PUBLICIDAD_MAX_ANCHO = 1200;
const PUBLICIDAD_MAX_ALTO = 900;

header('Content-Type: application/json; charset=utf-8');

if (!$conexionActiva || !$pdo) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'mensaje' => 'Base de datos no disponible.']);
    exit;
}

asegurarEsquemaPublicidad20($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $modo = $_GET['modo'] ?? 'publico';

    if ($modo === 'publico') {
        listarAnunciosPublicos($pdo);
    } elseif ($modo === 'admin_lista') {
        listarAnunciosAdmin($pdo);
    } elseif ($modo === 'imagen') {
        servirImagenAnuncio($pdo);
    } elseif ($modo === 'clic') {
        registrarClicYRedirigir($pdo);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Modo no válido.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accionPost = obtenerAccionPost();
    if ($accionPost === 'registrar_impresion' || $accionPost === 'registrar_clic') {
        registrarEventoPublicoAnuncio($pdo, $accionPost);
        exit;
    }

    procesarOperacionAnuncio($pdo);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'mensaje' => 'Método no permitido.']);

/**
 * Migración segura e idempotente para añadir columnas 2.0 a la tabla `anuncios`
 * sin eliminar registros ni columnas existentes.
 */
function asegurarEsquemaPublicidad20(PDO $pdo): void
{
    static $verificado = false;
    if ($verificado) {
        return;
    }
    $verificado = true;

    try {
        $stmt = $pdo->query(
            "SELECT COLUMN_NAME
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'anuncios'"
        );
        $existentes = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        if (empty($existentes)) {
            return;
        }

        $mapa = array_flip(array_map('strtolower', $existentes));
        $alteraciones = [
            'texto_boton'  => "ADD COLUMN texto_boton VARCHAR(60) NOT NULL DEFAULT 'Visitar sitio' AFTER enlace",
            'texto_alt'    => "ADD COLUMN texto_alt VARCHAR(160) NULL AFTER texto_boton",
            'encuadre'     => "ADD COLUMN encuadre ENUM('cover','contain','center') NOT NULL DEFAULT 'cover' AFTER texto_alt",
            'fecha_inicio' => "ADD COLUMN fecha_inicio DATETIME NULL AFTER encuadre",
            'fecha_fin'    => "ADD COLUMN fecha_fin DATETIME NULL AFTER fecha_inicio",
            'orden'        => "ADD COLUMN orden INT NOT NULL DEFAULT 0 AFTER fecha_fin",
            'impresiones'  => "ADD COLUMN impresiones INT UNSIGNED NOT NULL DEFAULT 0 AFTER visible",
            'clics'        => "ADD COLUMN clics INT UNSIGNED NOT NULL DEFAULT 0 AFTER impresiones",
        ];

        $pendientes = [];
        foreach ($alteraciones as $columna => $sqlCol) {
            if (!isset($mapa[$columna])) {
                $pendientes[] = $sqlCol;
            }
        }

        if (!empty($pendientes)) {
            $pdo->exec('ALTER TABLE anuncios ' . implode(', ', $pendientes));
        }
    } catch (Throwable $e) {
        // Si no se puede alterar por permisos, se continúa sin interrumpir el servicio.
    }
}

/**
 * Lee el parámetro `accion` desde POST o cuerpo JSON (para navigator.sendBeacon / fetch).
 */
function obtenerPayloadPost(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    if (!empty($_POST)) {
        $cache = $_POST;
        return $cache;
    }

    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $cache = $json;
            return $cache;
        }
    }

    $cache = [];
    return $cache;
}

function obtenerAccionPost(): string
{
    $payload = obtenerPayloadPost();
    return trim((string) ($payload['accion'] ?? ''));
}

function calcularEstadoEfectivoAnuncio(array $fila, string $ahora): string
{
    if ((int) ($fila['visible'] ?? 0) !== 1) {
        return 'inactivo';
    }

    $inicio = !empty($fila['fecha_inicio']) ? (string) $fila['fecha_inicio'] : null;
    $fin = !empty($fila['fecha_fin']) ? (string) $fila['fecha_fin'] : null;

    if ($inicio !== null && $inicio > $ahora) {
        return 'programado';
    }

    if ($fin !== null && $fin < $ahora) {
        return 'finalizado';
    }

    return 'visible';
}

function calcularCtr(int $impresiones, int $clics): float
{
    if ($impresiones <= 0) {
        return 0.0;
    }
    return round(($clics / $impresiones) * 100, 2);
}

/**
 * Devuelve hasta 3 anuncios visibles y vigentes si el complemento gestor_publicidad está activo.
 */
function listarAnunciosPublicos(PDO $pdo): void
{
    $stmtEstado = $pdo->prepare(
        "SELECT activo FROM complementos WHERE identificador = 'gestor_publicidad' LIMIT 1"
    );
    $stmtEstado->execute();
    $plugin = $stmtEstado->fetch();

    if (!$plugin || (int) $plugin['activo'] !== 1) {
        echo json_encode([
            'ok'             => true,
            'activo'         => false,
            'limite_publico' => PUBLICIDAD_LIMITE_PORTADA,
            'anuncios'       => [],
        ]);
        return;
    }

    $ahora = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        'SELECT id, titulo, descripcion, imagen, enlace, texto_boton, texto_alt, encuadre, orden
         FROM anuncios
         WHERE visible = 1
           AND (fecha_inicio IS NULL OR fecha_inicio <= ?)
           AND (fecha_fin IS NULL OR fecha_fin >= ?)
         ORDER BY orden ASC, fecha_creacion DESC, id DESC
         LIMIT ' . PUBLICIDAD_LIMITE_PORTADA
    );
    $stmt->execute([$ahora, $ahora]);
    $anuncios = $stmt->fetchAll();

    echo json_encode([
        'ok'             => true,
        'activo'         => true,
        'limite_publico' => PUBLICIDAD_LIMITE_PORTADA,
        'anuncios'       => $anuncios,
    ]);
}

/**
 * Registra un clic real en MariaDB para un anuncio vigente y redirige al destino
 * legítimo almacenado en base de datos (nunca confía en URLs enviadas por el cliente).
 */
function registrarClicYRedirigir(PDO $pdo): void
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no válido.']);
        return;
    }

    $stmtEstado = $pdo->prepare(
        "SELECT activo FROM complementos WHERE identificador = 'gestor_publicidad' LIMIT 1"
    );
    $stmtEstado->execute();
    $plugin = $stmtEstado->fetch();
    if (!$plugin || (int) $plugin['activo'] !== 1) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Complemento no disponible.']);
        return;
    }

    $ahora = date('Y-m-d H:i:s');
    $stmtAnuncio = $pdo->prepare(
        'SELECT id, enlace FROM anuncios
         WHERE id = ?
           AND visible = 1
           AND (fecha_inicio IS NULL OR fecha_inicio <= ?)
           AND (fecha_fin IS NULL OR fecha_fin >= ?)
         LIMIT 1'
    );
    $stmtAnuncio->execute([$id, $ahora, $ahora]);
    $anuncio = $stmtAnuncio->fetch();

    if (!$anuncio) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no disponible o fuera de vigencia.']);
        return;
    }

    $destino = trim((string) ($anuncio['enlace'] ?? ''));
    if ($destino === '' || !validarEnlaceHttps($destino)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Destino del anuncio no válido.']);
        return;
    }

    $stmtUpd = $pdo->prepare('UPDATE anuncios SET clics = clics + 1 WHERE id = ?');
    $stmtUpd->execute([$id]);

    header_remove('Content-Type');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('Location: ' . $destino, true, 302);
    exit;
}

/**
 * Registra impresiones o clics desde el portal público sin almacenar IP ni datos personales.
 * Deduplica impresiones por anuncio y carga de página (`token_carga`) para evitar
 * duplicados del IntersectionObserver sin bloquear recargas o visitas posteriores.
 */
function registrarEventoPublicoAnuncio(PDO $pdo, string $accion): void
{
    $payload = obtenerPayloadPost();
    $id = (int) ($payload['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no válido.']);
        return;
    }

    $stmtEstado = $pdo->prepare(
        "SELECT activo FROM complementos WHERE identificador = 'gestor_publicidad' LIMIT 1"
    );
    $stmtEstado->execute();
    $plugin = $stmtEstado->fetch();
    if (!$plugin || (int) $plugin['activo'] !== 1) {
        echo json_encode(['ok' => false, 'mensaje' => 'Complemento inactivo.']);
        return;
    }

    $ahora = date('Y-m-d H:i:s');
    $stmtAnuncio = $pdo->prepare(
        'SELECT id FROM anuncios
         WHERE id = ?
           AND visible = 1
           AND (fecha_inicio IS NULL OR fecha_inicio <= ?)
           AND (fecha_fin IS NULL OR fecha_fin >= ?)
         LIMIT 1'
    );
    $stmtAnuncio->execute([$id, $ahora, $ahora]);
    if (!$stmtAnuncio->fetch()) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no vigente.']);
        return;
    }

    if ($accion === 'registrar_impresion') {
        $tokenCarga = trim((string) ($payload['token_carga'] ?? ''));
        if ($tokenCarga !== '' && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $tokenCarga)) {
            iniciarSesionSegura();
            if (!isset($_SESSION['pub_imp_cargas']) || !is_array($_SESSION['pub_imp_cargas'])) {
                $_SESSION['pub_imp_cargas'] = [];
            }

            $claveCarga = $id . ':' . $tokenCarga;
            if (isset($_SESSION['pub_imp_cargas'][$claveCarga])) {
                echo json_encode(['ok' => true, 'duplicado' => true]);
                return;
            }

            $stmt = $pdo->prepare('UPDATE anuncios SET impresiones = impresiones + 1 WHERE id = ?');
            $stmt->execute([$id]);

            $_SESSION['pub_imp_cargas'][$claveCarga] = time();
            if (count($_SESSION['pub_imp_cargas']) > 60) {
                $_SESSION['pub_imp_cargas'] = array_slice($_SESSION['pub_imp_cargas'], -60, null, true);
            }

            echo json_encode(['ok' => true, 'duplicado' => false]);
            return;
        }

        $stmt = $pdo->prepare('UPDATE anuncios SET impresiones = impresiones + 1 WHERE id = ?');
        $stmt->execute([$id]);
        echo json_encode(['ok' => true, 'duplicado' => false]);
        return;
    }

    $stmt = $pdo->prepare('UPDATE anuncios SET clics = clics + 1 WHERE id = ?');
    $stmt->execute([$id]);
    echo json_encode(['ok' => true]);
}

/**
 * Lista todos los anuncios registrados para el administrador junto con resumen y métricas.
 */
function listarAnunciosAdmin(PDO $pdo): void
{
    iniciarSesionSegura();

    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Solo el administrador puede gestionar la publicidad.']);
        return;
    }

    $ahora = date('Y-m-d H:i:s');
    $filas = $pdo->query(
        'SELECT id, titulo, descripcion, imagen, enlace, texto_boton, texto_alt, encuadre,
                fecha_inicio, fecha_fin, orden, visible, impresiones, clics, fecha_creacion
         FROM anuncios
         ORDER BY orden ASC, fecha_creacion DESC, id DESC'
    )->fetchAll();

    $resumen = [
        'total'               => 0,
        'visibles'            => 0,
        'en_portada'          => 0,
        'programados'         => 0,
        'finalizados'         => 0,
        'inactivos'           => 0,
        'impresiones_totales' => 0,
        'clics_totales'       => 0,
        'ctr_global'          => 0.0,
        'limite_publico'      => PUBLICIDAD_LIMITE_PORTADA,
    ];

    $anuncios = [];
    $visiblesEnPortada = 0;

    foreach ($filas as $fila) {
        $estadoEfectivo = calcularEstadoEfectivoAnuncio($fila, $ahora);
        $impresiones = (int) ($fila['impresiones'] ?? 0);
        $clics = (int) ($fila['clics'] ?? 0);
        $ctr = calcularCtr($impresiones, $clics);

        $enPortada = false;
        if ($estadoEfectivo === 'visible') {
            $resumen['visibles']++;
            if ($visiblesEnPortada < PUBLICIDAD_LIMITE_PORTADA) {
                $enPortada = true;
                $visiblesEnPortada++;
            }
        } elseif ($estadoEfectivo === 'programado') {
            $resumen['programados']++;
        } elseif ($estadoEfectivo === 'finalizado') {
            $resumen['finalizados']++;
        } else {
            $resumen['inactivos']++;
        }

        $resumen['total']++;
        $resumen['impresiones_totales'] += $impresiones;
        $resumen['clics_totales'] += $clics;

        $anuncios[] = [
            'id'              => (int) $fila['id'],
            'titulo'          => (string) $fila['titulo'],
            'descripcion'     => $fila['descripcion'] !== null ? (string) $fila['descripcion'] : '',
            'imagen'          => $fila['imagen'] !== null ? (string) $fila['imagen'] : '',
            'enlace'          => (string) $fila['enlace'],
            'texto_boton'     => trim((string) ($fila['texto_boton'] ?? '')) !== '' ? (string) $fila['texto_boton'] : 'Visitar sitio',
            'texto_alt'       => $fila['texto_alt'] !== null ? (string) $fila['texto_alt'] : '',
            'encuadre'        => in_array($fila['encuadre'] ?? 'cover', ['cover', 'contain', 'center'], true) ? $fila['encuadre'] : 'cover',
            'fecha_inicio'    => $fila['fecha_inicio'] ?: null,
            'fecha_fin'       => $fila['fecha_fin'] ?: null,
            'orden'           => (int) ($fila['orden'] ?? 0),
            'visible'         => (int) ($fila['visible'] ?? 0),
            'estado_efectivo' => $estadoEfectivo,
            'en_portada'      => $enPortada,
            'impresiones'     => $impresiones,
            'clics'           => $clics,
            'ctr'             => $ctr,
            'fecha_creacion'  => (string) ($fila['fecha_creacion'] ?? ''),
        ];
    }

    $resumen['en_portada'] = $visiblesEnPortada;
    $resumen['ctr_global'] = calcularCtr($resumen['impresiones_totales'], $resumen['clics_totales']);

    echo json_encode([
        'ok'          => true,
        'ahora'       => $ahora,
        'resumen'     => $resumen,
        'capacidades' => [
            'gd_disponible'   => extension_loaded('gd'),
            'webp_disponible' => extension_loaded('gd') && function_exists('imagewebp'),
            'tamano_max_mb'   => (int) (PUBLICIDAD_TAMANO_MAX_BYTES / (1024 * 1024)),
        ],
        'anuncios'    => $anuncios,
    ]);
}

/**
 * Entrega de forma segura la imagen registrada de un anuncio (visible o para administrador).
 */
function servirImagenAnuncio(PDO $pdo): void
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no válido.']);
        return;
    }

    $stmt = $pdo->prepare('SELECT imagen, visible FROM anuncios WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $anuncio = $stmt->fetch();

    if (!$anuncio) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no encontrado.']);
        return;
    }

    if ((int) ($anuncio['visible'] ?? 0) !== 1) {
        iniciarSesionSegura();
        if (!estaAutenticado() || !tieneRol(['administrador'])) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'mensaje' => 'Recurso no disponible.']);
            return;
        }
    }

    $rutaRelativa = trim((string) ($anuncio['imagen'] ?? ''));
    if ($rutaRelativa === '' || strpos($rutaRelativa, 'uploads/publicidad/') !== 0 || strpos($rutaRelativa, '..') !== false) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'El anuncio no posee imagen válida.']);
        return;
    }

    $dirPermitido = realpath(__DIR__ . '/../uploads/publicidad');
    $archivoReal = realpath(__DIR__ . '/../' . $rutaRelativa);

    if (
        $dirPermitido === false
        || $archivoReal === false
        || strpos($archivoReal, $dirPermitido . DIRECTORY_SEPARATOR) !== 0
        || !is_file($archivoReal)
    ) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Archivo de imagen no encontrado.']);
        return;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, $archivoReal) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $mimesPermitidos = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $mimesPermitidos, true)) {
        http_response_code(415);
        echo json_encode(['ok' => false, 'mensaje' => 'Formato de imagen no permitido.']);
        return;
    }

    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    header('Content-Length: ' . filesize($archivoReal));
    readfile($archivoReal);
}

/**
 * Procesa creación, edición, cambio de visibilidad, reordenación y eliminación (solo administrador).
 */
function procesarOperacionAnuncio(PDO $pdo): void
{
    iniciarSesionSegura();

    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Solo el administrador puede gestionar la publicidad.']);
        return;
    }

    if (!validarTokenCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Token CSRF inválido. Recarga la página.']);
        return;
    }

    $accion = trim((string) ($_POST['accion'] ?? ''));

    if ($accion === 'crear') {
        crearAnuncio($pdo);
    } elseif ($accion === 'editar') {
        editarAnuncio($pdo);
    } elseif ($accion === 'cambiar_visibilidad') {
        cambiarVisibilidadAnuncio($pdo);
    } elseif ($accion === 'reordenar') {
        reordenarAnuncio($pdo);
    } elseif ($accion === 'eliminar') {
        eliminarAnuncio($pdo);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Acción no válida.']);
    }
}

function crearAnuncio(PDO $pdo): void
{
    $validacion = validarDatosAnuncio();
    if (!$validacion['ok']) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => $validacion['mensaje']]);
        return;
    }

    $rutaImagen = null;
    $optimizadaWebp = false;
    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $resultadoImagen = procesarImagenPublicidad($_FILES['imagen']);
        if (!$resultadoImagen['ok']) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'mensaje' => $resultadoImagen['mensaje']]);
            return;
        }
        $rutaImagen = $resultadoImagen['ruta'];
        $optimizadaWebp = !empty($resultadoImagen['optimizada_webp']);
    }

    $d = $validacion['datos'];
    $stmt = $pdo->prepare(
        'INSERT INTO anuncios (
            titulo, descripcion, imagen, enlace, texto_boton, texto_alt,
            encuadre, fecha_inicio, fecha_fin, orden, visible
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $d['titulo'],
        $d['descripcion'],
        $rutaImagen,
        $d['enlace'],
        $d['texto_boton'],
        $d['texto_alt'],
        $d['encuadre'],
        $d['fecha_inicio'],
        $d['fecha_fin'],
        $d['orden'],
        $d['visible'],
    ]);

    echo json_encode([
        'ok'              => true,
        'id'              => (int) $pdo->lastInsertId(),
        'optimizada_webp' => $optimizadaWebp,
        'mensaje'         => 'Anuncio registrado correctamente.',
    ]);
}

function editarAnuncio(PDO $pdo): void
{
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no válido.']);
        return;
    }

    $stmtExistente = $pdo->prepare('SELECT id, imagen FROM anuncios WHERE id = ? LIMIT 1');
    $stmtExistente->execute([$id]);
    $existente = $stmtExistente->fetch();

    if (!$existente) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no encontrado.']);
        return;
    }

    $validacion = validarDatosAnuncio();
    if (!$validacion['ok']) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => $validacion['mensaje']]);
        return;
    }

    $imagenAnterior = trim((string) ($existente['imagen'] ?? ''));
    $rutaImagen = $imagenAnterior !== '' ? $imagenAnterior : null;
    $reemplazadaOEliminada = false;
    $optimizadaWebp = false;

    $solicitaEliminarImagen = !empty($_POST['eliminar_imagen']) && (string) $_POST['eliminar_imagen'] === '1';

    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $resultadoImagen = procesarImagenPublicidad($_FILES['imagen']);
        if (!$resultadoImagen['ok']) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'mensaje' => $resultadoImagen['mensaje']]);
            return;
        }
        $rutaImagen = $resultadoImagen['ruta'];
        $optimizadaWebp = !empty($resultadoImagen['optimizada_webp']);
        $reemplazadaOEliminada = true;
    } elseif ($solicitaEliminarImagen) {
        $rutaImagen = null;
        $reemplazadaOEliminada = true;
    }

    $d = $validacion['datos'];
    $stmt = $pdo->prepare(
        'UPDATE anuncios
         SET titulo = ?, descripcion = ?, imagen = ?, enlace = ?,
             texto_boton = ?, texto_alt = ?, encuadre = ?,
             fecha_inicio = ?, fecha_fin = ?, orden = ?, visible = ?
         WHERE id = ?'
    );
    $stmt->execute([
        $d['titulo'],
        $d['descripcion'],
        $rutaImagen,
        $d['enlace'],
        $d['texto_boton'],
        $d['texto_alt'],
        $d['encuadre'],
        $d['fecha_inicio'],
        $d['fecha_fin'],
        $d['orden'],
        $d['visible'],
        $id,
    ]);

    if ($reemplazadaOEliminada && $imagenAnterior !== '' && $imagenAnterior !== $rutaImagen) {
        limpiarImagenPublicidadSiHuerfana($pdo, $imagenAnterior, $id);
    }

    echo json_encode([
        'ok'              => true,
        'optimizada_webp' => $optimizadaWebp,
        'mensaje'         => 'Anuncio actualizado correctamente.',
    ]);
}

function cambiarVisibilidadAnuncio(PDO $pdo): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $visible = !empty($_POST['visible']) ? 1 : 0;

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no válido.']);
        return;
    }

    $stmt = $pdo->prepare('UPDATE anuncios SET visible = ? WHERE id = ?');
    $stmt->execute([$visible, $id]);

    echo json_encode([
        'ok'      => true,
        'mensaje' => $visible === 1 ? 'Anuncio activado en el portal.' : 'Anuncio ocultado del portal.',
    ]);
}

/**
 * Reordena un anuncio hacia arriba o hacia abajo normalizando valores consecutivos de `orden`.
 */
function reordenarAnuncio(PDO $pdo): void
{
    $id = (int) ($_POST['id'] ?? 0);
    $direccion = trim((string) ($_POST['direccion'] ?? ''));

    if ($id <= 0 || !in_array($direccion, ['arriba', 'abajo'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Parámetros de ordenación no válidos.']);
        return;
    }

    $filas = $pdo->query(
        'SELECT id FROM anuncios ORDER BY orden ASC, fecha_creacion DESC, id DESC'
    )->fetchAll(PDO::FETCH_COLUMN);

    $ids = array_map('intval', $filas);
    $indice = array_search($id, $ids, true);

    if ($indice === false) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no encontrado.']);
        return;
    }

    $destino = $direccion === 'arriba' ? $indice - 1 : $indice + 1;
    if ($destino < 0 || $destino >= count($ids)) {
        echo json_encode(['ok' => true, 'mensaje' => 'El anuncio ya está en ese extremo del orden.']);
        return;
    }

    $tmp = $ids[$indice];
    $ids[$indice] = $ids[$destino];
    $ids[$destino] = $tmp;

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE anuncios SET orden = ? WHERE id = ?');
        foreach ($ids as $pos => $anuncioId) {
            $stmt->execute([$pos + 1, $anuncioId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo actualizar el orden de los anuncios.']);
        return;
    }

    echo json_encode([
        'ok'      => true,
        'mensaje' => 'Orden de aparición actualizado.',
    ]);
}

function eliminarAnuncio(PDO $pdo): void
{
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no válido.']);
        return;
    }

    $stmtExistente = $pdo->prepare('SELECT imagen FROM anuncios WHERE id = ? LIMIT 1');
    $stmtExistente->execute([$id]);
    $existente = $stmtExistente->fetch();

    if (!$existente) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Anuncio no encontrado.']);
        return;
    }

    $imagenAnterior = trim((string) ($existente['imagen'] ?? ''));

    $stmt = $pdo->prepare('DELETE FROM anuncios WHERE id = ?');
    $stmt->execute([$id]);

    if ($imagenAnterior !== '') {
        limpiarImagenPublicidadSiHuerfana($pdo, $imagenAnterior, $id);
    }

    echo json_encode([
        'ok'      => true,
        'mensaje' => 'Anuncio eliminado correctamente.',
    ]);
}

/**
 * Elimina un archivo de imagen de `uploads/publicidad/` solo si ningún otro anuncio lo referencia.
 */
function limpiarImagenPublicidadSiHuerfana(PDO $pdo, string $rutaRelativa, int $excluirId = 0): void
{
    $ruta = trim($rutaRelativa);
    if ($ruta === '' || strpos($ruta, 'uploads/publicidad/') !== 0 || strpos($ruta, '..') !== false) {
        return;
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM anuncios WHERE imagen = ? AND id <> ?');
    $stmt->execute([$ruta, $excluirId]);
    if ((int) $stmt->fetchColumn() > 0) {
        return;
    }

    $dirPermitido = realpath(__DIR__ . '/../uploads/publicidad');
    $archivoReal = realpath(__DIR__ . '/../' . $ruta);
    if (
        $dirPermitido !== false
        && $archivoReal !== false
        && strpos($archivoReal, $dirPermitido . DIRECTORY_SEPARATOR) === 0
        && is_file($archivoReal)
    ) {
        @unlink($archivoReal);
    }
}

function normalizarFechaProgramacion(?string $valor): array
{
    $texto = trim((string) $valor);
    if ($texto === '') {
        return ['ok' => true, 'valor' => null];
    }

    $textoNormalizado = str_replace('T', ' ', $texto);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $textoNormalizado)) {
        $textoNormalizado .= ':00';
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $textoNormalizado);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $textoNormalizado) {
        return ['ok' => false, 'valor' => null];
    }

    return ['ok' => true, 'valor' => $dt->format('Y-m-d H:i:s')];
}

function validarDatosAnuncio(): array
{
    $titulo = trim((string) ($_POST['titulo'] ?? ''));
    $descripcion = trim((string) ($_POST['descripcion'] ?? ''));
    $enlace = trim((string) ($_POST['enlace'] ?? ''));
    $textoBoton = trim((string) ($_POST['texto_boton'] ?? ''));
    $textoAlt = trim((string) ($_POST['texto_alt'] ?? ''));
    $encuadre = trim((string) ($_POST['encuadre'] ?? 'cover'));
    $visible = isset($_POST['visible']) && (string) $_POST['visible'] === '0' ? 0 : 1;
    $ordenRaw = trim((string) ($_POST['orden'] ?? '0'));

    if ($titulo === '' || mb_strlen($titulo) > 120) {
        return ['ok' => false, 'mensaje' => 'El título del anuncio es obligatorio (máximo 120 caracteres).'];
    }

    if (mb_strlen($descripcion) > 255) {
        return ['ok' => false, 'mensaje' => 'La descripción no debe superar los 255 caracteres.'];
    }

    if ($enlace === '' || mb_strlen($enlace) > 500 || !validarEnlaceHttps($enlace)) {
        return ['ok' => false, 'mensaje' => 'Ingresa una URL de destino HTTP o HTTPS válida.'];
    }

    if ($textoBoton === '') {
        $textoBoton = 'Visitar sitio';
    }
    if (mb_strlen($textoBoton) > 60) {
        return ['ok' => false, 'mensaje' => 'El texto del botón no debe superar los 60 caracteres.'];
    }

    if (mb_strlen($textoAlt) > 160) {
        return ['ok' => false, 'mensaje' => 'El texto alternativo no debe superar los 160 caracteres.'];
    }

    if (!in_array($encuadre, ['cover', 'contain', 'center'], true)) {
        $encuadre = 'cover';
    }

    if ($ordenRaw !== '' && !preg_match('/^-?\d+$/', $ordenRaw)) {
        return ['ok' => false, 'mensaje' => 'El orden de aparición debe ser un número entero.'];
    }
    $orden = max(-9999, min(9999, (int) $ordenRaw));

    $inicioRes = normalizarFechaProgramacion($_POST['fecha_inicio'] ?? '');
    if (!$inicioRes['ok']) {
        return ['ok' => false, 'mensaje' => 'La fecha de inicio no tiene un formato válido.'];
    }

    $finRes = normalizarFechaProgramacion($_POST['fecha_fin'] ?? '');
    if (!$finRes['ok']) {
        return ['ok' => false, 'mensaje' => 'La fecha de finalización no tiene un formato válido.'];
    }

    if ($inicioRes['valor'] !== null && $finRes['valor'] !== null && $finRes['valor'] < $inicioRes['valor']) {
        return ['ok' => false, 'mensaje' => 'La fecha de finalización debe ser posterior o igual a la fecha de inicio.'];
    }

    return [
        'ok'    => true,
        'datos' => [
            'titulo'       => $titulo,
            'descripcion'  => $descripcion !== '' ? $descripcion : null,
            'enlace'       => $enlace,
            'texto_boton'  => $textoBoton,
            'texto_alt'    => $textoAlt !== '' ? $textoAlt : null,
            'encuadre'     => $encuadre,
            'fecha_inicio' => $inicioRes['valor'],
            'fecha_fin'    => $finRes['valor'],
            'orden'        => $orden,
            'visible'      => $visible,
        ],
    ];
}

function validarEnlaceHttps(string $url): bool
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $partes = parse_url($url);
    if (!is_array($partes)) {
        return false;
    }

    $esquema = strtolower($partes['scheme'] ?? '');
    $host = trim((string) ($partes['host'] ?? ''));

    return ($esquema === 'https' || $esquema === 'http') && $host !== '';
}

/**
 * Valida, redimensiona y convierte a WebP cuando GD + imagewebp() están disponibles;
 * conserva el formato original validado si GD no está habilitado en el servidor.
 */
function procesarImagenPublicidad(array $archivo): array
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'mensaje' => 'Error al subir la imagen publicitaria.'];
    }

    if (($archivo['size'] ?? 0) <= 0 || $archivo['size'] > PUBLICIDAD_TAMANO_MAX_BYTES) {
        $mb = (int) (PUBLICIDAD_TAMANO_MAX_BYTES / (1024 * 1024));
        return ['ok' => false, 'mensaje' => "La imagen no debe superar los {$mb} MB."];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, $archivo['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $extensionesPermitidas = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensionesPermitidas[$mime])) {
        return ['ok' => false, 'mensaje' => 'Solo se admiten imágenes JPG, PNG o WEBP.'];
    }

    $infoImg = @getimagesize($archivo['tmp_name']);
    if ($infoImg === false || empty($infoImg[0]) || empty($infoImg[1])) {
        return ['ok' => false, 'mensaje' => 'El archivo no contiene una imagen válida.'];
    }

    $directorioDestino = __DIR__ . '/../uploads/publicidad';
    if (!is_dir($directorioDestino)) {
        mkdir($directorioDestino, 0755, true);
    }

    // Optimización automática a WebP con redimensionamiento si GD está disponible
    if (extension_loaded('gd') && function_exists('imagewebp')) {
        $resultadoGd = optimizarImagenConGd($archivo['tmp_name'], $mime, (int) $infoImg[0], (int) $infoImg[1], $directorioDestino);
        if ($resultadoGd['ok']) {
            return $resultadoGd;
        }
    }

    // Respaldo seguro manteniendo el formato original validado
    $nombreSeguro = bin2hex(random_bytes(16)) . '.' . $extensionesPermitidas[$mime];
    $rutaDestino = $directorioDestino . '/' . $nombreSeguro;

    if (!move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
        return ['ok' => false, 'mensaje' => 'No se pudo guardar la imagen publicitaria.'];
    }

    return [
        'ok'              => true,
        'optimizada_webp' => false,
        'ruta'            => 'uploads/publicidad/' . $nombreSeguro,
    ];
}

function optimizarImagenConGd(string $tmpPath, string $mime, int $ancho, int $alto, string $directorioDestino): array
{
    $origen = null;
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $origen = @imagecreatefromjpeg($tmpPath);
    } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
        $origen = @imagecreatefrompng($tmpPath);
    } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
        $origen = @imagecreatefromwebp($tmpPath);
    }

    if (!$origen) {
        return ['ok' => false];
    }

    $escala = min(
        1.0,
        PUBLICIDAD_MAX_ANCHO / max(1, $ancho),
        PUBLICIDAD_MAX_ALTO / max(1, $alto)
    );
    $nuevoAncho = max(1, (int) round($ancho * $escala));
    $nuevoAlto = max(1, (int) round($alto * $escala));

    $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
    imagealphablending($lienzo, false);
    imagesavealpha($lienzo, true);
    $transparente = imagecolorallocatealpha($lienzo, 0, 0, 0, 127);
    imagefilledrectangle($lienzo, 0, 0, $nuevoAncho, $nuevoAlto, $transparente);
    imagecopyresampled($lienzo, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

    $nombreWebp = bin2hex(random_bytes(16)) . '.webp';
    $rutaDestino = $directorioDestino . '/' . $nombreWebp;
    $guardado = @imagewebp($lienzo, $rutaDestino, 84);

    imagedestroy($origen);
    imagedestroy($lienzo);

    if (!$guardado || !is_file($rutaDestino)) {
        return ['ok' => false];
    }

    return [
        'ok'              => true,
        'optimizada_webp' => true,
        'ruta'            => 'uploads/publicidad/' . $nombreWebp,
    ];
}
