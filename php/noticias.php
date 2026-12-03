<?php
/**
 * Endpoint de noticias para el portal público y el panel administrativo.
 * Todas las respuestas se devuelven en formato JSON.
 */

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/seguridad.php';

header('Content-Type: application/json; charset=utf-8');

if (!$conexionActiva || !$pdo) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'mensaje' => 'Base de datos no disponible.']);
    exit;
}

iniciarSesionSegura();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $modo = $_GET['modo'] ?? 'publico';

    if ($modo === 'publico') {
        responderPortadaPublica($pdo);
    } elseif ($modo === 'listado') {
        responderListadoPublico($pdo);
    } elseif ($modo === 'archivo') {
        responderArchivoHistorico($pdo);
    } elseif ($modo === 'detalle') {
        responderDetalleNoticia($pdo);
    } elseif ($modo === 'admin_lista') {
        responderListaAdmin($pdo);
    } elseif ($modo === 'admin_obtener') {
        responderNoticiaAdmin($pdo);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Modo de consulta no válido.']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accionPost = trim($_POST['accion'] ?? '');
    if (in_array($accionPost, ['retirar_publicacion', 'restaurar_publicacion'], true)) {
        cambiarEstadoPublicacion($pdo, $accionPost);
    } else {
        guardarNoticia($pdo);
    }
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'mensaje' => 'Método no permitido.']);

/**
 * Devuelve las noticias publicadas para la portada index.html.
 */
function responderPortadaPublica(PDO $pdo): void
{
    $sqlBase = "SELECT n.id, n.titulo, n.resumen, n.imagen, n.es_destacada, n.es_ultima_hora,
                       n.fecha_publicacion, c.nombre AS categoria, c.identificador AS categoria_slug,
                       u.nombre AS autor
                FROM noticias n
                INNER JOIN categorias c ON c.id = n.categoria_id
                INNER JOIN usuarios u ON u.id = n.autor_id
                WHERE n.estado = 'publicada'";

    $principal = $pdo->query(
        $sqlBase . ' ORDER BY n.es_destacada DESC, n.fecha_publicacion DESC, n.id DESC LIMIT 1'
    )->fetch();

    $idPrincipal = $principal ? (int) $principal['id'] : 0;

    $destacadas = $pdo->query(
        $sqlBase . ' AND n.es_destacada = 1 AND n.id <> ' . $idPrincipal . ' ORDER BY n.fecha_publicacion DESC, n.id DESC LIMIT 3'
    )->fetchAll();

    $ultimasHora = $pdo->query(
        $sqlBase . ' AND n.es_ultima_hora = 1 ORDER BY n.fecha_publicacion DESC, n.id DESC LIMIT 5'
    )->fetchAll();

    $ultimas = $pdo->query(
        $sqlBase . ' ORDER BY n.fecha_publicacion DESC, n.id DESC LIMIT 6'
    )->fetchAll();

    $porCategoria = $pdo->query(
        $sqlBase . ' ORDER BY n.fecha_publicacion DESC, n.id DESC LIMIT 30'
    )->fetchAll();

    echo json_encode([
        'ok'            => true,
        'principal'     => $principal ?: null,
        'destacadas'    => $destacadas,
        'ultimas_hora'  => $ultimasHora,
        'ultimas'       => $ultimas,
        'por_categoria' => $porCategoria,
    ]);
}

/**
 * Devuelve el listado público de noticias publicadas con filtros opcionales.
 */
function responderListadoPublico(PDO $pdo): void
{
    $busqueda = trim($_GET['q'] ?? '');
    $categoria = trim($_GET['categoria'] ?? '');
    $etiqueta = trim($_GET['etiqueta'] ?? '');

    $sql = "SELECT n.id, n.titulo, n.resumen, n.imagen, n.es_destacada, n.es_ultima_hora,
                   n.fecha_publicacion, c.nombre AS categoria, c.identificador AS categoria_slug,
                   u.nombre AS autor
            FROM noticias n
            INNER JOIN categorias c ON c.id = n.categoria_id
            INNER JOIN usuarios u ON u.id = n.autor_id
            WHERE n.estado = 'publicada'";

    $parametros = [];

    if ($busqueda !== '') {
        $sql .= ' AND (n.titulo LIKE ? OR n.resumen LIKE ?)';
        $like = '%' . $busqueda . '%';
        $parametros[] = $like;
        $parametros[] = $like;
    }

    if ($categoria !== '') {
        $sql .= ' AND (c.identificador = ? OR c.nombre = ?)';
        $parametros[] = $categoria;
        $parametros[] = $categoria;
    }

    if ($etiqueta !== '') {
        $sql .= ' AND EXISTS (
            SELECT 1
            FROM noticias_etiquetas ne
            INNER JOIN etiquetas e ON e.id = ne.etiqueta_id
            WHERE ne.noticia_id = n.id AND e.identificador = ?
        )';
        $parametros[] = $etiqueta;
    }

    $sql .= ' ORDER BY n.fecha_publicacion DESC, n.id DESC';

    $consulta = $pdo->prepare($sql);
    $consulta->execute($parametros);

    echo json_encode([
        'ok'       => true,
        'noticias' => $consulta->fetchAll(),
    ]);
}

/**
 * Devuelve el archivo histórico paginado de noticias publicadas con filtros opcionales.
 */
function responderArchivoHistorico(PDO $pdo): void
{
    $anioTexto = trim($_GET['anio'] ?? '');
    $mesTexto = trim($_GET['mes'] ?? '');
    $categoria = trim($_GET['categoria'] ?? '');
    $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
    $porPagina = 10;

    $anio = 0;
    if ($anioTexto !== '') {
        $anio = (int) $anioTexto;
        if ($anio < 1970 || $anio > 2100) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'mensaje' => 'Año no válido.']);
            return;
        }
    }

    $mes = 0;
    if ($mesTexto !== '') {
        $mes = (int) $mesTexto;
        if ($mes < 1 || $mes > 12) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'mensaje' => 'Mes no válido.']);
            return;
        }
    }

    $condiciones = ["n.estado = 'publicada'", 'n.fecha_publicacion IS NOT NULL'];
    $parametros = [];

    if ($anio > 0 && $mes > 0) {
        $inicio = sprintf('%04d-%02d-01 00:00:00', $anio, $mes);
        $fin = (new DateTimeImmutable($inicio))->modify('+1 month')->format('Y-m-d H:i:s');
        $condiciones[] = 'n.fecha_publicacion >= ? AND n.fecha_publicacion < ?';
        $parametros[] = $inicio;
        $parametros[] = $fin;
    } elseif ($anio > 0) {
        $inicio = sprintf('%04d-01-01 00:00:00', $anio);
        $fin = sprintf('%04d-01-01 00:00:00', $anio + 1);
        $condiciones[] = 'n.fecha_publicacion >= ? AND n.fecha_publicacion < ?';
        $parametros[] = $inicio;
        $parametros[] = $fin;
    } elseif ($mes > 0) {
        $condiciones[] = 'MONTH(n.fecha_publicacion) = ?';
        $parametros[] = $mes;
    }

    if ($categoria !== '') {
        $condiciones[] = 'c.identificador = ?';
        $parametros[] = $categoria;
    }

    $whereSql = implode(' AND ', $condiciones);

    $stmtTotal = $pdo->prepare(
        "SELECT COUNT(*)
         FROM noticias n
         INNER JOIN categorias c ON c.id = n.categoria_id
         WHERE {$whereSql}"
    );
    $stmtTotal->execute($parametros);
    $total = (int) $stmtTotal->fetchColumn();

    $totalPaginas = $total > 0 ? (int) ceil($total / $porPagina) : 0;
    if ($totalPaginas > 0 && $pagina > $totalPaginas) {
        $pagina = $totalPaginas;
    }
    $offset = ($pagina - 1) * $porPagina;

    $stmtLista = $pdo->prepare(
        "SELECT n.id, n.titulo, n.resumen, n.imagen, n.fecha_publicacion,
                c.nombre AS categoria, c.identificador AS categoria_slug, u.nombre AS autor
         FROM noticias n
         INNER JOIN categorias c ON c.id = n.categoria_id
         INNER JOIN usuarios u ON u.id = n.autor_id
         WHERE {$whereSql}
         ORDER BY n.fecha_publicacion DESC, n.id DESC
         LIMIT ? OFFSET ?"
    );

    $indice = 1;
    foreach ($parametros as $valor) {
        $stmtLista->bindValue($indice, $valor);
        $indice++;
    }
    $stmtLista->bindValue($indice, $porPagina, PDO::PARAM_INT);
    $stmtLista->bindValue($indice + 1, $offset, PDO::PARAM_INT);
    $stmtLista->execute();

    $anios = $pdo->query(
        "SELECT DISTINCT YEAR(fecha_publicacion) AS anio
         FROM noticias
         WHERE estado = 'publicada' AND fecha_publicacion IS NOT NULL
         ORDER BY anio DESC"
    )->fetchAll(PDO::FETCH_COLUMN);

    echo json_encode([
        'ok'                => true,
        'noticias'          => $stmtLista->fetchAll(),
        'total'             => $total,
        'pagina'            => $pagina,
        'por_pagina'        => $porPagina,
        'total_paginas'     => $totalPaginas,
        'anios_disponibles' => array_map('intval', $anios),
    ]);
}

/**
 * Devuelve el detalle de una noticia publicada (o vista previa si el usuario está autorizado).
 */
function responderDetalleNoticia(PDO $pdo): void
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Identificador de noticia no válido.']);
        return;
    }

    $consulta = $pdo->prepare(
        "SELECT n.id, n.titulo, n.resumen, n.contenido, n.imagen, n.estado, n.autor_id,
                n.es_destacada, n.es_ultima_hora, n.fecha_publicacion, n.fecha_creacion,
                c.nombre AS categoria, u.nombre AS autor
         FROM noticias n
         INNER JOIN categorias c ON c.id = n.categoria_id
         INNER JOIN usuarios u ON u.id = n.autor_id
         WHERE n.id = ?
         LIMIT 1"
    );
    $consulta->execute([$id]);
    $noticia = $consulta->fetch();

    if (!$noticia) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Noticia no encontrada.']);
        return;
    }

    if ($noticia['estado'] !== 'publicada') {
        $usuario = obtenerUsuarioActual();
        $esAutor = $usuario !== null && (int) $noticia['autor_id'] === (int) $usuario['id'];
        $puedeVerBorrador = $usuario !== null && (
            ($esAutor && tienePermiso('consultar_noticias_propias')) ||
            (!$esAutor && tienePermiso('consultar_noticias_ajenas'))
        );

        if (!$puedeVerBorrador) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'mensaje' => 'Noticia no disponible.']);
            return;
        }
    }

    $stmtEtiquetas = $pdo->prepare(
        'SELECT e.id, e.nombre
         FROM etiquetas e
         INNER JOIN noticias_etiquetas ne ON ne.etiqueta_id = e.id
         WHERE ne.noticia_id = ?
         ORDER BY e.nombre ASC'
    );
    $stmtEtiquetas->execute([$id]);
    $noticia['etiquetas'] = $stmtEtiquetas->fetchAll();

    echo json_encode([
        'ok'      => true,
        'noticia' => $noticia,
    ]);
}

function escaparLikeSql(string $texto): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
}

/**
 * Devuelve el listado administrativo paginado y filtrado de noticias según permisos.
 */
function responderListaAdmin(PDO $pdo): void
{
    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador', 'editor', 'redactor'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'No autorizado.']);
        return;
    }

    $usuario = obtenerUsuarioActual();
    $puedeVerPropias = tienePermiso('consultar_noticias_propias');
    $puedeVerAjenas = tienePermiso('consultar_noticias_ajenas');

    if (!$puedeVerPropias && !$puedeVerAjenas) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'No tienes permiso para consultar noticias.']);
        return;
    }

    $busqueda = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 200);
    $autor = mb_substr(trim((string) ($_GET['autor'] ?? '')), 0, 120);
    $estado = trim((string) ($_GET['estado'] ?? ''));
    $categoriaId = (int) ($_GET['categoria_id'] ?? 0);

    $estadosValidos = ['borrador', 'pendiente_revision', 'cambios_solicitados', 'publicada', 'archivada'];
    if ($estado !== '' && !in_array($estado, $estadosValidos, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Estado de filtro no válido.']);
        return;
    }

    $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
    $porPaginaSolicitado = (int) ($_GET['por_pagina'] ?? 10);
    $porPagina = max(1, min(50, $porPaginaSolicitado > 0 ? $porPaginaSolicitado : 10));

    $alcanceCondicion = '1=1';
    $alcanceParametros = [];
    if ($puedeVerPropias && !$puedeVerAjenas) {
        $alcanceCondicion = 'n.autor_id = ?';
        $alcanceParametros[] = (int) $usuario['id'];
    } elseif (!$puedeVerPropias && $puedeVerAjenas) {
        $alcanceCondicion = 'n.autor_id <> ?';
        $alcanceParametros[] = (int) $usuario['id'];
    }

    // Contadores globales reales según alcance de permisos (sin mezclar con filtros)
    $contadores = [
        'total'               => 0,
        'publicada'           => 0,
        'borrador'            => 0,
        'pendiente_revision'  => 0,
        'cambios_solicitados' => 0,
        'archivada'           => 0,
    ];
    $stmtContadores = $pdo->prepare(
        "SELECT n.estado, COUNT(*) AS cantidad
         FROM noticias n
         WHERE {$alcanceCondicion}
         GROUP BY n.estado"
    );
    $stmtContadores->execute($alcanceParametros);
    foreach ($stmtContadores->fetchAll() as $filaEstado) {
        $claveEstado = (string) ($filaEstado['estado'] ?? '');
        $cantidad = (int) ($filaEstado['cantidad'] ?? 0);
        if (array_key_exists($claveEstado, $contadores)) {
            $contadores[$claveEstado] = $cantidad;
        }
        $contadores['total'] += $cantidad;
    }

    // Condiciones combinadas: alcance primero + título + autor + estado
    $condiciones = [$alcanceCondicion];
    $parametros = $alcanceParametros;

    if ($busqueda !== '') {
        $condiciones[] = 'n.titulo LIKE ?';
        $parametros[] = '%' . escaparLikeSql($busqueda) . '%';
    }

    if ($autor !== '') {
        $condiciones[] = 'u.nombre LIKE ?';
        $parametros[] = '%' . escaparLikeSql($autor) . '%';
    }

    if ($estado !== '') {
        $condiciones[] = 'n.estado = ?';
        $parametros[] = $estado;
    }

    if ($categoriaId > 0) {
        $condiciones[] = 'n.categoria_id = ?';
        $parametros[] = $categoriaId;
    }

    $whereSql = implode(' AND ', $condiciones);

    $stmtTotal = $pdo->prepare(
        "SELECT COUNT(*)
         FROM noticias n
         INNER JOIN usuarios u ON u.id = n.autor_id
         WHERE {$whereSql}"
    );
    $stmtTotal->execute($parametros);
    $totalFiltrado = (int) $stmtTotal->fetchColumn();

    $totalPaginas = $totalFiltrado > 0 ? (int) ceil($totalFiltrado / $porPagina) : 0;
    if ($totalPaginas > 0 && $pagina > $totalPaginas) {
        $pagina = $totalPaginas;
    } elseif ($totalFiltrado === 0) {
        $pagina = 1;
    }
    $offset = ($pagina - 1) * $porPagina;

    $sqlLista = "SELECT n.id, n.titulo, n.estado, n.autor_id, n.es_destacada, n.es_ultima_hora,
                        n.fecha_publicacion, n.fecha_creacion,
                        c.nombre AS categoria, u.nombre AS autor,
                        (SELECT r.observaciones
                         FROM revisiones_editoriales r
                         WHERE r.noticia_id = n.id
                           AND r.accion = 'cambios_solicitados'
                         ORDER BY r.fecha_creacion DESC, r.id DESC
                         LIMIT 1) AS ultima_observacion,
                        (SELECT a.estado
                         FROM actualizaciones_noticias a
                         WHERE a.noticia_id = n.id
                           AND a.estado IN ('borrador', 'pendiente_revision', 'cambios_solicitados')
                         ORDER BY a.id DESC
                         LIMIT 1) AS estado_actualizacion
                 FROM noticias n
                 INNER JOIN categorias c ON c.id = n.categoria_id
                 INNER JOIN usuarios u ON u.id = n.autor_id
                 WHERE {$whereSql}
                 ORDER BY n.fecha_creacion DESC, n.id DESC
                 LIMIT ? OFFSET ?";

    $consulta = $pdo->prepare($sqlLista);
    $indice = 1;
    foreach ($parametros as $valor) {
        $consulta->bindValue($indice, $valor);
        $indice++;
    }
    $consulta->bindValue($indice, $porPagina, PDO::PARAM_INT);
    $consulta->bindValue($indice + 1, $offset, PDO::PARAM_INT);
    $consulta->execute();
    $filas = $consulta->fetchAll();

    $puedePublicar = tienePermiso('publicar_noticias');
    foreach ($filas as &$fila) {
        $fila['puede_editar'] = puedeEditarNoticia($usuario, $fila);
        $fila['puede_retirar'] = $puedePublicar && $fila['estado'] === 'publicada';
        $fila['puede_restaurar'] = $puedePublicar && $fila['estado'] === 'archivada';
    }

    echo json_encode([
        'ok'            => true,
        'noticias'      => $filas,
        'total'         => $totalFiltrado,
        'pagina'        => $pagina,
        'por_pagina'    => $porPagina,
        'total_paginas' => $totalPaginas,
        'contadores'    => $contadores,
    ]);
}

/**
 * Devuelve una noticia para editarla si el usuario tiene permiso.
 */
function responderNoticiaAdmin(PDO $pdo): void
{
    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador', 'editor', 'redactor'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'No autorizado.']);
        return;
    }

    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Identificador no válido.']);
        return;
    }

    $consulta = $pdo->prepare(
        'SELECT id, titulo, resumen, contenido, categoria_id, autor_id, imagen,
                estado, es_destacada, es_ultima_hora, fecha_publicacion
         FROM noticias
         WHERE id = ?
         LIMIT 1'
    );
    $consulta->execute([$id]);
    $noticia = $consulta->fetch();

    if (!$noticia) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'mensaje' => 'Noticia no encontrada.']);
        return;
    }

    $usuario = obtenerUsuarioActual();
    if (!puedeEditarNoticia($usuario, $noticia)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'No tienes permisos para editar esta noticia.']);
        return;
    }

    $stmtEtiquetas = $pdo->prepare('SELECT etiqueta_id FROM noticias_etiquetas WHERE noticia_id = ?');
    $stmtEtiquetas->execute([$id]);
    $noticia['etiquetas_ids'] = array_map('intval', $stmtEtiquetas->fetchAll(PDO::FETCH_COLUMN));
    $noticia['actualizacion_activa'] = null;
    $noticia['version_publicada'] = null;
    $noticia['observacion_vigente'] = null;
    $propuestaActiva = null;

    if ($noticia['estado'] === 'publicada') {
        $noticia['version_publicada'] = [
            'titulo'            => $noticia['titulo'],
            'imagen'            => $noticia['imagen'],
            'fecha_publicacion' => $noticia['fecha_publicacion'],
        ];

        $stmtProp = $pdo->prepare(
            "SELECT a.id, a.titulo, a.resumen, a.contenido, a.categoria_id, a.imagen,
                    a.etiquetas_json, a.es_destacada, a.es_ultima_hora, a.estado,
                    a.observaciones, a.fecha_actualizacion, u.nombre AS editor_nombre
             FROM actualizaciones_noticias a
             LEFT JOIN usuarios u ON u.id = a.editor_id
             WHERE a.noticia_id = ?
               AND a.estado IN ('borrador', 'pendiente_revision', 'cambios_solicitados')
             ORDER BY a.id DESC
             LIMIT 1"
        );
        $stmtProp->execute([$id]);
        $propuesta = $stmtProp->fetch();

        if ($propuesta) {
            $propuestaActiva = $propuesta;
            $noticia['titulo'] = $propuesta['titulo'];
            $noticia['resumen'] = $propuesta['resumen'];
            $noticia['contenido'] = $propuesta['contenido'];
            $noticia['categoria_id'] = (int) $propuesta['categoria_id'];
            $noticia['imagen'] = $propuesta['imagen'];
            $noticia['es_destacada'] = (int) $propuesta['es_destacada'];
            $noticia['es_ultima_hora'] = (int) $propuesta['es_ultima_hora'];

            $etiquetasDecodificadas = json_decode((string) ($propuesta['etiquetas_json'] ?? '[]'), true);
            $noticia['etiquetas_ids'] = is_array($etiquetasDecodificadas)
                ? array_map('intval', $etiquetasDecodificadas)
                : [];

            $noticia['actualizacion_activa'] = [
                'id'                  => (int) $propuesta['id'],
                'estado'              => $propuesta['estado'],
                'observaciones'       => $propuesta['estado'] === 'cambios_solicitados' ? $propuesta['observaciones'] : null,
                'editor'              => $propuesta['estado'] === 'cambios_solicitados' ? $propuesta['editor_nombre'] : null,
                'fecha_actualizacion' => $propuesta['fecha_actualizacion'],
            ];
        }
    }

    $noticia['observacion_vigente'] = obtenerObservacionVigenteNoticia($pdo, $noticia, $propuestaActiva);

    echo json_encode([
        'ok'      => true,
        'noticia' => $noticia,
    ]);
}

/**
 * Devuelve únicamente la observación editorial vigente cuando existe una corrección activa sin resolver.
 * Nunca expone aprobaciones históricas como advertencias vigentes.
 */
function obtenerObservacionVigenteNoticia(PDO $pdo, array $noticia, ?array $propuesta): ?array
{
    if ($noticia['estado'] === 'publicada') {
        if (
            $propuesta
            && ($propuesta['estado'] ?? '') === 'cambios_solicitados'
            && trim((string) ($propuesta['observaciones'] ?? '')) !== ''
        ) {
            return [
                'tipo'          => 'actualizacion',
                'observaciones' => (string) $propuesta['observaciones'],
                'editor'        => $propuesta['editor_nombre'] ?? null,
                'fecha'         => $propuesta['fecha_actualizacion'] ?? null,
            ];
        }
        return null;
    }

    if ($noticia['estado'] === 'cambios_solicitados') {
        $stmtRev = $pdo->prepare(
            "SELECT r.observaciones, r.fecha_creacion, u.nombre AS editor
             FROM revisiones_editoriales r
             LEFT JOIN usuarios u ON u.id = r.editor_id
             WHERE r.noticia_id = ?
               AND r.accion = 'cambios_solicitados'
             ORDER BY r.fecha_creacion DESC, r.id DESC
             LIMIT 1"
        );
        $stmtRev->execute([(int) $noticia['id']]);
        $rev = $stmtRev->fetch();
        if ($rev && trim((string) ($rev['observaciones'] ?? '')) !== '') {
            return [
                'tipo'          => 'noticia',
                'observaciones' => (string) $rev['observaciones'],
                'editor'        => $rev['editor'] ?? null,
                'fecha'         => $rev['fecha_creacion'] ?? null,
            ];
        }
    }

    return null;
}

/**
 * Crea o actualiza una noticia o propuesta de actualización siguiendo el flujo editorial obligatorio.
 */
function guardarNoticia(PDO $pdo): void
{
    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador', 'editor', 'redactor'])) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'No autorizado.']);
        return;
    }

    if (!validarTokenCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Token CSRF inválido. Recarga la página.']);
        return;
    }

    $usuario = obtenerUsuarioActual();
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0 && !tienePermiso('crear_noticias')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Tu rol no tiene permiso para crear noticias.']);
        return;
    }

    $titulo = trim($_POST['titulo'] ?? '');
    $resumen = trim($_POST['resumen'] ?? '');
    $contenidoBruto = $_POST['contenido'] ?? '';
    $categoriaId = (int) ($_POST['categoria_id'] ?? 0);
    $accion = trim($_POST['accion'] ?? 'borrador');
    $esDestacada = !empty($_POST['es_destacada']) ? 1 : 0;
    $esUltimaHora = !empty($_POST['es_ultima_hora']) ? 1 : 0;
    $etiquetasIds = $_POST['etiquetas'] ?? [];

    // Prohibir la publicación directa desde Crear/Editar Noticias para todos los roles
    if ($accion === 'publicada') {
        http_response_code(403);
        echo json_encode([
            'ok'      => false,
            'mensaje' => 'La publicación directa está deshabilitada. Envía la noticia o actualización a Revisión Editorial.',
        ]);
        return;
    }

    $accionesValidas = [
        'borrador',
        'guardar_correcciones',
        'pendiente_revision',
        'borrador_actualizacion',
        'enviar_actualizacion',
    ];
    if (!in_array($accion, $accionesValidas, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Acción editorial no válida.']);
        return;
    }

    $requiereEnvioRevision = in_array($accion, ['pendiente_revision', 'enviar_actualizacion'], true);
    if ($requiereEnvioRevision && !tienePermiso('enviar_revision')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Tu rol no tiene autorización para enviar noticias a revisión.']);
        return;
    }

    if ($titulo === '' || mb_strlen($titulo) > 200) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'El título es obligatorio (máximo 200 caracteres).']);
        return;
    }

    $contenidoLimpio = sanitizarHtmlEditorial($contenidoBruto);
    if (trim(strip_tags($contenidoLimpio)) === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'El contenido de la noticia es obligatorio.']);
        return;
    }

    // Validar que la categoría exista
    $stmtCat = $pdo->prepare('SELECT id FROM categorias WHERE id = ? LIMIT 1');
    $stmtCat->execute([$categoriaId]);
    if (!$stmtCat->fetch()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Selecciona una categoría válida.']);
        return;
    }

    // Solo los roles autorizados pueden marcar destacada o última hora
    if (!tienePermiso('publicar_noticias')) {
        $esDestacada = 0;
        $esUltimaHora = 0;
    }

    $noticiaExistente = null;
    if ($id > 0) {
        $stmtNoticia = $pdo->prepare('SELECT * FROM noticias WHERE id = ? LIMIT 1');
        $stmtNoticia->execute([$id]);
        $noticiaExistente = $stmtNoticia->fetch();

        if (!$noticiaExistente) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'mensaje' => 'La noticia solicitada no existe.']);
            return;
        }

        if (!puedeEditarNoticia($usuario, $noticiaExistente)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'mensaje' => 'No tienes permisos para editar esta noticia.']);
            return;
        }

        if ($noticiaExistente['estado'] === 'archivada') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'mensaje' => 'Esta noticia está archivada. Restáurala antes de editarla o proponer cambios.']);
            return;
        }
    } elseif (in_array($accion, ['borrador_actualizacion', 'enviar_actualizacion'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Las acciones de actualización solo aplican a noticias ya publicadas.']);
        return;
    }

    // Subir nueva imagen si se adjuntó; no sobrescribe la imagen publicada vigente
    $nuevaRutaSubida = null;
    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
        $resultadoImagen = procesarImagenPortada($_FILES['imagen']);
        if (!$resultadoImagen['ok']) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'mensaje' => $resultadoImagen['mensaje']]);
            return;
        }
        $nuevaRutaSubida = $resultadoImagen['ruta'];
    }

    $etiquetasLimpias = filtrarEtiquetasExistentes($pdo, is_array($etiquetasIds) ? $etiquetasIds : []);
    $imagenReemplazadaLimpiar = null;

    try {
        $pdo->beginTransaction();

        if ($id > 0) {
            $stmtLock = $pdo->prepare('SELECT * FROM noticias WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmtLock->execute([$id]);
            $noticiaExistente = $stmtLock->fetch();
            if (!$noticiaExistente) {
                $pdo->rollBack();
                limpiarArchivoPortadaNoUsado($pdo, $nuevaRutaSubida);
                http_response_code(404);
                echo json_encode(['ok' => false, 'mensaje' => 'La noticia solicitada no existe.']);
                return;
            }
        }

        // CASO A: NOTICIA PUBLICADA -> Guardar o enviar propuesta de actualización sin tocar la versión pública
        if ($noticiaExistente && $noticiaExistente['estado'] === 'publicada') {
            $stmtPropLock = $pdo->prepare(
                "SELECT *
                 FROM actualizaciones_noticias
                 WHERE noticia_id = ?
                   AND estado IN ('borrador', 'pendiente_revision', 'cambios_solicitados')
                 ORDER BY id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmtPropLock->execute([$id]);
            $propuesta = $stmtPropLock->fetch();

            if ($propuesta && $propuesta['estado'] === 'pendiente_revision') {
                $pdo->rollBack();
                limpiarArchivoPortadaNoUsado($pdo, $nuevaRutaSubida);
                http_response_code(409);
                echo json_encode([
                    'ok'      => false,
                    'mensaje' => 'Esta noticia ya tiene una actualización pendiente en Revisión Editorial. Espera su evaluación antes de enviar otra.',
                ]);
                return;
            }

            if ($accion === 'enviar_actualizacion' || $accion === 'pendiente_revision') {
                $estadoPropuesta = 'pendiente_revision';
            } elseif ($accion === 'guardar_correcciones' && $propuesta && $propuesta['estado'] === 'cambios_solicitados') {
                $estadoPropuesta = 'cambios_solicitados';
            } else {
                $estadoPropuesta = 'borrador';
            }

            $rutaImagenPropuesta = $propuesta ? $propuesta['imagen'] : $noticiaExistente['imagen'];
            if ($nuevaRutaSubida !== null) {
                if ($propuesta && !empty($propuesta['imagen']) && $propuesta['imagen'] !== $noticiaExistente['imagen']) {
                    $imagenReemplazadaLimpiar = $propuesta['imagen'];
                }
                $rutaImagenPropuesta = $nuevaRutaSubida;
            }

            $etiquetasJson = json_encode($etiquetasLimpias);
            $resumenLimpio = $resumen !== '' ? $resumen : null;

            if ($propuesta) {
                if ($estadoPropuesta === 'pendiente_revision') {
                    // Al reenviar a revisión inicia un nuevo ciclo pendiente; el historial previo queda intacto en revisiones_editoriales
                    $stmtUpdProp = $pdo->prepare(
                        'UPDATE actualizaciones_noticias
                         SET autor_id = ?, titulo = ?, resumen = ?, contenido = ?, categoria_id = ?,
                             imagen = ?, etiquetas_json = ?, es_destacada = ?, es_ultima_hora = ?, estado = ?,
                             observaciones = NULL, editor_id = NULL, fecha_revision = NULL
                         WHERE id = ?'
                    );
                } else {
                    $stmtUpdProp = $pdo->prepare(
                        'UPDATE actualizaciones_noticias
                         SET autor_id = ?, titulo = ?, resumen = ?, contenido = ?, categoria_id = ?,
                             imagen = ?, etiquetas_json = ?, es_destacada = ?, es_ultima_hora = ?, estado = ?
                         WHERE id = ?'
                    );
                }
                $stmtUpdProp->execute([
                    $usuario['id'],
                    $titulo,
                    $resumenLimpio,
                    $contenidoLimpio,
                    $categoriaId,
                    $rutaImagenPropuesta,
                    $etiquetasJson,
                    $esDestacada,
                    $esUltimaHora,
                    $estadoPropuesta,
                    $propuesta['id'],
                ]);
                $actualizacionId = (int) $propuesta['id'];
            } else {
                $stmtInsProp = $pdo->prepare(
                    'INSERT INTO actualizaciones_noticias
                     (noticia_id, autor_id, titulo, resumen, contenido, categoria_id, imagen,
                      etiquetas_json, es_destacada, es_ultima_hora, estado)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmtInsProp->execute([
                    $id,
                    $usuario['id'],
                    $titulo,
                    $resumenLimpio,
                    $contenidoLimpio,
                    $categoriaId,
                    $rutaImagenPropuesta,
                    $etiquetasJson,
                    $esDestacada,
                    $esUltimaHora,
                    $estadoPropuesta,
                ]);
                $actualizacionId = (int) $pdo->lastInsertId();
            }

            $pdo->commit();
            if ($imagenReemplazadaLimpiar !== null) {
                limpiarArchivoPortadaNoUsado($pdo, $imagenReemplazadaLimpiar);
            }

            $mensaje = $estadoPropuesta === 'pendiente_revision'
                ? 'Actualización enviada a Revisión Editorial. La versión publicada vigente sigue visible en el portal hasta su aprobación.'
                : ($estadoPropuesta === 'cambios_solicitados'
                    ? 'Correcciones de actualización guardadas. Reenvíala a revisión cuando esté lista.'
                    : 'Borrador de actualización guardado. La versión publicada en el portal permanece sin cambios.');

            $obsVigente = null;
            if ($estadoPropuesta === 'cambios_solicitados' && $propuesta && trim((string) ($propuesta['observaciones'] ?? '')) !== '') {
                $obsVigente = obtenerObservacionVigenteNoticia(
                    $pdo,
                    ['id' => $id, 'estado' => 'publicada'],
                    array_merge($propuesta, ['estado' => 'cambios_solicitados'])
                );
            }

            echo json_encode([
                'ok'                   => true,
                'id'                   => $id,
                'actualizacion_id'     => $actualizacionId,
                'estado'               => 'publicada',
                'estado_actualizacion' => $estadoPropuesta,
                'observacion_vigente'  => $obsVigente,
                'mensaje'              => $mensaje,
            ]);
            return;
        }

        // CASO B: NOTICIA NUEVA O AÚN NO PUBLICADA (borrador / cambios_solicitados / pendiente_revision)
        if ($noticiaExistente && $noticiaExistente['estado'] === 'pendiente_revision' && $requiereEnvioRevision) {
            $pdo->rollBack();
            limpiarArchivoPortadaNoUsado($pdo, $nuevaRutaSubida);
            http_response_code(409);
            echo json_encode([
                'ok'      => false,
                'mensaje' => 'Esta noticia ya está en Revisión Editorial pendiente de aprobación.',
            ]);
            return;
        }

        if ($requiereEnvioRevision) {
            $estadoFinal = 'pendiente_revision';
        } elseif ($accion === 'guardar_correcciones' && $noticiaExistente && $noticiaExistente['estado'] === 'cambios_solicitados') {
            $estadoFinal = 'cambios_solicitados';
        } else {
            $estadoFinal = 'borrador';
        }

        $rutaImagen = $noticiaExistente ? $noticiaExistente['imagen'] : null;
        if ($nuevaRutaSubida !== null) {
            if ($noticiaExistente && !empty($noticiaExistente['imagen'])) {
                $imagenReemplazadaLimpiar = $noticiaExistente['imagen'];
            }
            $rutaImagen = $nuevaRutaSubida;
        }

        if ($id === 0) {
            $identificador = generarIdentificadorUnico($pdo, $titulo);
            $stmtInsert = $pdo->prepare(
                'INSERT INTO noticias
                 (titulo, identificador, resumen, contenido, categoria_id, autor_id, imagen,
                  estado, es_destacada, es_ultima_hora, fecha_publicacion)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)'
            );
            $stmtInsert->execute([
                $titulo,
                $identificador,
                $resumen !== '' ? $resumen : null,
                $contenidoLimpio,
                $categoriaId,
                $usuario['id'],
                $rutaImagen,
                $estadoFinal,
                $esDestacada,
                $esUltimaHora,
            ]);
            $id = (int) $pdo->lastInsertId();
        } else {
            $stmtUpdate = $pdo->prepare(
                'UPDATE noticias
                 SET titulo = ?, resumen = ?, contenido = ?, categoria_id = ?, imagen = ?,
                     estado = ?, es_destacada = ?, es_ultima_hora = ?
                 WHERE id = ?'
            );
            $stmtUpdate->execute([
                $titulo,
                $resumen !== '' ? $resumen : null,
                $contenidoLimpio,
                $categoriaId,
                $rutaImagen,
                $estadoFinal,
                $esDestacada,
                $esUltimaHora,
                $id,
            ]);
        }

        guardarEtiquetasNoticia($pdo, $id, $etiquetasLimpias);
        $pdo->commit();
        if ($imagenReemplazadaLimpiar !== null) {
            limpiarArchivoPortadaNoUsado($pdo, $imagenReemplazadaLimpiar);
        }

        $mensaje = $estadoFinal === 'pendiente_revision'
            ? 'Noticia enviada a Revisión Editorial correctamente.'
            : ($estadoFinal === 'cambios_solicitados'
                ? 'Correcciones guardadas. Reenvía la noticia a revisión cuando esté lista.'
                : 'Borrador guardado correctamente.');

        $obsVigenteB = $estadoFinal === 'cambios_solicitados'
            ? obtenerObservacionVigenteNoticia($pdo, ['id' => $id, 'estado' => $estadoFinal], null)
            : null;

        echo json_encode([
            'ok'                  => true,
            'id'                  => $id,
            'estado'              => $estadoFinal,
            'observacion_vigente' => $obsVigenteB,
            'mensaje'             => $mensaje,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        limpiarArchivoPortadaNoUsado($pdo, $nuevaRutaSubida);
        error_log('NewsCMS - Error al guardar noticia: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo guardar la noticia.']);
    }
}

/**
 * Verifica en el servidor si un usuario puede editar una noticia.
 */
function puedeEditarNoticia(array $usuario, array $noticia): bool
{
    $esAutor = (int) $noticia['autor_id'] === (int) $usuario['id'];

    if ($esAutor) {
        if (!tienePermiso('editar_noticias_propias')) {
            return false;
        }

        // Sin permiso de publicación directa, solo se editan borradores o artículos con correcciones.
        if (!tienePermiso('publicar_noticias')) {
            return in_array($noticia['estado'], ['borrador', 'cambios_solicitados'], true);
        }

        return true;
    }

    return tienePermiso('editar_noticias_ajenas');
}

/**
 * Retira una noticia publicada (estado archivada) o restaura una archivada (estado publicada).
 */
function cambiarEstadoPublicacion(PDO $pdo, string $accion): void
{
    if (!estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'No autenticado.']);
        return;
    }

    if (!tieneRol(['administrador', 'editor', 'redactor']) || !tienePermiso('publicar_noticias')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Tu rol no tiene permiso para retirar o restaurar publicaciones.']);
        return;
    }

    if (!validarTokenCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Token CSRF inválido. Recarga la página.']);
        return;
    }

    $id = (int) ($_POST['id'] ?? $_POST['noticia_id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'mensaje' => 'Identificador de noticia no válido.']);
        return;
    }

    $usuario = obtenerUsuarioActual();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT id, autor_id, estado, fecha_publicacion
             FROM noticias
             WHERE id = ?
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([$id]);
        $noticia = $stmt->fetch();

        if (!$noticia) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['ok' => false, 'mensaje' => 'Noticia no encontrada.']);
            return;
        }

        $esAutor = (int) $noticia['autor_id'] === (int) $usuario['id'];
        if (!$esAutor && !tienePermiso('consultar_noticias_ajenas') && !tienePermiso('editar_noticias_ajenas')) {
            $pdo->rollBack();
            http_response_code(403);
            echo json_encode(['ok' => false, 'mensaje' => 'No tienes autorización sobre esta noticia.']);
            return;
        }

        if ($accion === 'retirar_publicacion') {
            if ($noticia['estado'] !== 'publicada') {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(['ok' => false, 'mensaje' => 'Solo se pueden retirar noticias que estén actualmente publicadas.']);
                return;
            }

            $upd = $pdo->prepare("UPDATE noticias SET estado = 'archivada' WHERE id = ? AND estado = 'publicada'");
            $upd->execute([$id]);

            if ($upd->rowCount() !== 1) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(['ok' => false, 'mensaje' => 'El estado de la noticia cambió concurrentemente.']);
                return;
            }

            $updProp = $pdo->prepare(
                "UPDATE actualizaciones_noticias
                 SET estado = 'descartada'
                 WHERE noticia_id = ?
                   AND estado IN ('borrador', 'pendiente_revision', 'cambios_solicitados')"
            );
            $updProp->execute([$id]);

            $pdo->commit();
            echo json_encode([
                'ok'      => true,
                'mensaje' => 'Publicación retirada del portal correctamente.',
                'id'      => $id,
                'estado'  => 'archivada',
            ]);
            return;
        }

        // Acción: restaurar_publicacion
        if ($noticia['estado'] !== 'archivada') {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['ok' => false, 'mensaje' => 'Solo se pueden restaurar noticias archivadas.']);
            return;
        }

        $fechaOriginal = trim((string) ($noticia['fecha_publicacion'] ?? ''));
        $tieneFechaValida = $fechaOriginal !== ''
            && strpos($fechaOriginal, '0000-00-00') !== 0
            && strtotime($fechaOriginal) !== false;
        $fechaPublicacion = $tieneFechaValida ? $fechaOriginal : date('Y-m-d H:i:s');

        $upd = $pdo->prepare("UPDATE noticias SET estado = 'publicada', fecha_publicacion = ? WHERE id = ? AND estado = 'archivada'");
        $upd->execute([$fechaPublicacion, $id]);

        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['ok' => false, 'mensaje' => 'El estado de la noticia cambió concurrentemente.']);
            return;
        }

        $pdo->commit();
        echo json_encode([
            'ok'                => true,
            'mensaje'           => 'Publicación restaurada en el portal correctamente.',
            'id'                => $id,
            'estado'            => 'publicada',
            'fecha_publicacion' => $fechaPublicacion,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo actualizar el estado de la publicación.']);
    }
}

/**
 * Sanitiza HTML editorial conservando únicamente etiquetas y enlaces seguros.
 */
function sanitizarHtmlEditorial(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    $etiquetasPermitidas = ['p', 'br', 'strong', 'em', 'h2', 'h3', 'ul', 'ol', 'li', 'a'];
    $equivalencias = ['b' => 'strong', 'i' => 'em'];

    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $raiz = $dom->getElementsByTagName('div')->item(0);
    if (!$raiz) {
        return '';
    }

    limpiarNodoDom($dom, $raiz, $etiquetasPermitidas, $equivalencias);

    $resultado = '';
    foreach ($raiz->childNodes as $hijo) {
        $resultado .= $dom->saveHTML($hijo);
    }

    return trim($resultado);
}

/**
 * Recorre recursivamente los nodos DOM eliminando etiquetas, atributos y enlaces inseguros.
 */
function limpiarNodoDom(DOMDocument $dom, DOMNode $nodo, array $permitidas, array $equivalencias): void
{
    $hijos = [];
    foreach ($nodo->childNodes as $hijo) {
        $hijos[] = $hijo;
    }

    foreach ($hijos as $hijo) {
        if ($hijo->nodeType !== XML_ELEMENT_NODE) {
            continue;
        }

        $nombre = strtolower($hijo->nodeName);

        if (in_array($nombre, ['script', 'style', 'iframe', 'object', 'embed'], true)) {
            $nodo->removeChild($hijo);
            continue;
        }

        if (isset($equivalencias[$nombre])) {
            $nuevo = $dom->createElement($equivalencias[$nombre]);
            while ($hijo->firstChild) {
                $nuevo->appendChild($hijo->firstChild);
            }
            $nodo->replaceChild($nuevo, $hijo);
            $hijo = $nuevo;
            $nombre = $equivalencias[$nombre];
        }

        if (!in_array($nombre, $permitidas, true)) {
            limpiarNodoDom($dom, $hijo, $permitidas, $equivalencias);
            while ($hijo->firstChild) {
                $nodo->insertBefore($hijo->firstChild, $hijo);
            }
            $nodo->removeChild($hijo);
            continue;
        }

        // Eliminar todos los atributos excepto href seguro en <a>
        $hrefSeguro = null;
        if ($nombre === 'a' && $hijo->hasAttributes()) {
            $href = trim($hijo->getAttribute('href'));
            if (preg_match('/^(https?:\/\/|\/)/i', $href)) {
                $hrefSeguro = $href;
            }
        }

        while ($hijo->attributes && $hijo->attributes->length > 0) {
            $hijo->removeAttributeNode($hijo->attributes->item(0));
        }

        if ($nombre === 'a' && $hrefSeguro !== null) {
            $hijo->setAttribute('href', $hrefSeguro);
            $hijo->setAttribute('rel', 'noopener noreferrer');
        }

        limpiarNodoDom($dom, $hijo, $permitidas, $equivalencias);
    }
}

/**
 * Valida y almacena una imagen de portada en uploads/portadas/.
 */
function procesarImagenPortada(array $archivo): array
{
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'mensaje' => 'Error al subir la imagen de portada.'];
    }

    $tamanoMaximo = 2 * 1024 * 1024; // 2 MB
    if ($archivo['size'] <= 0 || $archivo['size'] > $tamanoMaximo) {
        return ['ok' => false, 'mensaje' => 'La imagen no debe superar los 2 MB.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $archivo['tmp_name']);
    finfo_close($finfo);

    $extensionesPermitidas = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensionesPermitidas[$mime])) {
        return ['ok' => false, 'mensaje' => 'Solo se admiten imágenes JPG, PNG o WEBP.'];
    }

    if (@getimagesize($archivo['tmp_name']) === false) {
        return ['ok' => false, 'mensaje' => 'El archivo no contiene una imagen válida.'];
    }

    $directorioDestino = __DIR__ . '/../uploads/portadas';
    if (!is_dir($directorioDestino)) {
        mkdir($directorioDestino, 0755, true);
    }

    $nombreSeguro = bin2hex(random_bytes(16)) . '.' . $extensionesPermitidas[$mime];
    $rutaDestino = $directorioDestino . '/' . $nombreSeguro;

    if (!move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
        return ['ok' => false, 'mensaje' => 'No se pudo guardar la imagen en el servidor.'];
    }

    return [
        'ok'   => true,
        'ruta' => 'uploads/portadas/' . $nombreSeguro,
    ];
}

/**
 * Genera un identificador (slug) único para la noticia.
 */
function generarIdentificadorUnico(PDO $pdo, string $titulo): string
{
    $base = strtolower(trim($titulo));
    $reemplazos = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
    ];
    $base = strtr($base, $reemplazos);
    $base = preg_replace('/[^a-z0-9]+/', '-', $base);
    $base = trim((string) $base, '-');
    if ($base === '') {
        $base = 'noticia';
    }
    $base = substr($base, 0, 180);

    $identificador = $base;
    $contador = 2;
    $stmt = $pdo->prepare('SELECT id FROM noticias WHERE identificador = ? LIMIT 1');

    while (true) {
        $stmt->execute([$identificador]);
        if (!$stmt->fetch()) {
            return $identificador;
        }
        $identificador = $base . '-' . $contador;
        $contador++;
    }
}

/**
 * Filtra y valida identificadores de etiquetas existentes en la base de datos.
 */
function filtrarEtiquetasExistentes(PDO $pdo, array $etiquetasIds): array
{
    if (empty($etiquetasIds)) {
        return [];
    }

    $stmtExiste = $pdo->prepare('SELECT id FROM etiquetas WHERE id = ? LIMIT 1');
    $validas = [];
    foreach ($etiquetasIds as $etiquetaId) {
        $idLimpio = (int) $etiquetaId;
        if ($idLimpio <= 0 || in_array($idLimpio, $validas, true)) {
            continue;
        }
        $stmtExiste->execute([$idLimpio]);
        if ($stmtExiste->fetch()) {
            $validas[] = $idLimpio;
        }
    }
    return $validas;
}

/**
 * Elimina un archivo en uploads/portadas/ únicamente si ya no es referenciado por noticias ni propuestas.
 */
function limpiarArchivoPortadaNoUsado(PDO $pdo, ?string $rutaRelativa): void
{
    $ruta = trim((string) $rutaRelativa);
    if ($ruta === '' || strpos($ruta, 'uploads/portadas/') !== 0 || strpos($ruta, '..') !== false) {
        return;
    }

    try {
        $stmtNot = $pdo->prepare('SELECT COUNT(*) FROM noticias WHERE imagen = ?');
        $stmtNot->execute([$ruta]);
        if ((int) $stmtNot->fetchColumn() > 0) {
            return;
        }

        $stmtAct = $pdo->prepare("SELECT COUNT(*) FROM actualizaciones_noticias WHERE imagen = ? AND estado IN ('borrador', 'pendiente_revision', 'cambios_solicitados')");
        $stmtAct->execute([$ruta]);
        if ((int) $stmtAct->fetchColumn() > 0) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }

    $dirPermitido = realpath(__DIR__ . '/../uploads/portadas');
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

/**
 * Actualiza las etiquetas asociadas a una noticia en noticias_etiquetas.
 */
function guardarEtiquetasNoticia(PDO $pdo, int $noticiaId, array $etiquetasIds): void
{
    $stmtBorrar = $pdo->prepare('DELETE FROM noticias_etiquetas WHERE noticia_id = ?');
    $stmtBorrar->execute([$noticiaId]);

    if (empty($etiquetasIds)) {
        return;
    }

    $stmtExiste = $pdo->prepare('SELECT id FROM etiquetas WHERE id = ? LIMIT 1');
    $stmtInsertar = $pdo->prepare('INSERT IGNORE INTO noticias_etiquetas (noticia_id, etiqueta_id) VALUES (?, ?)');

    foreach ($etiquetasIds as $etiquetaId) {
        $idLimpio = (int) $etiquetaId;
        if ($idLimpio <= 0) {
            continue;
        }
        $stmtExiste->execute([$idLimpio]);
        if ($stmtExiste->fetch()) {
            $stmtInsertar->execute([$noticiaId, $idLimpio]);
        }
    }
}
