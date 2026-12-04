<?php
declare(strict_types=1);

/**
 * NewsCMS Installer — Servicio de Verificación de Requisitos (Fase 1A: solo lectura)
 *
 * Evalúa requisitos obligatorios e informativos del servidor sin modificar permisos,
 * sin crear archivos temporales y sin alterar directorios.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado.');
}

final class RequisitosServicio
{
    public const PHP_MINIMO = '8.0.0';

    private string $dirRaiz;

    public function __construct(?string $dirRaiz = null)
    {
        $this->dirRaiz = $dirRaiz !== null
            ? rtrim($dirRaiz, '/\\')
            : dirname(__DIR__, 2);
    }

    /**
     * Ejecuta todas las comprobaciones en modo estrictamente de solo lectura.
     */
    public function verificarTodos(): array
    {
        $php = $this->verificarPhp();
        $extObligatorias = $this->verificarExtensiones([
            'PDO'       => 'Motor de abstracción de base de datos PDO',
            'pdo_mysql' => 'Controlador PDO para MariaDB / MySQL',
            'mbstring'  => 'Manejo seguro de cadenas UTF-8',
            'json'      => 'Codificación y lectura de respuestas y manifiestos JSON',
            'session'   => 'Gestión de sesiones PHP para autenticación y CSRF',
            'openssl'   => 'Generación criptográfica segura y soporte TLS/OAuth',
        ], true);

        $extOpcionales = $this->verificarExtensiones([
            'zip'      => 'Instalación de plugins y temas desde paquetes ZIP (informativo)',
            'fileinfo' => 'Validación MIME avanzada de imágenes subidas (informativo)',
            'curl'     => 'Comunicación HTTP para Google OAuth 2.0 (informativo)',
            'gd'       => 'Procesamiento gráfico opcional (no bloqueante)',
        ], false);

        $funciones = $this->verificarFunciones([
            'password_hash',
            'password_verify',
            'random_bytes',
            'hash_equals',
            'json_encode',
            'json_decode',
        ]);

        $directorios = $this->verificarDirectorios();
        $archivos = $this->verificarArchivos();

        $bloqueantes = [];
        if (!$php['ok']) {
            $bloqueantes[] = $php['mensaje'];
        }
        foreach ($extObligatorias as $item) {
            if (!$item['ok']) {
                $bloqueantes[] = "Falta la extensión PHP obligatoria: {$item['nombre']}.";
            }
        }
        foreach ($funciones as $fn) {
            if (!$fn['ok']) {
                $bloqueantes[] = "Función PHP requerida no disponible: {$fn['nombre']}().";
            }
        }
        foreach ($directorios as $dir) {
            if ($dir['obligatorio'] && !$dir['ok']) {
                $bloqueantes[] = $dir['mensaje'];
            }
        }
        foreach ($archivos as $arc) {
            if ($arc['obligatorio'] && !$arc['ok']) {
                $bloqueantes[] = $arc['mensaje'];
            }
        }

        return [
            'ok_obligatorios'          => count($bloqueantes) === 0,
            'puede_continuar'          => count($bloqueantes) === 0,
            'total_bloqueantes'        => count($bloqueantes),
            'bloqueantes'              => $bloqueantes,
            'php'                      => $php,
            'extensiones_obligatorias' => $extObligatorias,
            'extensiones_opcionales'   => $extOpcionales,
            'funciones'                => $funciones,
            'directorios'              => $directorios,
            'archivos'                 => $archivos,
        ];
    }

    private function verificarPhp(): array
    {
        $actual = PHP_VERSION;
        $ok = version_compare($actual, self::PHP_MINIMO, '>=');

        return [
            'obligatorio' => true,
            'requerido'   => self::PHP_MINIMO . '+',
            'actual'      => $actual,
            'ok'          => $ok,
            'mensaje'     => $ok
                ? "PHP {$actual} es compatible (mínimo " . self::PHP_MINIMO . ').'
                : "Se requiere PHP " . self::PHP_MINIMO . " o superior (actual: {$actual}).",
        ];
    }

    private function verificarExtensiones(array $mapa, bool $obligatorio): array
    {
        $lista = [];
        foreach ($mapa as $ext => $descripcion) {
            $cargada = extension_loaded($ext);
            $lista[] = [
                'nombre'      => $ext,
                'descripcion' => $descripcion,
                'obligatorio' => $obligatorio,
                'ok'          => $cargada,
                'estado'      => $cargada ? 'disponible' : ($obligatorio ? 'faltante' : 'opcional_ausente'),
            ];
        }
        return $lista;
    }

    private function verificarFunciones(array $nombres): array
    {
        $lista = [];
        foreach ($nombres as $fn) {
            $ok = function_exists($fn);
            $lista[] = [
                'nombre'      => $fn,
                'obligatorio' => true,
                'ok'          => $ok,
            ];
        }
        return $lista;
    }

    private function verificarDirectorios(): array
    {
        $especificacion = [
            ['ruta' => 'config',  'requiere_escritura' => true,  'obligatorio' => true,  'uso' => 'Almacenar db_local.php e instalacion.php'],
            ['ruta' => 'sql',     'requiere_escritura' => false, 'obligatorio' => true,  'uso' => 'Leer el esquema SQL de instalación'],
            ['ruta' => 'php',     'requiere_escritura' => false, 'obligatorio' => true,  'uso' => 'Endpoints backend de NewsCMS'],
            ['ruta' => 'admin',   'requiere_escritura' => false, 'obligatorio' => true,  'uso' => 'Vistas del panel administrativo'],
            ['ruta' => 'uploads', 'requiere_escritura' => true,  'obligatorio' => false, 'uso' => 'Subida posterior de portadas y banners (no bloqueante)'],
            ['ruta' => 'plugins', 'requiere_escritura' => true,  'obligatorio' => false, 'uso' => 'Instalación posterior de plugins ZIP (no bloqueante)'],
            ['ruta' => 'temas',   'requiere_escritura' => true,  'obligatorio' => false, 'uso' => 'Instalación posterior de temas ZIP (no bloqueante)'],
        ];

        $resultado = [];
        foreach ($especificacion as $item) {
            $rutaCompleta = $this->dirRaiz . DIRECTORY_SEPARATOR . $item['ruta'];
            $existe = is_dir($rutaCompleta);
            $legible = $existe && is_readable($rutaCompleta);
            $escribible = $existe && is_writable($rutaCompleta);
            $permisosOct = $existe ? substr(sprintf('%o', (int) @fileperms($rutaCompleta)), -4) : null;

            $ok = $item['requiere_escritura'] ? ($existe && $escribible) : ($existe && $legible);

            if (!$existe) {
                $mensaje = "El directorio {$item['ruta']}/ no existe.";
            } elseif ($item['requiere_escritura'] && !$escribible) {
                $mensaje = "El directorio {$item['ruta']}/ no tiene permisos de escritura.";
            } elseif (!$legible) {
                $mensaje = "El directorio {$item['ruta']}/ no tiene permisos de lectura.";
            } else {
                $mensaje = "Directorio {$item['ruta']}/ correcto.";
            }

            $resultado[] = [
                'ruta'               => $item['ruta'] . '/',
                'uso'                => $item['uso'],
                'obligatorio'        => $item['obligatorio'],
                'requiere_escritura' => $item['requiere_escritura'],
                'existe'             => $existe,
                'legible'            => $legible,
                'escribible'         => $escribible,
                'permisos'           => $permisosOct,
                'ok'                 => $ok,
                'mensaje'            => $mensaje,
            ];
        }

        return $resultado;
    }

    private function verificarArchivos(): array
    {
        $especificacion = [
            ['ruta' => 'sql/newscms.sql',      'obligatorio' => true,  'uso' => 'Esquema base de las 17 tablas de NewsCMS'],
            ['ruta' => 'config/seguridad.php', 'obligatorio' => true,  'uso' => 'Núcleo de sesiones, CSRF y permisos RBAC'],
            ['ruta' => 'config/conexion.php',  'obligatorio' => true,  'uso' => 'Conector PDO del sistema'],
        ];

        $resultado = [];
        foreach ($especificacion as $item) {
            $rutaCompleta = $this->dirRaiz . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $item['ruta']);
            $existe = is_file($rutaCompleta);
            $legible = $existe && is_readable($rutaCompleta);
            $ok = $existe && $legible;

            $resultado[] = [
                'ruta'        => $item['ruta'],
                'uso'         => $item['uso'],
                'obligatorio' => $item['obligatorio'],
                'existe'      => $existe,
                'legible'     => $legible,
                'ok'          => $ok,
                'mensaje'     => $ok
                    ? "Archivo {$item['ruta']} legible."
                    : "El archivo requerido {$item['ruta']} no existe o no se puede leer.",
            ];
        }

        return $resultado;
    }
}
