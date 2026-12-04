<?php
declare(strict_types=1);

/**
 * NewsCMS — Controlador Frontal de Entrada y Protección Global de Vistas HTML (Fase 2C - Etapa 1)
 *
 * Evalúa el estado de instalación exclusivamente mediante EstadoServicio (sin incluir
 * config/conexion.php, sin abrir PDO, sin ejecutar SQL y sin modificar archivos o sesiones):
 *
 * - Lista blanca cerrada de 22 vistas HTML (6 públicas + 16 administrativas).
 * - Rutas no autorizadas o manipuladas en __vista_html : HTTP 404.
 * - finalizada + db_local.php válido : HTTP 200 sirviendo la vista autorizada vía readfile().
 * - legacy : HTTP 200 sirviendo la vista autorizada vía readfile().
 * - no_iniciada | iniciada | recuperable : HTTP 302 hacia <base>/instalar/index.php.
 * - instalacion.php malformado | finalizada sin db_local.php válido | incompleta : HTTP 503.
 * - Toda vista bajo admin/ recibe cabeceras estrictas Cache-Control: no-store, Pragma y Expires: 0.
 */

require_once __DIR__ . '/instalar/servicios/EstadoServicio.php';

if (!function_exists('newscmsObtenerMapaVistasHtml')) {
    /**
     * Devuelve el mapa cerrado de las 22 vistas HTML autorizadas hacia sus rutas físicas.
     * Nunca construye rutas concatenando entrada del usuario.
     */
    function newscmsObtenerMapaVistasHtml(string $dirRaiz): array
    {
        $base = rtrim($dirRaiz, '/\\');
        $adm = $base . DIRECTORY_SEPARATOR . 'admin';

        return [
            // 6 vistas públicas de la raíz
            'index.html'                => ['ruta' => $base . DIRECTORY_SEPARATOR . 'index.html',                'es_admin' => false],
            'noticias.html'             => ['ruta' => $base . DIRECTORY_SEPARATOR . 'noticias.html',             'es_admin' => false],
            'noticia.html'              => ['ruta' => $base . DIRECTORY_SEPARATOR . 'noticia.html',              'es_admin' => false],
            'archivo.html'              => ['ruta' => $base . DIRECTORY_SEPARATOR . 'archivo.html',              'es_admin' => false],
            'acceso.html'               => ['ruta' => $base . DIRECTORY_SEPARATOR . 'acceso.html',               'es_admin' => false],
            'baja_newsletter.html'      => ['ruta' => $base . DIRECTORY_SEPARATOR . 'baja_newsletter.html',      'es_admin' => false],

            // 16 vistas administrativas en admin/
            'admin/index.html'          => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'index.html',                 'es_admin' => true],
            'admin/noticias.html'       => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'noticias.html',              'es_admin' => true],
            'admin/editar_noticia.html' => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'editar_noticia.html',        'es_admin' => true],
            'admin/archivo.html'        => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'archivo.html',               'es_admin' => true],
            'admin/revision.html'       => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'revision.html',              'es_admin' => true],
            'admin/categorias.html'     => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'categorias.html',            'es_admin' => true],
            'admin/etiquetas.html'      => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'etiquetas.html',             'es_admin' => true],
            'admin/temas.html'          => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'temas.html',                 'es_admin' => true],
            'admin/complementos.html'   => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'complementos.html',          'es_admin' => true],
            'admin/redes_sociales.html' => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'redes_sociales.html',        'es_admin' => true],
            'admin/comentarios.html'    => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'comentarios.html',           'es_admin' => true],
            'admin/newsletter.html'     => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'newsletter.html',            'es_admin' => true],
            'admin/publicidad.html'     => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'publicidad.html',            'es_admin' => true],
            'admin/configuracion.html'  => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'configuracion.html',         'es_admin' => true],
            'admin/usuarios.html'       => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'usuarios.html',              'es_admin' => true],
            'admin/rss.html'            => ['ruta' => $adm . DIRECTORY_SEPARATOR . 'rss.html',                   'es_admin' => true],
        ];
    }
}

if (!function_exists('newscmsValidarDbLocalSinPdo')) {
    /**
     * Valida estructuralmente config/db_local.php sin abrir conexiones PDO ni exponer credenciales.
     */
    function newscmsValidarDbLocalSinPdo(string $dirConfig): bool
    {
        $rutaDbLocal = rtrim($dirConfig, '/\\') . DIRECTORY_SEPARATOR . 'db_local.php';
        if (!is_file($rutaDbLocal) || !is_readable($rutaDbLocal)) {
            return false;
        }

        try {
            $datos = include $rutaDbLocal;
        } catch (Throwable) {
            return false;
        }

        if (!is_array($datos)) {
            return false;
        }

        $host = trim((string) ($datos['host'] ?? ''));
        $puerto = (int) ($datos['puerto'] ?? 0);
        $baseDatos = trim((string) ($datos['base_datos'] ?? ''));
        $usuario = (string) ($datos['usuario'] ?? '');
        $claveValida = array_key_exists('clave', $datos) && is_string($datos['clave']);

        return $host !== ''
            && $puerto > 0
            && $puerto <= 65535
            && $baseDatos !== ''
            && preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $baseDatos) === 1
            && $usuario !== ''
            && $claveValida;
    }
}

if (!function_exists('newscmsCalcularRutaInstalador')) {
    /**
     * Calcula dinámicamente la ruta relativa al instalador sin codificar host, puerto ni subcarpeta.
     */
    function newscmsCalcularRutaInstalador(?string $scriptName = null): string
    {
        $script = $scriptName ?? (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = str_replace('\\', '/', dirname($script));
        $base = ($dir === '/' || $dir === '.' || $dir === '') ? '' : rtrim($dir, '/');
        return $base . '/instalar/index.php';
    }
}

if (!function_exists('newscmsResolverAccionRaiz')) {
    /**
     * Determina la acción HTTP del controlador frontal según la vista solicitada
     * y el estado real de instalación.
     */
    function newscmsResolverAccionRaiz(
        string $dirRaiz,
        ?string $scriptName = null,
        ?string $vistaSolicitada = null
    ): array {
        $dirLimpio = rtrim($dirRaiz, '/\\');
        $mapaVistas = newscmsObtenerMapaVistasHtml($dirLimpio);

        // 0. Si se recibió __vista_html, exigir coincidencia exacta en la lista blanca cerrada
        $claveVista = 'index.html';
        if ($vistaSolicitada !== null) {
            if (!array_key_exists($vistaSolicitada, $mapaVistas)) {
                return [
                    'accion'  => 'error_404',
                    'http'    => 404,
                    'estado'  => 'vista_no_autorizada',
                    'titulo'  => 'Página no encontrada',
                    'mensaje' => 'La vista solicitada no existe o no está autorizada.',
                ];
            }
            $claveVista = $vistaSolicitada;
        }

        $vistaDestino = $mapaVistas[$claveVista];
        $dirConfig = $dirLimpio . DIRECTORY_SEPARATOR . 'config';
        $estadoServicio = new EstadoServicio($dirConfig);

        // 1. Archivo instalacion.php presente pero malformado o contradictorio -> HTTP 503 (sin fallback)
        $rutaInstalacion = $estadoServicio->obtenerRutaInstalacion();
        if (is_file($rutaInstalacion) && !$estadoServicio->estaInstalado()) {
            return [
                'accion'  => 'error_503',
                'http'    => 503,
                'estado'  => 'invalido',
                'titulo'  => 'Instalación no verificable',
                'mensaje' => 'El estado de instalación de NewsCMS no pudo verificarse de forma segura. Revisa la configuración antes de continuar.',
            ];
        }

        $estado = $estadoServicio->obtenerEstadoActual();

        // 2. Instalación finalizada: exigir db_local.php válido SIN fallback Legacy
        if ($estado === EstadoServicio::ESTADO_FINALIZADA) {
            if (!newscmsValidarDbLocalSinPdo($dirConfig)) {
                return [
                    'accion'  => 'error_503',
                    'http'    => 503,
                    'estado'  => 'finalizada_config_invalida',
                    'titulo'  => 'Servicio no disponible',
                    'mensaje' => 'La instalación de NewsCMS figura como finalizada, pero la configuración de base de datos no existe o no es válida.',
                ];
            }

            return [
                'accion'   => 'servir_vista',
                'http'     => 200,
                'estado'   => $estado,
                'vista'    => $claveVista,
                'ruta'     => $vistaDestino['ruta'],
                'es_admin' => $vistaDestino['es_admin'],
            ];
        }

        // 3. Modo Legacy explícito: servir la vista autorizada conservando acceso al futuro instalador
        if ($estado === EstadoServicio::ESTADO_LEGACY) {
            return [
                'accion'   => 'servir_vista',
                'http'     => 200,
                'estado'   => $estado,
                'vista'    => $claveVista,
                'ruta'     => $vistaDestino['ruta'],
                'es_admin' => $vistaDestino['es_admin'],
            ];
        }

        // 4. Checkpoint malformado o no verificable -> HTTP 503 (evita iniciar instalación nueva dudosa)
        if ($estado === EstadoServicio::ESTADO_INCOMPLETA) {
            return [
                'accion'  => 'error_503',
                'http'    => 503,
                'estado'  => $estado,
                'titulo'  => 'Instalación no verificable',
                'mensaje' => 'Se detectó un progreso de instalación incompleto o dañado que no puede verificarse automáticamente.',
            ];
        }

        // 5. Estados no_iniciada, iniciada o recuperable -> redirección HTTP 302 al instalador
        return [
            'accion'  => 'redirigir_instalador',
            'http'    => 302,
            'estado'  => $estado,
            'destino' => newscmsCalcularRutaInstalador($scriptName),
        ];
    }
}

if (!function_exists('newscmsRenderizarErrorHttp')) {
    function newscmsRenderizarErrorHttp(int $codigoHttp, string $titulo, string $mensaje): void
    {
        http_response_code($codigoHttp);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        $t = htmlspecialchars($titulo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $m = htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        echo "<!DOCTYPE html>\n<html lang=\"es\">\n<head>\n"
            . "  <meta charset=\"UTF-8\">\n"
            . "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n"
            . "  <title>{$t} — NewsCMS</title>\n"
            . "  <style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f4f6f9;color:#1e293b;margin:0;display:grid;place-items:center;min-height:100vh;padding:1.5rem}main{max-width:520px;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:2rem;box-shadow:0 4px 16px rgba(15,23,42,.06)}h1{margin:0 0 .75rem;font-size:1.35rem;color:#0f172a}p{margin:0;line-height:1.6;color:#475569}</style>\n"
            . "</head>\n<body>\n<main>\n  <h1>{$t}</h1>\n  <p>{$m}</p>\n</main>\n</body>\n</html>\n";
    }
}

if (!defined('NEWSCMS_TEST_SIN_EJECUTAR_RAIZ')) {
    $vistaParam = null;
    if (array_key_exists('__vista_html', $_GET)) {
        $vistaParam = is_string($_GET['__vista_html']) ? $_GET['__vista_html'] : '';
    }

    $resolucion = newscmsResolverAccionRaiz(__DIR__, null, $vistaParam);

    if ($resolucion['accion'] === 'servir_vista') {
        $rutaArchivo = (string) ($resolucion['ruta'] ?? '');
        if ($rutaArchivo === '' || !is_file($rutaArchivo) || !is_readable($rutaArchivo)) {
            newscmsRenderizarErrorHttp(
                503,
                'Vista no disponible',
                'No se encontró la plantilla solicitada del sistema.'
            );
            exit;
        }

        http_response_code(200);
        header('Content-Type: text/html; charset=UTF-8');

        if (!empty($resolucion['es_admin'])) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        readfile($rutaArchivo);
        exit;
    }

    if ($resolucion['accion'] === 'redirigir_instalador') {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Location: ' . $resolucion['destino'], true, 302);
        exit;
    }

    newscmsRenderizarErrorHttp(
        (int) ($resolucion['http'] ?? 503),
        (string) ($resolucion['titulo'] ?? 'Servicio no disponible'),
        (string) ($resolucion['mensaje'] ?? 'NewsCMS no está disponible en este momento.')
    );
    exit;
}
