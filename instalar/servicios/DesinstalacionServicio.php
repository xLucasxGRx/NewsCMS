<?php
declare(strict_types=1);

/**
 * NewsCMS — Servicio de Desinstalación Integral y Limpieza Completa
 *
 * Elimina de forma segura y controlada todos los datos propios de la instalación actual:
 * - Exclusivamente la base de datos de esta instalación (verificada en servidor).
 * - Complementos opcionales instalados en plugins/ (conservando .htaccess).
 * - Temas opcionales instalados en temas/ (conservando .htaccess).
 * - Recursivamente todos los archivos multimedia/subidos en uploads/ (conservando .htaccess y estructura principal).
 * - Archivos generados de configuración en config/ (db_local.php, instalacion.php, .instalacion_progreso.json, .legacy_local).
 *
 * Conserva intacto todo el núcleo de NewsCMS (admin, php, js, css, img, sql, vendor, instalar,
 * config/conexion.php, config/seguridad.php y archivos .htaccess).
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado.');
}

require_once __DIR__ . '/EstadoServicio.php';
require_once __DIR__ . '/BaseDatosServicio.php';

final class DesinstalacionServicio
{
    private const ESQUEMAS_SISTEMA = [
        'mysql',
        'information_schema',
        'performance_schema',
        'sys',
        'phpmyadmin',
    ];

    /** Directorios del núcleo que jamás pueden ser eliminados */
    private const DIRECTORIOS_NUCLEO_PROTEGIDOS = [
        'admin',
        'php',
        'js',
        'css',
        'img',
        'vendor',
        'sql',
        'instalar',
        'config',
        '.git',
        '.agents',
        'node_modules',
    ];

    /** Archivos de protección que siempre deben conservarse */
    private const ARCHIVOS_CONSERVADOS = [
        '.htaccess',
        'index.html',
        'index.php',
        '.gitkeep',
    ];

    /** Únicos archivos generados por la instalación que se eliminan en config/ */
    private const ARCHIVOS_CONFIG_ELIMINABLES = [
        'db_local.php',
        'instalacion.php',
        '.instalacion_progreso.json',
        '.legacy_local',
    ];

    /** Subcarpetas principales de uploads/ cuya estructura vacía se conserva */
    private const ESTRUCTURA_BASE_UPLOADS = [
        'portadas',
        'publicidad',
    ];

    private string $dirRaiz;
    private string $dirConfig;
    private EstadoServicio $estadoServicio;
    private BaseDatosServicio $baseDatosServicio;

    public function __construct(string $dirRaiz, ?BaseDatosServicio $baseDatosServicio = null)
    {
        $real = realpath($dirRaiz);
        if ($real === false || !is_dir($real)) {
            throw new RuntimeException('No se pudo resolver el directorio raíz del proyecto.');
        }

        $this->dirRaiz = $real;
        $this->dirConfig = $this->dirRaiz . DIRECTORY_SEPARATOR . 'config';
        $this->estadoServicio = new EstadoServicio($this->dirConfig);
        $this->baseDatosServicio = $baseDatosServicio ?? new BaseDatosServicio();
    }

    /**
     * Comprueba que una ruta objetivo está estrictamente contenida en un directorio base autorizado,
     * sin traversal ni enlaces simbólicos y respetando todos los directorios protegidos del núcleo.
     */
    public function esRutaAutorizadaDentroDe(string $rutaObjetivo, string $directorioBase): bool
    {
        if (strpos($rutaObjetivo, '..') !== false || is_link($rutaObjetivo)) {
            return false;
        }

        $baseReal = realpath($directorioBase);
        $objetivoReal = realpath($rutaObjetivo);
        if ($baseReal === false || $objetivoReal === false) {
            return false;
        }

        $raizReal = $this->dirRaiz;
        if (!$this->tienePrefijoRuta($baseReal, $raizReal) && !$this->rutasIguales($baseReal, $raizReal)) {
            return false;
        }

        if ($this->rutasIguales($objetivoReal, $baseReal) || $this->rutasIguales($objetivoReal, $raizReal)) {
            return false;
        }

        $relDesdeRaiz = ltrim(substr($objetivoReal, strlen($raizReal)), '/\\');
        $primerSegmento = strtolower(strtok($relDesdeRaiz, '/\\') ?: '');
        if (in_array($primerSegmento, self::DIRECTORIOS_NUCLEO_PROTEGIDOS, true)) {
            if ($primerSegmento !== 'config') {
                return false;
            }
            $nombreArchivo = basename($objetivoReal);
            if (!is_file($objetivoReal) || !in_array($nombreArchivo, self::ARCHIVOS_CONFIG_ELIMINABLES, true)) {
                return false;
            }
        }

        return $this->tienePrefijoRuta($objetivoReal, $baseReal);
    }

    /**
     * Ejecuta la desinstalación integral completa (sin copias de seguridad).
     */
    public function ejecutarDesinstalacionCompleta(): array
    {
        $eliminados = [
            'base_datos'   => null,
            'plugins'      => [],
            'temas'        => [],
            'uploads'      => 0,
            'config_files' => [],
        ];
        $omitidos = [];

        // 1. Validación previa de instalación, archivos y credenciales (solo servidor)
        $verificacion = $this->verificarInstalacionYCredenciales();
        if (!$verificacion['ok']) {
            return $verificacion;
        }
        $cred = $verificacion['credenciales'];

        // 2. Comprobar permisos de escritura antes de iniciar
        $permisos = $this->verificarPermisosPrevios();
        if (!$permisos['ok']) {
            return $permisos;
        }

        // 3. Verificar firma NewsCMS en BD, leer extensiones registradas y verificar privilegio DROP
        $registrados = ['complementos' => [], 'temas' => []];
        try {
            $pdoBd = $this->baseDatosServicio->conectarTemporal(
                $cred['host'],
                $cred['puerto'],
                $cred['usuario'],
                $cred['clave'],
                $cred['base_datos']
            );
            $firma = $this->baseDatosServicio->comprobarFirmaNewsCMS($pdoBd, $cred['base_datos']);
            if (!($firma['es_firma_valida'] ?? false)) {
                return [
                    'ok'      => false,
                    'codigo'  => 409,
                    'mensaje' => 'La base de datos configurada no coincide con la estructura verificada de NewsCMS. Operación detenida.',
                ];
            }

            $registrados = $this->consultarExtensionesConPdo($pdoBd);
            $pdoBd = null;

            $pdoSrv = $this->baseDatosServicio->conectarTemporal(
                $cred['host'],
                $cred['puerto'],
                $cred['usuario'],
                $cred['clave'],
                null
            );
            if (!$this->verificarPrivilegioDropBd($pdoSrv, $cred['base_datos'])) {
                return [
                    'ok'      => false,
                    'codigo'  => 403,
                    'mensaje' => 'El usuario de MariaDB no tiene permisos DROP suficientes para eliminar la base de datos.',
                ];
            }

            // A. Eliminar exclusivamente la base de datos de esta instalación
            $bdEscapada = str_replace('`', '``', $cred['base_datos']);
            $pdoSrv->exec("DROP DATABASE `{$bdEscapada}`");
            $pdoSrv = null;
            $eliminados['base_datos'] = $cred['base_datos'];
        } catch (Throwable $e) {
            error_log('NewsCMS DesinstalacionServicio BD error: ' . $e->getMessage());
            return [
                'ok'      => false,
                'codigo'  => 500,
                'mensaje' => 'No se pudo eliminar la base de datos de la instalación actual. Verifica el servicio MariaDB y los permisos.',
            ];
        }

        // B. Eliminar complementos opcionales en plugins/
        $resPlugins = $this->limpiarComplementosOpcionales($registrados['complementos']);
        $eliminados['plugins'] = $resPlugins['eliminados'];
        $omitidos = array_merge($omitidos, $resPlugins['omitidos']);

        // C. Eliminar temas opcionales en temas/
        $resTemas = $this->limpiarTemasOpcionales($registrados['temas']);
        $eliminados['temas'] = $resTemas['eliminados'];
        $omitidos = array_merge($omitidos, $resTemas['omitidos']);

        // D. Limpiar recursivamente todos los archivos multimedia y subidos en uploads/
        $resUploads = $this->limpiarUploadsRecursivo();
        $eliminados['uploads'] = $resUploads['eliminados'];
        $omitidos = array_merge($omitidos, $resUploads['omitidos']);

        // E. Eliminar archivos generados de configuración y temporales
        $resConfig = $this->limpiarArchivosConfig($cred['base_datos']);
        if (!$resConfig['ok']) {
            return [
                'ok'         => false,
                'codigo'     => 500,
                'eliminados' => $eliminados,
                'omitidos'   => $omitidos,
                'mensaje'    => $resConfig['mensaje'],
            ];
        }
        $eliminados['config_files'] = $resConfig['eliminados'];

        $estadoFinal = $this->estadoServicio->obtenerEstadoActual();

        return [
            'ok'         => true,
            'codigo'     => 200,
            'estado'     => $estadoFinal,
            'eliminados' => $eliminados,
            'omitidos'   => $omitidos,
            'redirigir'  => 'index.php',
            'mensaje'    => 'NewsCMS y todos los datos de la instalación fueron desinstalados definitivamente.',
        ];
    }

    private function verificarInstalacionYCredenciales(): array
    {
        if (!$this->estadoServicio->estaInstalado()) {
            return [
                'ok'      => false,
                'codigo'  => 409,
                'mensaje' => 'NewsCMS no se encuentra en estado instalado.',
            ];
        }

        $rutaInstalacion = $this->estadoServicio->obtenerRutaInstalacion();
        $rutaDbLocal = $this->dirConfig . DIRECTORY_SEPARATOR . 'db_local.php';

        if (!is_file($rutaInstalacion) || !is_file($rutaDbLocal)) {
            return [
                'ok'      => false,
                'codigo'  => 409,
                'mensaje' => 'No se encontraron ambos archivos de configuración de la instalación actual. Operación detenida.',
            ];
        }

        $metaInst = @require $rutaInstalacion;
        $cfgDb = @require $rutaDbLocal;

        if (!is_array($metaInst) || !is_array($cfgDb) || ($metaInst['instalado'] ?? false) !== true) {
            return [
                'ok'      => false,
                'codigo'  => 409,
                'mensaje' => 'No se pudo verificar con certeza la instalación actual. Operación detenida.',
            ];
        }

        $bdInst = trim((string) ($metaInst['base_datos'] ?? ''));
        $bdLocal = trim((string) ($cfgDb['base_datos'] ?? ''));

        if (
            $bdInst === '' ||
            $bdInst !== $bdLocal ||
            !preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $bdInst) ||
            in_array(strtolower($bdInst), self::ESQUEMAS_SISTEMA, true)
        ) {
            return [
                'ok'      => false,
                'codigo'  => 409,
                'mensaje' => 'La base de datos de la instalación no coincide o no es segura para eliminar. Operación detenida.',
            ];
        }

        return [
            'ok'           => true,
            'credenciales' => [
                'host'       => trim((string) ($cfgDb['host'] ?? '127.0.0.1')),
                'puerto'     => (int) ($cfgDb['puerto'] ?? 3306),
                'usuario'    => (string) ($cfgDb['usuario'] ?? ''),
                'clave'      => (string) ($cfgDb['clave'] ?? ''),
                'base_datos' => $bdInst,
            ],
        ];
    }

    private function verificarPermisosPrevios(): array
    {
        $rutaInstalacion = $this->estadoServicio->obtenerRutaInstalacion();
        $rutaDbLocal = $this->dirConfig . DIRECTORY_SEPARATOR . 'db_local.php';

        if (!is_writable($this->dirConfig) || !is_writable($rutaDbLocal) || !is_writable($rutaInstalacion)) {
            return [
                'ok'      => false,
                'codigo'  => 500,
                'mensaje' => 'No hay permisos de escritura suficientes sobre config/ para retirar los archivos de configuración.',
            ];
        }

        foreach (['plugins', 'temas', 'uploads'] as $sub) {
            $dir = $this->dirRaiz . DIRECTORY_SEPARATOR . $sub;
            if (is_dir($dir) && !is_writable($dir)) {
                return [
                    'ok'      => false,
                    'codigo'  => 500,
                    'mensaje' => "No hay permisos de escritura suficientes sobre {$sub}/ para completar la limpieza.",
                ];
            }
        }

        return ['ok' => true];
    }

    private function consultarExtensionesConPdo(PDO $pdoBd): array
    {
        $complementos = [];
        $temas = [];

        try {
            $rows = $pdoBd->query('SELECT identificador FROM complementos')->fetchAll(PDO::FETCH_COLUMN);
            if (is_array($rows)) {
                $complementos = array_values(array_filter(array_map('strval', $rows)));
            }
        } catch (Throwable) {
            // Tabla no disponible o vacía
        }

        try {
            $rows = $pdoBd->query('SELECT identificador FROM temas')->fetchAll(PDO::FETCH_COLUMN);
            if (is_array($rows)) {
                $temas = array_values(array_filter(array_map('strval', $rows)));
            }
        } catch (Throwable) {
            // Tabla no disponible o vacía
        }

        return [
            'complementos' => $complementos,
            'temas'        => $temas,
        ];
    }

    private function limpiarComplementosOpcionales(array $registradosBd): array
    {
        $dirPlugins = $this->dirRaiz . DIRECTORY_SEPARATOR . 'plugins';
        $eliminados = [];
        $omitidos = [];

        if (!is_dir($dirPlugins)) {
            return ['eliminados' => [], 'omitidos' => []];
        }

        $mapaBd = array_flip($registradosBd);
        $items = @scandir($dirPlugins);
        if (!is_array($items)) {
            return ['eliminados' => [], 'omitidos' => []];
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || in_array($item, self::ARCHIVOS_CONSERVADOS, true)) {
                continue;
            }

            $ruta = $dirPlugins . DIRECTORY_SEPARATOR . $item;
            if (is_link($ruta) || !is_dir($ruta)) {
                $omitidos[] = "plugins/{$item}";
                continue;
            }

            if (!$this->esRutaAutorizadaDentroDe($ruta, $dirPlugins) || !preg_match('/^[a-z][a-z0-9_]{1,50}$/', $item)) {
                $omitidos[] = "plugins/{$item}";
                continue;
            }

            $esRegistrado = isset($mapaBd[$item]);
            $tieneManifiesto = $this->verificarManifiestoPlugin($ruta, $item);

            if ($esRegistrado || $tieneManifiesto) {
                if ($this->eliminarDirectorioSeguro($ruta, $dirPlugins)) {
                    $eliminados[] = $item;
                } else {
                    $omitidos[] = "plugins/{$item}";
                }
            } else {
                $omitidos[] = "plugins/{$item}";
            }
        }

        return ['eliminados' => $eliminados, 'omitidos' => $omitidos];
    }

    private function verificarManifiestoPlugin(string $dirPlugin, string $identificadorEsperado): bool
    {
        $manifestPath = $dirPlugin . DIRECTORY_SEPARATOR . 'plugin.json';
        if (!is_file($manifestPath) || !is_readable($manifestPath)) {
            return false;
        }
        $json = json_decode((string) @file_get_contents($manifestPath), true);
        if (!is_array($json)) {
            return false;
        }
        return trim((string) ($json['identificador'] ?? '')) === $identificadorEsperado
            && trim((string) ($json['nombre'] ?? '')) !== '';
    }

    private function limpiarTemasOpcionales(array $registradosBd): array
    {
        $dirTemas = $this->dirRaiz . DIRECTORY_SEPARATOR . 'temas';
        $eliminados = [];
        $omitidos = [];

        if (!is_dir($dirTemas)) {
            return ['eliminados' => [], 'omitidos' => []];
        }

        $mapaBd = array_flip($registradosBd);
        $items = @scandir($dirTemas);
        if (!is_array($items)) {
            return ['eliminados' => [], 'omitidos' => []];
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || in_array($item, self::ARCHIVOS_CONSERVADOS, true)) {
                continue;
            }

            $ruta = $dirTemas . DIRECTORY_SEPARATOR . $item;
            if (is_link($ruta) || !is_dir($ruta)) {
                $omitidos[] = "temas/{$item}";
                continue;
            }

            if (!$this->esRutaAutorizadaDentroDe($ruta, $dirTemas) || !preg_match('/^[a-z][a-z0-9_]{1,50}$/', $item)) {
                $omitidos[] = "temas/{$item}";
                continue;
            }

            $esRegistrado = isset($mapaBd[$item]);
            $tieneManifiestoOCss = $this->verificarPaqueteTema($ruta, $item);

            if ($esRegistrado || $tieneManifiestoOCss) {
                if ($this->eliminarDirectorioSeguro($ruta, $dirTemas)) {
                    $eliminados[] = $item;
                } else {
                    $omitidos[] = "temas/{$item}";
                }
            } else {
                $omitidos[] = "temas/{$item}";
            }
        }

        return ['eliminados' => $eliminados, 'omitidos' => $omitidos];
    }

    private function verificarPaqueteTema(string $dirTema, string $identificadorEsperado): bool
    {
        foreach (['tema.json', 'theme.json', 'manifest.json'] as $archivo) {
            $path = $dirTema . DIRECTORY_SEPARATOR . $archivo;
            if (is_file($path) && is_readable($path)) {
                $json = json_decode((string) @file_get_contents($path), true);
                if (is_array($json)) {
                    $id = trim((string) ($json['identificador'] ?? ''));
                    if ($id === '' || $id === $identificadorEsperado) {
                        return true;
                    }
                }
            }
        }

        $archivosCss = @glob($dirTema . DIRECTORY_SEPARATOR . '*.css');
        return is_array($archivosCss) && count($archivosCss) > 0;
    }

    /**
     * Limpia recursivamente todos los archivos multimedia y contenido subido dentro de uploads/
     * (incluyendo portadas, publicidad, noticias, banners, medios, anuncios y cualquier otra subcarpeta),
     * conservando .htaccess y la estructura base de carpetas.
     */
    private function limpiarUploadsRecursivo(): array
    {
        $dirUploads = $this->dirRaiz . DIRECTORY_SEPARATOR . 'uploads';
        $eliminados = 0;
        $omitidos = [];

        if (!is_dir($dirUploads)) {
            return ['eliminados' => 0, 'omitidos' => []];
        }

        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dirUploads, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterador as $item) {
            $ruta = $item->getPathname();
            $nombre = $item->getFilename();

            if ($item->isLink()) {
                $omitidos[] = 'uploads/' . $nombre;
                continue;
            }

            if (!$this->esRutaAutorizadaDentroDe($ruta, $dirUploads)) {
                $omitidos[] = 'uploads/' . $nombre;
                continue;
            }

            if ($item->isFile()) {
                if (in_array(strtolower($nombre), self::ARCHIVOS_CONSERVADOS, true)) {
                    continue;
                }
                if (@unlink($ruta)) {
                    $eliminados++;
                } else {
                    $omitidos[] = 'uploads/' . $nombre;
                }
                continue;
            }

            if ($item->isDir()) {
                // Conservar la estructura base directa (uploads/portadas y uploads/publicidad)
                $padreReal = realpath(dirname($ruta));
                $uploadsReal = realpath($dirUploads);
                $esEstructuraBase = $padreReal !== false
                    && $uploadsReal !== false
                    && $this->rutasIguales($padreReal, $uploadsReal)
                    && in_array(strtolower($nombre), self::ESTRUCTURA_BASE_UPLOADS, true);

                if (!$esEstructuraBase) {
                    // Retirar subcarpetas generadas adicionales solo si quedaron completamente vacías
                    $contenido = @scandir($ruta);
                    if (is_array($contenido) && count(array_diff($contenido, ['.', '..'])) === 0) {
                        @rmdir($ruta);
                    }
                }
            }
        }

        return ['eliminados' => $eliminados, 'omitidos' => $omitidos];
    }

    private function limpiarArchivosConfig(string $bdInst): array
    {
        $rutaDbLocal = $this->dirConfig . DIRECTORY_SEPARATOR . 'db_local.php';
        $rutaInstalacion = $this->estadoServicio->obtenerRutaInstalacion();
        $eliminados = [];

        if (is_file($rutaDbLocal)) {
            if (!$this->esRutaAutorizadaDentroDe($rutaDbLocal, $this->dirConfig) || !@unlink($rutaDbLocal)) {
                return ['ok' => false, 'mensaje' => 'La base fue eliminada pero no se pudo retirar config/db_local.php.'];
            }
            $eliminados[] = 'config/db_local.php';
        }

        if (is_file($rutaInstalacion)) {
            if (!$this->esRutaAutorizadaDentroDe($rutaInstalacion, $this->dirConfig) || !@unlink($rutaInstalacion)) {
                return ['ok' => false, 'mensaje' => 'La base fue eliminada pero no se pudo retirar config/instalacion.php.'];
            }
            $eliminados[] = 'config/instalacion.php';
        }

        $rutaCheckpoint = $this->estadoServicio->obtenerRutaCheckpoint();
        if (is_file($rutaCheckpoint)) {
            $cp = $this->estadoServicio->leerCheckpoint();
            if ($cp === null || strtolower((string) ($cp['bd_nombre'] ?? '')) === strtolower($bdInst)) {
                if ($this->esRutaAutorizadaDentroDe($rutaCheckpoint, $this->dirConfig) && @unlink($rutaCheckpoint)) {
                    $eliminados[] = 'config/.instalacion_progreso.json';
                }
            }
        }

        $rutaLegacy = $this->estadoServicio->obtenerRutaLegacy();
        if (is_file($rutaLegacy) && $this->esRutaAutorizadaDentroDe($rutaLegacy, $this->dirConfig)) {
            if (@unlink($rutaLegacy)) {
                $eliminados[] = 'config/.legacy_local';
            }
        }

        return [
            'ok'         => true,
            'eliminados' => $eliminados,
        ];
    }

    private function eliminarDirectorioSeguro(string $dirObjetivo, string $dirBaseAutorizado): bool
    {
        if (!$this->esRutaAutorizadaDentroDe($dirObjetivo, $dirBaseAutorizado) || !is_dir($dirObjetivo)) {
            return false;
        }

        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dirObjetivo, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterador as $item) {
            $ruta = $item->getPathname();
            if ($item->isLink() || !$this->esRutaAutorizadaDentroDe($ruta, $dirBaseAutorizado)) {
                return false;
            }
            if ($item->isDir()) {
                if (!@rmdir($ruta)) {
                    return false;
                }
            } else {
                if (!@unlink($ruta)) {
                    return false;
                }
            }
        }

        return @rmdir($dirObjetivo);
    }

    private function verificarPrivilegioDropBd(PDO $pdoSrv, string $baseDatos): bool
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

    private function normalizarRutaComparacion(string $ruta): string
    {
        $n = rtrim(str_replace('\\', '/', $ruta), '/');
        return PHP_OS_FAMILY === 'Windows' ? strtolower($n) : $n;
    }

    private function rutasIguales(string $a, string $b): bool
    {
        return $this->normalizarRutaComparacion($a) === $this->normalizarRutaComparacion($b);
    }

    private function tienePrefijoRuta(string $ruta, string $base): bool
    {
        $r = $this->normalizarRutaComparacion($ruta);
        $b = $this->normalizarRutaComparacion($base) . '/';
        return strpos($r, $b) === 0;
    }
}
