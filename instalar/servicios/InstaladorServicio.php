<?php
declare(strict_types=1);

/**
 * NewsCMS Installer — Motor Central de Instalación (Fase 1B)
 *
 * Orquesta:
 * - Análisis seguro de sql/newscms.sql (analizador léxico carácter por carácter, sin explode(';')).
 * - Instalación nueva sobre base de datos vacía (17 tablas, semillas reales; 0 plugins y 0 temas preinstalados).
 * - Checkpoints verificables sin credenciales en config/.instalacion_progreso.json
 *   con huella criptográfica en configuracion.instalador_huella (sin alterar el esquema).
 * - Recuperación controlada de instalaciones interrumpidas verificadas.
 * - Adopción conservadora 100% de solo lectura de instalaciones existentes de NewsCMS.
 *
 * Restricciones de seguridad:
 * - No acepta SQL arbitrario desde el navegador.
 * - No incluye config/conexion.php ni usa newscms_db por defecto.
 * - No almacena ni expone contraseñas, hashes ni tokens de sesión.
 * - No escribe config/db_local.php ni config/instalacion.php (reservado a la fase posterior).
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado.');
}

require_once __DIR__ . '/EstadoServicio.php';
require_once __DIR__ . '/RequisitosServicio.php';
require_once __DIR__ . '/BaseDatosServicio.php';

final class InstaladorServicio
{
    public const MODO_NUEVA    = 'nueva';
    public const MODO_ADOPCION = 'adopcion';

    public const PERFIL_ESTANDAR = 'estandar';

    /**
     * Claves públicas oficiales de la tabla configuracion (coinciden con php/configuracion.php).
     */
    private const CLAVES_CONFIG_PUBLICAS = [
        'nombre_portal',
        'subtitulo_portal',
        'descripcion_portal',
        'texto_pie_pagina',
        'correo_contacto',
    ];

    public const ETAPA_INICIADA                 = 'iniciada';
    public const ETAPA_ESQUEMA_CREADO           = 'esquema_creado';
    public const ETAPA_SEMILLAS_CARGADAS        = 'semillas_cargadas';
    public const ETAPA_EXTENSIONES_REGISTRADAS  = 'extensiones_registradas';
    public const ETAPA_PENDIENTE_ARCHIVOS       = 'pendiente_archivos_finales';

    /**
     * Clave interna almacenada temporalmente en configuracion (clave VARCHAR(80), valor TEXT)
     * para vincular criptográficamente la base parcial con el checkpoint local sin modificar el esquema.
     */
    public const CLAVE_HUELLA_BD = 'instalador_huella';

    /**
     * Orden oficial de etapas del proceso de instalación nueva.
     */
    public const ORDEN_ETAPAS = [
        self::ETAPA_INICIADA,
        self::ETAPA_ESQUEMA_CREADO,
        self::ETAPA_SEMILLAS_CARGADAS,
        self::ETAPA_EXTENSIONES_REGISTRADAS,
        self::ETAPA_PENDIENTE_ARCHIVOS,
    ];

    /**
     * Los 6 plugins base incluidos en plugins/ (coinciden con asegurarColumnaOrigenComplementos).
     */
    public const PLUGINS_BASE = [
        'ticker_ultima_hora',
        'nube_etiquetas',
        'feed_redes_sociales',
        'gestor_publicidad',
        'newsletter',
        'comentarios_sociales',
    ];

    /**
     * Plugins puramente locales que pueden activarse por defecto en perfil estándar.
     */
    public const PLUGINS_LOCALES_ACTIVABLES = [
        'ticker_ultima_hora',
        'nube_etiquetas',
        'feed_redes_sociales',
        'gestor_publicidad',
    ];

    /**
     * Plugins que dependen de credenciales externas (NUNCA se activan automáticamente).
     */
    public const PLUGINS_PENDIENTES_CONFIGURACION = [
        'newsletter'           => 'Requiere configuración SMTP antes de activarse (config/correo_local.php).',
        'comentarios_sociales' => 'Requiere configuración Google OAuth 2.0 antes de activarse (config/google_oauth_local.php).',
    ];

    /**
     * Los 4 temas base incluidos en temas/ (coinciden con asegurarColumnaOrigenTemas).
     */
    public const TEMAS_BASE = [
        'newspaper',
        'digital_magazine',
        'tech_blog',
        'sports_news',
    ];

    /**
     * Campos explícitamente prohibidos en cualquier checkpoint.
     */
    private const CLAVES_PROHIBIDAS_CHECKPOINT = [
        'password',
        'pass',
        'clave',
        'contrasena',
        'db_pass',
        'db_password',
        'secret',
        'token_sesion',
        'session_id',
        'hash',
        'contrasena_hash',
        'admin_password',
    ];

    private string $dirRaiz;
    private EstadoServicio $estadoServicio;
    private RequisitosServicio $requisitosServicio;
    private BaseDatosServicio $baseDatosServicio;

    public function __construct(
        ?string $dirRaiz = null,
        ?EstadoServicio $estadoServicio = null,
        ?RequisitosServicio $requisitosServicio = null,
        ?BaseDatosServicio $baseDatosServicio = null
    ) {
        $this->dirRaiz = $dirRaiz !== null
            ? rtrim($dirRaiz, '/\\')
            : dirname(__DIR__, 2);

        $dirConfig = $this->dirRaiz . DIRECTORY_SEPARATOR . 'config';
        $this->estadoServicio = $estadoServicio ?? new EstadoServicio($dirConfig);
        $this->requisitosServicio = $requisitosServicio ?? new RequisitosServicio($this->dirRaiz);
        $this->baseDatosServicio = $baseDatosServicio ?? new BaseDatosServicio();
    }

    // =========================================================================
    // 1. ANALIZADOR SQL SEGURO (SOLO LECTURA DEL ARCHIVO LOCAL AUTORIZADO)
    // =========================================================================

    /**
     * Lee y analiza exclusivamente el archivo local autorizado sql/newscms.sql.
     * No acepta SQL arbitrario ni rutas externas.
     */
    public function analizarEsquemaAutorizado(): array
    {
        $rutaEsperada = $this->dirRaiz . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'newscms.sql';
        $rutaReal = realpath($rutaEsperada);
        $dirSqlReal = realpath($this->dirRaiz . DIRECTORY_SEPARATOR . 'sql');

        if ($rutaReal === false || $dirSqlReal === false || dirname($rutaReal) !== $dirSqlReal || !is_readable($rutaReal)) {
            return [
                'ok'      => false,
                'mensaje' => 'No se pudo localizar o leer el archivo autorizado sql/newscms.sql.',
            ];
        }

        $contenido = @file_get_contents($rutaReal);
        if ($contenido === false || trim($contenido) === '') {
            return [
                'ok'      => false,
                'mensaje' => 'El archivo sql/newscms.sql está vacío o no se pudo leer.',
            ];
        }

        return $this->analizarSentenciasSql($contenido);
    }

    /**
     * Analiza un bloque SQL mediante máquina de estados carácter por carácter (sin explode(';')).
     *
     * - Respeta comillas simples, comillas dobles, backticks y escapes.
     * - Ignora comentarios --, # y bloques /* ... *\/.
     * - Excluye CREATE DATABASE y USE (la conexión PDO ya apunta a la BD destino).
     * - Permite únicamente CREATE TABLE IF NOT EXISTS e INSERT IGNORE INTO.
     * - Detiene el proceso ante cualquier sentencia no reconocida o sintaxis incompleta.
     */
    public function analizarSentenciasSql(string $sql): array
    {
        // Eliminar BOM UTF-8 si existiera
        if (str_starts_with($sql, "\xEF\xBB\xBF")) {
            $sql = substr($sql, 3);
        }

        $longitud = strlen($sql);
        $buffer = '';
        $sentenciasRaw = [];

        $enSimple = false;
        $enDoble = false;
        $enBacktick = false;
        $enComLinea = false;
        $enComBloque = false;

        for ($i = 0; $i < $longitud; $i++) {
            $ch = $sql[$i];
            $sig = ($i + 1 < $longitud) ? $sql[$i + 1] : '';
            $sig2 = ($i + 2 < $longitud) ? $sql[$i + 2] : '';

            // Dentro de comentario de línea (-- o #)
            if ($enComLinea) {
                if ($ch === "\n") {
                    $enComLinea = false;
                    $buffer .= "\n";
                }
                continue;
            }

            // Dentro de comentario de bloque (/* ... */)
            if ($enComBloque) {
                if ($ch === '*' && $sig === '/') {
                    $enComBloque = false;
                    $i++;
                    $buffer .= ' ';
                }
                continue;
            }

            // Dentro de cadena con comillas simples
            if ($enSimple) {
                $buffer .= $ch;
                if ($ch === '\\' && $sig !== '') {
                    $buffer .= $sig;
                    $i++;
                } elseif ($ch === "'" && $sig === "'") {
                    $buffer .= $sig;
                    $i++;
                } elseif ($ch === "'") {
                    $enSimple = false;
                }
                continue;
            }

            // Dentro de cadena con comillas dobles
            if ($enDoble) {
                $buffer .= $ch;
                if ($ch === '\\' && $sig !== '') {
                    $buffer .= $sig;
                    $i++;
                } elseif ($ch === '"' && $sig === '"') {
                    $buffer .= $sig;
                    $i++;
                } elseif ($ch === '"') {
                    $enDoble = false;
                }
                continue;
            }

            // Dentro de identificador con backticks
            if ($enBacktick) {
                $buffer .= $ch;
                if ($ch === '`' && $sig === '`') {
                    $buffer .= $sig;
                    $i++;
                } elseif ($ch === '`') {
                    $enBacktick = false;
                }
                continue;
            }

            // Inicio de comentario -- (seguido de espacio, tab, salto de línea o fin)
            if ($ch === '-' && $sig === '-' && ($sig2 === ' ' || $sig2 === "\t" || $sig2 === "\r" || $sig2 === "\n" || $sig2 === '')) {
                $enComLinea = true;
                $i++;
                continue;
            }

            // Inicio de comentario #
            if ($ch === '#') {
                $enComLinea = true;
                continue;
            }

            // Inicio de comentario de bloque /* ... */
            if ($ch === '/' && $sig === '*') {
                // Rechazar directivas condicionales /*! ... */ no esperadas o tratarlas con cautela
                if ($sig2 === '!') {
                    return [
                        'ok'      => false,
                        'mensaje' => 'Se detectó un comentario ejecutable MySQL (/*! ... */) no permitido en el esquema.',
                    ];
                }
                $enComBloque = true;
                $i++;
                continue;
            }

            // Apertura de literales / identificadores
            if ($ch === "'") {
                $enSimple = true;
                $buffer .= $ch;
                continue;
            }
            if ($ch === '"') {
                $enDoble = true;
                $buffer .= $ch;
                continue;
            }
            if ($ch === '`') {
                $enBacktick = true;
                $buffer .= $ch;
                continue;
            }

            // Separador real de sentencia fuera de cadenas/comentarios
            if ($ch === ';') {
                $limpia = trim($buffer);
                if ($limpia !== '') {
                    $sentenciasRaw[] = $limpia;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        // Verificar estados abiertos al final del archivo
        if ($enSimple || $enDoble || $enBacktick || $enComBloque) {
            return [
                'ok'      => false,
                'mensaje' => 'El archivo SQL contiene una cadena, identificador o comentario de bloque sin cerrar.',
            ];
        }

        $restante = trim($buffer);
        if ($restante !== '') {
            $sentenciasRaw[] = $restante;
        }

        $ddl = [];
        $semillas = [];
        $omitidas = [];

        foreach ($sentenciasRaw as $indice => $sentencia) {
            $normalizada = ltrim($sentencia);

            // Excluir explícitamente CREATE DATABASE y USE
            if (preg_match('/^CREATE\s+DATABASE\b/i', $normalizada)) {
                $omitidas[] = ['indice' => $indice + 1, 'tipo' => 'CREATE DATABASE'];
                continue;
            }
            if (preg_match('/^USE\s+/i', $normalizada)) {
                $omitidas[] = ['indice' => $indice + 1, 'tipo' => 'USE'];
                continue;
            }

            // Aceptar exclusivamente CREATE TABLE IF NOT EXISTS
            if (preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([a-zA-Z0-9_]+)`?/i', $normalizada, $m)) {
                $ddl[] = [
                    'tabla' => $m[1],
                    'sql'   => $sentencia,
                ];
                continue;
            }

            // Aceptar exclusivamente INSERT IGNORE INTO (semillas idempotentes reales)
            if (preg_match('/^INSERT\s+IGNORE\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i', $normalizada, $m)) {
                $semillas[] = [
                    'tabla' => $m[1],
                    'sql'   => $sentencia,
                ];
                continue;
            }

            // Cualquier otra sentencia detiene el proceso de forma segura
            $prefijo = substr(preg_replace('/\s+/', ' ', $normalizada) ?? $normalizada, 0, 60);
            return [
                'ok'      => false,
                'mensaje' => "Sentencia SQL no permitida o no interpretable de forma segura en la posición #" . ($indice + 1) . ": {$prefijo}",
            ];
        }

        return [
            'ok'             => true,
            'ddl'            => $ddl,
            'ddl_ordenado'   => $this->ordenarDdlConConfiguracionPrimero($ddl),
            'semillas'       => $semillas,
            'omitidas'       => $omitidas,
            'total_ddl'      => count($ddl),
            'total_semillas' => count($semillas),
            'total_omitidas' => count($omitidas),
        ];
    }

    /**
     * Reordena el bloque DDL colocando 'configuracion' en primer lugar para registrar
     * la huella criptográfica antes de crear cualquiera de las otras 16 tablas.
     *
     * Seguridad referencial: 'configuracion' no posee claves foráneas ni es referenciada
     * por ninguna otra tabla; el orden relativo de las demás 16 tablas permanece intacto.
     */
    private function ordenarDdlConConfiguracionPrimero(array $ddl): array
    {
        $configuracion = [];
        $otras = [];

        foreach ($ddl as $item) {
            if (strtolower((string) ($item['tabla'] ?? '')) === 'configuracion') {
                $configuracion[] = $item;
            } else {
                $otras[] = $item;
            }
        }

        return array_merge($configuracion, $otras);
    }

    // =========================================================================
    // 2. INSPECCIÓN DE MANIFIESTOS DE PLUGINS Y TEMAS (SOLO LECTURA)
    // =========================================================================

    /**
     * Lee y valida los manifiestos plugin.json de los 6 plugins base reales (perfil NewsCMS Estándar).
     * Distingue: incluido, predeterminado, activo por defecto y pendiente de configuración.
     */
    public function inspeccionarPluginsBase(string $perfil = self::PERFIL_ESTANDAR): array
    {
        if ($perfil !== self::PERFIL_ESTANDAR) {
            return [
                'ok'      => false,
                'plugins' => [],
                'errores' => ['Solo el perfil NewsCMS Estándar está habilitado en esta versión.'],
            ];
        }

        $plugins = [];
        $errores = [];

        foreach (self::PLUGINS_BASE as $idEsperado) {
            $dirPlugin = $this->dirRaiz . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . $idEsperado;
            $rutaJson = $dirPlugin . DIRECTORY_SEPARATOR . 'plugin.json';

            if (!is_dir($dirPlugin) || !is_file($rutaJson) || !is_readable($rutaJson)) {
                $errores[] = "Falta la carpeta o el manifiesto plugin.json del complemento base '{$idEsperado}'.";
                continue;
            }

            $raw = @file_get_contents($rutaJson);
            $manifiesto = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($manifiesto)) {
                $errores[] = "El manifiesto plugin.json de '{$idEsperado}' no es un JSON válido.";
                continue;
            }

            $validacion = $this->validarManifiestoPlugin($manifiesto, $dirPlugin, $idEsperado);
            if (!$validacion['ok']) {
                $errores[] = $validacion['mensaje'];
                continue;
            }

            $meta = $validacion['datos'];
            $pendienteConfig = array_key_exists($idEsperado, self::PLUGINS_PENDIENTES_CONFIGURACION);
            $activoDefecto = !$pendienteConfig
                && $perfil === self::PERFIL_ESTANDAR
                && in_array($idEsperado, self::PLUGINS_LOCALES_ACTIVABLES, true);

            $plugins[] = [
                'identificador'                   => $meta['identificador'],
                'nombre'                          => $meta['nombre'],
                'descripcion'                     => $meta['descripcion'],
                'version'                         => $meta['version'],
                'zona'                            => $meta['zona'],
                'archivo_js'                      => $meta['archivo_js'],
                'archivo_css'                     => $meta['archivo_css'],
                'incluido'                        => true,
                'es_predeterminado'               => 1,
                'requiere_credenciales_externas'  => $pendienteConfig,
                'pendiente_configuracion'         => $pendienteConfig,
                'motivo_pendiente'                => self::PLUGINS_PENDIENTES_CONFIGURACION[$idEsperado] ?? null,
                'activo_inicial'                  => $activoDefecto ? 1 : 0,
            ];
        }

        return [
            'ok'      => count($errores) === 0 && count($plugins) === count(self::PLUGINS_BASE),
            'plugins' => $plugins,
            'errores' => $errores,
        ];
    }

    /**
     * Lee y valida los manifiestos tema.json de los 4 temas base reales.
     * En NewsCMS, todos los temas con activo = 0 mantienen el diseño original (css/estilos.css).
     */
    public function inspeccionarTemasBase(?string $temaInicial = null): array
    {
        $temas = [];
        $errores = [];

        if ($temaInicial !== null && $temaInicial !== '' && !in_array($temaInicial, self::TEMAS_BASE, true)) {
            return [
                'ok'      => false,
                'temas'   => [],
                'errores' => ["El tema inicial seleccionado ('{$temaInicial}') no pertenece a los temas base autorizados."],
            ];
        }

        foreach (self::TEMAS_BASE as $idEsperado) {
            $dirTema = $this->dirRaiz . DIRECTORY_SEPARATOR . 'temas' . DIRECTORY_SEPARATOR . $idEsperado;
            $rutaJson = $dirTema . DIRECTORY_SEPARATOR . 'tema.json';

            if (!is_dir($dirTema) || !is_file($rutaJson) || !is_readable($rutaJson)) {
                $errores[] = "Falta la carpeta o el manifiesto tema.json del tema base '{$idEsperado}'.";
                continue;
            }

            $raw = @file_get_contents($rutaJson);
            $manifiesto = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($manifiesto)) {
                $errores[] = "El manifiesto tema.json de '{$idEsperado}' no es un JSON válido.";
                continue;
            }

            $validacion = $this->validarManifiestoTema($manifiesto, $dirTema, $idEsperado);
            if (!$validacion['ok']) {
                $errores[] = $validacion['mensaje'];
                continue;
            }

            $meta = $validacion['datos'];
            $rutaPlantilla = $this->dirRaiz . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'temas' . DIRECTORY_SEPARATOR . $idEsperado . '.js';

            $temas[] = [
                'identificador'    => $meta['identificador'],
                'nombre'           => $meta['nombre'],
                'descripcion'      => $meta['descripcion'],
                'version'          => $meta['version'],
                'archivo_css'      => $meta['archivo_css'],
                'tiene_plantilla'  => is_file($rutaPlantilla),
                'incluido'         => true,
                'es_predeterminado'=> 1,
                'activo_inicial'   => ($temaInicial !== null && $temaInicial === $idEsperado) ? 1 : 0,
            ];
        }

        return [
            'ok'             => count($errores) === 0 && count($temas) === count(self::TEMAS_BASE),
            'tema_activo'    => ($temaInicial !== null && $temaInicial !== '') ? $temaInicial : 'original',
            'usa_original'   => ($temaInicial === null || $temaInicial === ''),
            'temas'          => $temas,
            'errores'        => $errores,
        ];
    }

    // =========================================================================
    // 3. CHECKPOINTS Y VALIDACIÓN DE RECUPERACIÓN
    // =========================================================================

    /**
     * Construye un objeto de checkpoint limpio y verifica que no contenga credenciales.
     */
    public function construirDatosCheckpoint(
        string $estadoEtapa,
        string $modo,
        string $perfil,
        string $host,
        int $puerto,
        string $baseDatos,
        array $pasosCompletados = [],
        ?string $tokenInstalacion = null,
        ?string $huellaInstalacion = null,
        bool $bdCreadaPorInstalador = false,
        ?string $adminUsuario = null,
        ?string $adminCorreo = null
    ): array {
        if (!in_array($estadoEtapa, self::ORDEN_ETAPAS, true)) {
            throw new InvalidArgumentException("Estado de checkpoint no válido: {$estadoEtapa}");
        }
        if (!in_array($modo, [self::MODO_NUEVA, self::MODO_ADOPCION], true)) {
            throw new InvalidArgumentException("Modo de instalación no válido: {$modo}");
        }
        if ($perfil !== self::PERFIL_ESTANDAR) {
            throw new InvalidArgumentException("Perfil de instalación no soportado (solo se admite 'estandar'): {$perfil}");
        }

        $token = ($tokenInstalacion !== null && preg_match('/^[a-f0-9]{64}$/i', $tokenInstalacion))
            ? strtolower($tokenInstalacion)
            : bin2hex(random_bytes(32));

        $huella = ($huellaInstalacion !== null && preg_match('/^[a-f0-9]{64}$/i', $huellaInstalacion))
            ? strtolower($huellaInstalacion)
            : bin2hex(random_bytes(32));

        $pasosLimpios = array_values(array_unique(array_filter($pasosCompletados, 'is_string')));
        if ($bdCreadaPorInstalador && !in_array('bd_creada_por_instalador', $pasosLimpios, true)) {
            $pasosLimpios[] = 'bd_creada_por_instalador';
        }

        $datos = [
            'estado'                   => $estadoEtapa,
            'modo'                     => $modo,
            'perfil'                   => $perfil,
            'flujo'                    => 'diferido_v2',
            'token_instalacion'        => $token,
            'huella_instalacion'       => $huella,
            'host'                     => trim($host),
            'puerto'                   => $puerto,
            'bd_nombre'                => trim($baseDatos),
            'bd_creada_por_instalador' => $bdCreadaPorInstalador || in_array('bd_creada_por_instalador', $pasosLimpios, true),
            'pasos_completados'        => $pasosLimpios,
            'actualizado_en'           => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        if ($adminUsuario !== null && trim($adminUsuario) !== '') {
            $datos['admin_usuario'] = strtolower(trim($adminUsuario));
        }
        if ($adminCorreo !== null && trim($adminCorreo) !== '') {
            $datos['admin_correo'] = strtolower(trim($adminCorreo));
        }

        $this->asegurarCheckpointSinCredenciales($datos);
        return $datos;
    }

    /**
     * Consulta en solo lectura el progreso real confirmado en el checkpoint local.
     * Nunca simula porcentajes.
     */
    public function consultarProgresoActual(?string $baseDatosEsperada = null): array
    {
        $estadoGeneral = $this->estadoServicio->obtenerEstadoActual();

        if ($estadoGeneral === EstadoServicio::ESTADO_FINALIZADA) {
            return [
                'ok'                    => true,
                'estado_general'        => $estadoGeneral,
                'tiene_checkpoint'      => false,
                'corresponde_a_destino' => true,
                'flujo'                 => 'diferido_v2',
                'bd_nombre'             => null,
                'etapa_actual'          => 'finalizada',
                'pasos_completados'     => [
                    'bd_verificada',
                    'huella_registrada',
                    self::ETAPA_ESQUEMA_CREADO,
                    self::ETAPA_SEMILLAS_CARGADAS,
                    self::ETAPA_EXTENSIONES_REGISTRADAS,
                    'admin_creado',
                    'finalizada',
                ],
                'porcentaje_real'       => 100,
            ];
        }

        $checkpoint = $this->estadoServicio->leerCheckpoint();

        if ($checkpoint === null) {
            return [
                'ok'                    => true,
                'estado_general'        => $estadoGeneral,
                'tiene_checkpoint'      => false,
                'corresponde_a_destino' => false,
                'flujo'                 => null,
                'bd_nombre'             => null,
                'etapa_actual'          => null,
                'pasos_completados'     => [],
                'porcentaje_real'       => 0,
            ];
        }

        $bdCp = (string) ($checkpoint['bd_nombre'] ?? '');
        $flujoCp = (string) ($checkpoint['flujo'] ?? 'legado');
        $corresponde = ($flujoCp === 'diferido_v2')
            && ($baseDatosEsperada === null || $baseDatosEsperada === '' || strtolower($bdCp) === strtolower(trim($baseDatosEsperada)));

        $pasos = $checkpoint['pasos_completados'];
        $hitosPrincipales = [
            'bd_verificada',
            'huella_registrada',
            self::ETAPA_ESQUEMA_CREADO,
            self::ETAPA_SEMILLAS_CARGADAS,
            self::ETAPA_EXTENSIONES_REGISTRADAS,
            'admin_creado',
            'finalizada',
        ];
        $completados = 0;
        foreach ($hitosPrincipales as $hito) {
            if (in_array($hito, $pasos, true)) {
                $completados++;
            }
        }

        return [
            'ok'                       => true,
            'estado_general'           => $estadoGeneral,
            'tiene_checkpoint'         => true,
            'corresponde_a_destino'    => $corresponde,
            'flujo'                    => $flujoCp,
            'bd_nombre'                => $bdCp,
            'modo'                     => $checkpoint['modo'],
            'etapa_actual'             => $checkpoint['estado'],
            'bd_creada_por_instalador' => in_array('bd_creada_por_instalador', $pasos, true),
            'pasos_completados'        => $corresponde ? $pasos : [],
            'porcentaje_real'          => $corresponde ? (int) round(($completados / count($hitosPrincipales)) * 100) : 0,
            'destino'                  => [
                'host'       => $checkpoint['host'],
                'puerto'     => $checkpoint['puerto'],
                'base_datos' => $checkpoint['bd_nombre'],
            ],
            'actualizado_en'           => $checkpoint['actualizado_en'],
        ];
    }

    /**
     * Crea estrictamente una base de datos inexistente usando CREATE DATABASE (sin IF NOT EXISTS)
     * con utf8mb4 y utf8mb4_unicode_ci. Nunca ejecuta DROP DATABASE.
     * Si otro proceso la creó tras el diagnóstico (SQL 1007), detiene el proceso para reclasificarla.
     */
    public function crearBaseDatosEstricta(PDO $pdoServidor, string $baseDatos): array
    {
        $val = $this->baseDatosServicio->validarNombreBaseDatosSeguro($baseDatos);
        if (!$val['ok']) {
            return ['ok' => false, 'conflicto_1007' => false, 'mensaje' => $val['mensaje']];
        }
        $bdLimpia = $val['nombre'];

        if ($this->baseDatosServicio->existeBaseDatos($pdoServidor, $bdLimpia)) {
            return [
                'ok'             => false,
                'conflicto_1007' => true,
                'codigo_sql'     => 1007,
                'mensaje'        => 'Conflicto de creación: la base de datos ya existe tras el diagnóstico inicial. Vuelve a ejecutar Probar conexión para reclasificarla.',
            ];
        }

        try {
            $sqlCrear = "CREATE DATABASE `{$bdLimpia}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
            $pdoServidor->exec($sqlCrear);

            return [
                'ok'         => true,
                'base_datos' => $bdLimpia,
                'mensaje'    => "Base de datos '{$bdLimpia}' creada correctamente con utf8mb4.",
            ];
        } catch (PDOException $e) {
            $codigo = (int) ($e->errorInfo[1] ?? 0);
            if ($codigo === 1007) {
                return [
                    'ok'             => false,
                    'conflicto_1007' => true,
                    'codigo_sql'     => 1007,
                    'mensaje'        => 'Conflicto de creación (SQL 1007): otro proceso creó la base de datos antes de iniciar la instalación. Vuelve a ejecutar Probar conexión.',
                ];
            }
            if (in_array($codigo, [1044, 1045, 1142, 1227, 1290], true)) {
                return [
                    'ok'             => false,
                    'conflicto_1007' => false,
                    'codigo_sql'     => $codigo,
                    'mensaje'        => 'El usuario MySQL no tiene privilegios suficientes (CREATE) o el servidor está en modo solo lectura.',
                ];
            }
            return [
                'ok'             => false,
                'conflicto_1007' => false,
                'codigo_sql'     => $codigo,
                'mensaje'        => "No se pudo crear la base de datos (código SQL {$codigo}).",
            ];
        }
    }

    /**
     * Verifica en solo lectura si existe una instalación interrumpida recuperable
     * y determina la siguiente etapa pendiente.
     */
    public function evaluarRecuperacion(
        PDO $pdo,
        string $host,
        int $puerto,
        string $baseDatos
    ): array {
        if ($this->estadoServicio->debeBloquearInstalador()) {
            return [
                'recuperable' => false,
                'mensaje'     => 'NewsCMS ya se encuentra instalado y bloqueado.',
            ];
        }

        $checkpoint = $this->estadoServicio->leerCheckpoint();
        if ($checkpoint === null) {
            return [
                'recuperable' => false,
                'mensaje'     => 'No existe un checkpoint local válido para reanudar.',
            ];
        }

        $estadoBd = $this->baseDatosServicio->detectarEstadoBaseDatos($pdo, $baseDatos, $host, $puerto, $checkpoint);
        $clasificacion = $estadoBd['clasificacion'];

        // Caso A: se interrumpió antes de crear tablas (BD aún vacía, pero checkpoint en 'iniciada')
        if ($clasificacion === BaseDatosServicio::CLASIFICACION_VACIA && $checkpoint['estado'] === self::ETAPA_INICIADA) {
            $coincideDestino = strtolower(trim($host)) === strtolower(trim((string) ($checkpoint['host'] ?? '')))
                && $puerto === (int) ($checkpoint['puerto'] ?? 0)
                && $baseDatos === (string) ($checkpoint['bd_nombre'] ?? '');

            if (!$coincideDestino) {
                return [
                    'recuperable'   => false,
                    'clasificacion' => $clasificacion,
                    'mensaje'       => 'La base de datos vacía no coincide con el destino registrado en el checkpoint activo.',
                ];
            }

            return [
                'recuperable'     => true,
                'clasificacion'   => $clasificacion,
                'checkpoint'      => $checkpoint,
                'siguiente_etapa' => self::ETAPA_ESQUEMA_CREADO,
                'mensaje'         => 'Instalación interrumpida antes de crear tablas. Puede reanudarse desde la creación de configuracion y su huella.',
            ];
        }

        // Caso B: base parcial verificada por huella o pre-configuración
        if ($clasificacion === BaseDatosServicio::CLASIFICACION_PARCIAL_RECUPERABLE) {
            return [
                'recuperable'     => true,
                'clasificacion'   => $clasificacion,
                'checkpoint'      => $checkpoint,
                'siguiente_etapa' => $this->determinarSiguienteEtapa($checkpoint['estado']),
                'mensaje'         => 'Instalación parcial verificada por checkpoint y huella. Puede reanudarse de forma segura.',
            ];
        }

        // Caso C: las 17 tablas ya existen pero el instalador se interrumpió antes de archivos finales.
        // SOLO se acepta si configuracion.instalador_huella coincide criptográficamente con el checkpoint.
        if ($clasificacion === BaseDatosServicio::CLASIFICACION_NEWSCMS_RECONOCIDO) {
            $verif = $this->baseDatosServicio->validarCorrespondenciaCheckpoint(
                $pdo,
                $baseDatos,
                $host,
                $puerto,
                $checkpoint,
                $estadoBd['firma']
            );
            if ($verif['corresponde'] && ($verif['metodo'] ?? '') === 'huella_bd_y_destino') {
                return [
                    'recuperable'     => true,
                    'clasificacion'   => $clasificacion,
                    'checkpoint'      => $checkpoint,
                    'siguiente_etapa' => $this->determinarSiguienteEtapa($checkpoint['estado']),
                    'mensaje'         => 'Instalación incompleta verificada mediante huella en base de datos. Puede continuar en la etapa pendiente.',
                ];
            }
        }

        return [
            'recuperable'   => false,
            'clasificacion' => $clasificacion,
            'mensaje'       => 'La base de datos no corresponde con el checkpoint activo o contiene estructura ajena.',
        ];
    }

    // =========================================================================
    // 4. INSTALACIÓN NUEVA Y RECUPERACIÓN CONTROLADA
    // =========================================================================

    /**
     * Ejecuta una instalación nueva completa de base de datos (etapas 1 a 5)
     * exclusivamente sobre una base de datos clasificada como VACÍA.
     *
     * Nota: No escribe config/db_local.php ni config/instalacion.php (se completan en la fase final).
     */
    public function ejecutarInstalacionNueva(array $parametrosBd, array $opciones = []): array
    {
        if ($this->estadoServicio->debeBloquearInstalador()) {
            return ['ok' => false, 'mensaje' => 'El instalador está bloqueado porque NewsCMS ya está instalado.'];
        }

        $req = $this->requisitosServicio->verificarTodos();
        if (!$req['puede_continuar']) {
            return [
                'ok'          => false,
                'mensaje'     => 'El servidor no cumple los requisitos obligatorios para instalar NewsCMS.',
                'bloqueantes' => $req['bloqueantes'],
            ];
        }

        $modo = (string) ($opciones['modo'] ?? self::MODO_NUEVA);
        if ($modo !== self::MODO_NUEVA) {
            return ['ok' => false, 'mensaje' => 'Modo de operación inválido para instalación nueva.'];
        }

        $perfil = (string) ($opciones['perfil'] ?? self::PERFIL_ESTANDAR);
        if ($perfil !== self::PERFIL_ESTANDAR) {
            return ['ok' => false, 'mensaje' => 'Solo el perfil NewsCMS Estándar está disponible en esta versión.'];
        }

        $esquema = $this->analizarEsquemaAutorizado();
        if (!$esquema['ok']) {
            return ['ok' => false, 'mensaje' => $esquema['mensaje']];
        }

        // Fase 5.2 / 5.3: plugins y temas visuales son extensiones opcionales ZIP; no se exigen carpetas físicas
        $pluginsInfo = ['ok' => true, 'plugins' => [], 'errores' => []];
        $temasInfo = ['ok' => true, 'tema_activo' => 'original', 'temas' => [], 'errores' => []];

        // Conectar al servidor sin seleccionar BD primero y clasificar de forma estricta (anti-TOCTOU)
        $host = trim((string) ($parametrosBd['host'] ?? ''));
        $puerto = (int) ($parametrosBd['puerto'] ?? 3306);
        $usuario = (string) ($parametrosBd['usuario'] ?? '');
        $clave = (string) ($parametrosBd['clave'] ?? '');
        $baseDatos = trim((string) ($parametrosBd['base_datos'] ?? ''));

        if ($host === '' || $usuario === '' || $baseDatos === '') {
            return ['ok' => false, 'mensaje' => 'Debes indicar servidor, usuario y nombre de base de datos explícitamente.'];
        }

        $diagSrv = $this->baseDatosServicio->diagnosticarDestinoServidor($host, $puerto, $usuario, $clave, $baseDatos, null);
        if (!($diagSrv['ok'] ?? false)) {
            return ['ok' => false, 'mensaje' => $diagSrv['mensaje'] ?? 'No se pudo conectar con el servidor de base de datos.'];
        }

        $clasificacion = (string) ($diagSrv['clasificacion'] ?? '');
        $requiereCrearBd = ($clasificacion === BaseDatosServicio::CLASIFICACION_INEXISTENTE_CREABLE);

        // Fase 5.4: instalación exclusivamente nueva; rechazar cualquier base ya existente (vacía o con datos) antes de cualquier DDL
        if (!$requiereCrearBd) {
            $mensajeRechazo = ($clasificacion === BaseDatosServicio::CLASIFICACION_INEXISTENTE_SIN_PRIVILEGIO)
                ? (string) ($diagSrv['mensaje'] ?? 'El usuario MySQL no posee privilegios CREATE para crear la base de datos.')
                : "La base de datos «{$baseDatos}» ya existe en el servidor. NewsCMS solo permite instalación nueva sobre una base de datos inexistente; indica un nombre de base de datos disponible.";

            return [
                'ok'            => false,
                'clasificacion' => $clasificacion,
                'bd_existe'     => (bool) ($diagSrv['bd_existe'] ?? false),
                'mensaje'       => $mensajeRechazo,
            ];
        }

        // Etapa 1: registrar checkpoint inicial sin credenciales
        $checkpoint = $this->construirDatosCheckpoint(
            self::ETAPA_INICIADA,
            self::MODO_NUEVA,
            $perfil,
            $host,
            $puerto,
            $baseDatos,
            [],
            null,
            null,
            false
        );
        try {
            $this->guardarCheckpoint($checkpoint);
        } catch (Throwable) {
            return ['ok' => false, 'mensaje' => 'No se pudo escribir el checkpoint inicial en config/. Verifica permisos de escritura.'];
        }

        // Si la base no existe, crearla estrictamente (sin IF NOT EXISTS) y registrar bd_creada_por_instalador = true
        if ($requiereCrearBd) {
            try {
                $pdoSrv = $this->baseDatosServicio->conectarTemporal($host, $puerto, $usuario, $clave, null);
            } catch (Throwable) {
                @unlink($this->estadoServicio->obtenerRutaCheckpoint());
                return ['ok' => false, 'mensaje' => 'No se pudo abrir la conexión temporal al servidor MySQL para crear la base de datos.'];
            }

            $creacion = $this->crearBaseDatosEstricta($pdoSrv, $baseDatos);
            if (!$creacion['ok']) {
                // Limpiar checkpoint recién creado ya que no se ejecutó DDL sobre la BD
                @unlink($this->estadoServicio->obtenerRutaCheckpoint());
                return [
                    'ok'             => false,
                    'conflicto_1007' => (bool) ($creacion['conflicto_1007'] ?? false),
                    'mensaje'        => $creacion['mensaje'],
                ];
            }

            // Registrar atómicamente bd_creada_por_instalador = true antes de crear cualquier tabla
            try {
                $pasosConBd = $checkpoint['pasos_completados'];
                $pasosConBd[] = 'bd_creada_por_instalador';
                $checkpoint = $this->actualizarCheckpoint($checkpoint, self::ETAPA_INICIADA, $pasosConBd, true);
            } catch (Throwable) {
                return [
                    'ok'      => false,
                    'mensaje' => 'La base de datos fue creada pero no se pudo registrar bd_creada_por_instalador en el checkpoint. Deteniendo antes de crear tablas; se requiere recuperación manual o verificación explícita.',
                ];
            }
        }

        // Abrir conexión PDO asociada explícitamente a la base destino y revalidar anti-TOCTOU
        $conexion = $this->abrirConexionDesdeParametros($parametrosBd);
        if (!$conexion['ok']) {
            return $conexion;
        }

        /** @var PDO $pdo */
        $pdo = $conexion['pdo'];
        $firmaPreDdl = $this->baseDatosServicio->comprobarFirmaNewsCMS($pdo, $baseDatos);
        if ($firmaPreDdl['total_tablas'] !== 0) {
            return [
                'ok'            => false,
                'clasificacion' => BaseDatosServicio::CLASIFICACION_AJENA_INCOMPATIBLE,
                'mensaje'       => 'La base de datos destino ya contiene tablas antes de iniciar el esquema. Proceso detenido por seguridad para no sobrescribir datos.',
            ];
        }

        try {
            $pasosVerif = $checkpoint['pasos_completados'];
            $pasosVerif[] = 'bd_verificada';
            $checkpoint = $this->actualizarCheckpoint($checkpoint, self::ETAPA_INICIADA, $pasosVerif);
        } catch (Throwable) {
            return ['ok' => false, 'mensaje' => 'No se pudo actualizar el checkpoint tras verificar la base de datos destino.'];
        }

        return $this->ejecutarEtapasInstalacion(
            $pdo,
            $baseDatos,
            $checkpoint,
            $esquema,
            $pluginsInfo,
            $temasInfo,
            is_array($opciones['config_portal'] ?? null) ? $opciones['config_portal'] : []
        );
    }

    /**
     * Reanuda de forma controlada una instalación interrumpida cuyo checkpoint
     * coincide criptográficamente con la base de datos destino.
     */
    public function reanudarInstalacion(array $parametrosBd, array $opciones = []): array
    {
        if ($this->estadoServicio->debeBloquearInstalador()) {
            return ['ok' => false, 'mensaje' => 'El instalador está bloqueado porque NewsCMS ya está instalado.'];
        }

        $conexion = $this->abrirConexionDesdeParametros($parametrosBd);
        if (!$conexion['ok']) {
            return $conexion;
        }

        /** @var PDO $pdo */
        $pdo = $conexion['pdo'];
        $host = $conexion['host'];
        $puerto = $conexion['puerto'];
        $baseDatos = $conexion['base_datos'];

        $eval = $this->evaluarRecuperacion($pdo, $host, $puerto, $baseDatos);
        if (!$eval['recuperable']) {
            return [
                'ok'            => false,
                'clasificacion' => $eval['clasificacion'] ?? null,
                'mensaje'       => $eval['mensaje'],
            ];
        }

        $checkpoint = $eval['checkpoint'];
        $perfil = self::PERFIL_ESTANDAR;
        if (($checkpoint['perfil'] ?? self::PERFIL_ESTANDAR) !== self::PERFIL_ESTANDAR) {
            return ['ok' => false, 'mensaje' => 'El checkpoint pertenece a un perfil no soportado en esta versión.'];
        }
        $esquema = $this->analizarEsquemaAutorizado();
        if (!$esquema['ok']) {
            return ['ok' => false, 'mensaje' => $esquema['mensaje']];
        }

        // Fase 5.2 / 5.3: no exigir plugins ni temas físicos al reanudar una instalación nueva
        $pluginsInfo = ['ok' => true, 'plugins' => [], 'errores' => []];
        $temasInfo = ['ok' => true, 'tema_activo' => 'original', 'temas' => [], 'errores' => []];

        return $this->ejecutarEtapasInstalacion(
            $pdo,
            $baseDatos,
            $checkpoint,
            $esquema,
            $pluginsInfo,
            $temasInfo,
            is_array($opciones['config_portal'] ?? null) ? $opciones['config_portal'] : []
        );
    }

    // =========================================================================
    // 5. ADOPCIÓN CONSERVADORA (100% SOLO LECTURA EN FASE 1B)
    // =========================================================================

    /**
     * Finaliza una instalación nueva de forma idempotente (Fase 3C):
     * 1) Valida conexión, checkpoint pendiente_archivos_finales y huella con hash_equals().
     * 2) Valida portal y primer administrador (creando o reutilizando vía password_verify()).
     * 3) Actualiza configuracion del portal en transacción PDO.
     * 4) Escribe y verifica atómicamente config/db_local.php y config/instalacion.php.
     * 5) Solo tras confirmar EstadoServicio::estaInstalado() === true, elimina instalador_huella y checkpoint.
     */
    public function finalizarInstalacionNueva(
        array $parametrosBd,
        array $datosPortal,
        array $datosAdmin
    ): array {
        if ($this->estadoServicio->debeBloquearInstalador()) {
            return ['ok' => false, 'bloqueado' => true, 'mensaje' => 'El instalador está bloqueado porque NewsCMS ya está instalado.'];
        }

        // 1. Validar checkpoint pendiente_archivos_finales
        $checkpoint = $this->estadoServicio->leerCheckpoint();
        if (
            $checkpoint === null ||
            ($checkpoint['modo'] ?? '') !== self::MODO_NUEVA ||
            ($checkpoint['estado'] ?? '') !== self::ETAPA_PENDIENTE_ARCHIVOS
        ) {
            return [
                'ok'      => false,
                'mensaje' => 'No existe una instalación nueva en estado pendiente_archivos_finales lista para finalizar.',
            ];
        }

        // 2. Validar conexión definitiva y correspondencia criptográfica (huella)
        $conexion = $this->abrirConexionDesdeParametros($parametrosBd);
        if (!$conexion['ok']) {
            return $conexion;
        }

        /** @var PDO $pdo */
        $pdo = $conexion['pdo'];
        $host = $conexion['host'];
        $puerto = $conexion['puerto'];
        $baseDatos = $conexion['base_datos'];
        $usuarioBd = (string) ($parametrosBd['usuario'] ?? '');
        $claveBd = (string) ($parametrosBd['clave'] ?? '');

        $verifCp = $this->baseDatosServicio->validarCorrespondenciaCheckpoint($pdo, $baseDatos, $host, $puerto, $checkpoint);
        if (!$verifCp['corresponde'] || ($verifCp['metodo'] ?? '') !== 'huella_bd_y_destino') {
            return [
                'ok'      => false,
                'mensaje' => $verifCp['motivo'] ?? 'No se pudo verificar la huella criptográfica de esta instalación.',
            ];
        }

        // 3. Validar datos del portal y del primer administrador
        $valPortal = $this->validarDatosPortalFinal($datosPortal);
        if (!$valPortal['ok']) {
            return ['ok' => false, 'mensaje' => $valPortal['mensaje']];
        }

        $valAdmin = $this->validarDatosAdministrador($datosAdmin);
        if (!$valAdmin['ok']) {
            return ['ok' => false, 'mensaje' => $valAdmin['mensaje']];
        }

        $metaAdminCp = $this->leerMetadatosAdminCheckpoint();

        // 4 y 5. Insertar o reutilizar administrador + actualizar configuracion en transacción PDO
        try {
            $pdo->beginTransaction();

            $resAdmin = $this->crearOVerificarPrimerAdministrador($pdo, $valAdmin['datos'], $metaAdminCp);
            if (!$resAdmin['ok']) {
                $pdo->rollBack();
                return ['ok' => false, 'mensaje' => $resAdmin['mensaje']];
            }

            $this->actualizarConfiguracionPortalSiCambio($pdo, $valPortal['datos']);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [
                'ok'          => false,
                'recuperable' => true,
                'mensaje'     => $this->sanitizarMensajeError($e),
            ];
        }

        // Registrar subpaso admin_creado + identidad normalizada (NUNCA contraseña ni hash) en checkpoint
        try {
            $pasos = $checkpoint['pasos_completados'];
            if (!in_array('admin_creado', $pasos, true)) {
                $pasos[] = 'admin_creado';
            }
            $checkpoint = $this->actualizarCheckpoint(
                $checkpoint,
                self::ETAPA_PENDIENTE_ARCHIVOS,
                $pasos,
                null,
                $resAdmin['admin_usuario'],
                $resAdmin['admin_correo']
            );
        } catch (Throwable) {
            // Continuar: la cuenta ya quedó verificable mediante la huella de instalación si se reintenta
        }

        // 7-14. Escritura atómica y verificación estricta de db_local.php e instalacion.php
        $escritura = $this->escribirYVerificarArchivosFinales(
            $host,
            $puerto,
            $baseDatos,
            $usuarioBd,
            $claveBd,
            self::MODO_NUEVA
        );

        if (!$escritura['ok']) {
            // NO eliminar checkpoint ni huella; permitir reintento idempotente
            return [
                'ok'             => false,
                'recuperable'    => true,
                'admin_creado'   => true,
                'admin_reutilizado' => (bool) $resAdmin['reutilizado'],
                'mensaje'        => $escritura['mensaje'],
            ];
        }

        // 15. Limpiar instalador_huella y checkpoint SOLO después de confirmar EstadoServicio === finalizada
        try {
            $this->eliminarHuellaInstalacion($pdo);
        } catch (Throwable) {
            // No bloquear el cierre si la instalación ya fue confirmada
        }
        @unlink($this->estadoServicio->obtenerRutaCheckpoint());

        return [
            'ok'                => true,
            'modo'              => self::MODO_NUEVA,
            'estado'            => EstadoServicio::ESTADO_FINALIZADA,
            'bloqueado'         => true,
            'admin_reutilizado' => (bool) $resAdmin['reutilizado'],
            'mensaje'           => 'Instalación de NewsCMS finalizada correctamente. El instalador ha quedado bloqueado por seguridad.',
        ];
    }

    /**
     * Formaliza la adopción de una instalación existente de NewsCMS con CERO escrituras SQL (Fase 3C):
     * 1) Valida firma NewsCMS y existencia de al menos un administrador activo.
     * 2) Verifica identidad de un administrador existente mediante password_verify().
     * 3) Escribe y verifica atómicamente config/db_local.php y config/instalacion.php (modo = adopcion).
     * 4) No ejecuta ninguna sentencia SQL de escritura ni modifica datos históricos.
     */
    public function finalizarAdopcion(array $parametrosBd, array $credencialesAdminExistente): array
    {
        if ($this->estadoServicio->debeBloquearInstalador()) {
            return ['ok' => false, 'bloqueado' => true, 'mensaje' => 'El instalador está bloqueado porque NewsCMS ya está instalado.'];
        }

        $prep = $this->prepararAdopcionConservadora($parametrosBd);
        if (!($prep['ok'] ?? false)) {
            return $prep;
        }

        $identificador = trim((string) ($credencialesAdminExistente['identificador'] ?? ''));
        $contrasena = (string) ($credencialesAdminExistente['contrasena'] ?? '');
        if ($identificador === '' || $contrasena === '') {
            return [
                'ok'                    => false,
                'modo'                  => self::MODO_ADOPCION,
                'escrituras_ejecutadas' => 0,
                'mensaje'               => 'Ingresa el usuario o correo y la contraseña de un administrador activo existente para autorizar la adopción.',
            ];
        }

        $conexion = $this->abrirConexionDesdeParametros($parametrosBd);
        if (!$conexion['ok']) {
            return $conexion;
        }

        /** @var PDO $pdo */
        $pdo = $conexion['pdo'];
        $host = $conexion['host'];
        $puerto = $conexion['puerto'];
        $baseDatos = $conexion['base_datos'];
        $usuarioBd = (string) ($parametrosBd['usuario'] ?? '');
        $claveBd = (string) ($parametrosBd['clave'] ?? '');

        // Verificar administrador activo existente mediante password_verify() (solo lectura)
        $stmt = $pdo->prepare(
            "SELECT id, nombre, usuario, correo, contrasena
             FROM usuarios
             WHERE rol = 'administrador'
               AND estado = 'activo'
               AND (LOWER(usuario) = LOWER(?) OR LOWER(correo) = LOWER(?))
             LIMIT 1"
        );
        $stmt->execute([$identificador, $identificador]);
        $admin = $stmt->fetch();

        if (!$admin || !is_string($admin['contrasena'] ?? null) || !password_verify($contrasena, $admin['contrasena'])) {
            return [
                'ok'                    => false,
                'modo'                  => self::MODO_ADOPCION,
                'escrituras_ejecutadas' => 0,
                'mensaje'               => 'Las credenciales del administrador existente no son válidas. No se formalizó la adopción.',
            ];
        }

        // Escribir y verificar atómicamente config/db_local.php y config/instalacion.php (cero escrituras SQL)
        $escritura = $this->escribirYVerificarArchivosFinales(
            $host,
            $puerto,
            $baseDatos,
            $usuarioBd,
            $claveBd,
            self::MODO_ADOPCION
        );

        if (!$escritura['ok']) {
            return [
                'ok'                    => false,
                'modo'                  => self::MODO_ADOPCION,
                'recuperable'           => true,
                'escrituras_ejecutadas' => 0,
                'mensaje'               => $escritura['mensaje'],
            ];
        }

        return [
            'ok'                    => true,
            'modo'                  => self::MODO_ADOPCION,
            'estado'                => EstadoServicio::ESTADO_FINALIZADA,
            'bloqueado'             => true,
            'escrituras_ejecutadas' => 0,
            'resumen'               => $prep['resumen'] ?? null,
            'mensaje'               => 'Adopción formalizada correctamente con 0 escrituras SQL. Todos los datos existentes se conservan intactos y el instalador ha quedado bloqueado.',
        ];
    }

    /**
     * Valida los campos obligatorios del primer administrador siguiendo exactamente php/usuarios.php.
     */
    public function validarDatosAdministrador(array $datos): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $usuario = trim((string) ($datos['usuario'] ?? ''));
        $correo = strtolower(trim((string) ($datos['correo'] ?? '')));
        $contrasena = (string) ($datos['contrasena'] ?? '');
        $confirmar = (string) ($datos['confirmar_contrasena'] ?? '');

        if ($nombre === '' || mb_strlen($nombre) > 120) {
            return ['ok' => false, 'mensaje' => 'El nombre completo del administrador es obligatorio (máximo 120 caracteres).'];
        }
        if (strip_tags($nombre) !== $nombre) {
            return ['ok' => false, 'mensaje' => 'El nombre completo no puede contener etiquetas HTML.'];
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $usuario)) {
            return ['ok' => false, 'mensaje' => 'El nombre de usuario debe tener entre 3 y 60 caracteres (letras, números, punto, guion o guion bajo).'];
        }
        if ($correo === '' || mb_strlen($correo) > 150 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'mensaje' => 'Ingresa un correo electrónico válido para el administrador (máximo 150 caracteres).'];
        }
        if (mb_strlen($contrasena) < 10) {
            return ['ok' => false, 'mensaje' => 'La contraseña del administrador debe tener al menos 10 caracteres.'];
        }
        if ($contrasena !== $confirmar) {
            return ['ok' => false, 'mensaje' => 'Las contraseñas del administrador no coinciden.'];
        }

        return [
            'ok'    => true,
            'datos' => [
                'nombre'     => $nombre,
                'usuario'    => $usuario,
                'correo'     => $correo,
                'contrasena' => $contrasena,
            ],
        ];
    }

    /**
     * Prepara y valida una adopción conservadora en modo estrictamente de solo lectura (Fase 3B).
     * Exige firma NewsCMS válida y al menos un administrador activo; ejecuta 0 escrituras SQL.
     * No escribe config/db_local.php ni config/instalacion.php (reservado para Fase 3C).
     */
    public function prepararAdopcionConservadora(array $parametrosBd): array
    {
        $diag = $this->diagnosticarAdopcion($parametrosBd);
        if (!($diag['ok'] ?? false)) {
            return $diag;
        }

        $adminsActivos = (int) ($diag['resumen']['administradores_activos'] ?? 0);
        if ($adminsActivos < 1) {
            return [
                'ok'                    => false,
                'modo'                  => self::MODO_ADOPCION,
                'solo_lectura'          => true,
                'escrituras_ejecutadas' => 0,
                'clasificacion'         => $diag['clasificacion'],
                'resumen'               => $diag['resumen'],
                'advertencias'          => $diag['advertencias'],
                'mensaje'               => 'La adopción conservadora requiere al menos un usuario administrador activo en la tabla usuarios. Activa un administrador antes de formalizar la adopción.',
            ];
        }

        return [
            'ok'                    => true,
            'modo'                  => self::MODO_ADOPCION,
            'estado'                => self::ETAPA_PENDIENTE_ARCHIVOS,
            'solo_lectura'          => true,
            'escrituras_ejecutadas' => 0,
            'clasificacion'         => $diag['clasificacion'],
            'base_datos'            => $diag['base_datos'],
            'resumen'               => $diag['resumen'],
            'estructura'            => $diag['estructura'],
            'advertencias'          => $diag['advertencias'],
            'mensaje'               => 'Adopción conservadora validada con 0 escrituras SQL. Todos los registros (incluido tema_demostracion) se conservan intactos. Lista para formalización de archivos en Fase 3C.',
        ];
    }

    /**
     * Diagnostica una instalación existente de NewsCMS en modo estrictamente de solo lectura.
     *
     * Garantías absolutas:
     * - No ejecuta sql/newscms.sql ni migraciones.
     * - No inserta, actualiza ni elimina ningún registro en la base de datos.
     * - No crea ni modifica archivos ni directorios.
     * - Rechaza bases vacías, parciales o ajenas.
     */
    public function diagnosticarAdopcion(array $parametrosBd): array
    {
        if ($this->estadoServicio->debeBloquearInstalador()) {
            return ['ok' => false, 'mensaje' => 'El instalador está bloqueado porque NewsCMS ya está instalado.'];
        }

        $conexion = $this->abrirConexionDesdeParametros($parametrosBd);
        if (!$conexion['ok']) {
            return $conexion;
        }

        /** @var PDO $pdo */
        $pdo = $conexion['pdo'];
        $host = $conexion['host'];
        $puerto = $conexion['puerto'];
        $baseDatos = $conexion['base_datos'];

        return $this->diagnosticarAdopcionConPdo($pdo, $baseDatos, $host, $puerto);
    }

    /**
     * Variante de solo lectura que opera sobre una conexión PDO ya abierta.
     */
    public function diagnosticarAdopcionConPdo(
        PDO $pdo,
        string $baseDatos,
        string $host = '',
        int $puerto = 3306
    ): array {
        $diagnosticoBd = $this->baseDatosServicio->detectarEstadoBaseDatos($pdo, $baseDatos, $host, $puerto, null);

        if ($diagnosticoBd['clasificacion'] !== BaseDatosServicio::CLASIFICACION_NEWSCMS_RECONOCIDO) {
            return [
                'ok'                   => false,
                'modo'                 => self::MODO_ADOPCION,
                'solo_lectura'         => true,
                'escrituras_ejecutadas'=> 0,
                'clasificacion'        => $diagnosticoBd['clasificacion'],
                'mensaje'              => $diagnosticoBd['clasificacion'] === BaseDatosServicio::CLASIFICACION_VACIA
                    ? 'La base de datos está vacía; utiliza el modo de instalación nueva.'
                    : 'No se reconoció una instalación válida de NewsCMS. La adopción solo está permitida sobre bases de datos NewsCMS verificadas.',
                'firma'                => $diagnosticoBd['firma'],
            ];
        }

        $conteos = $diagnosticoBd['resumen']['conteos'] ?? [];
        $firma = $diagnosticoBd['firma'];
        $advertencias = [];

        // Verificar administradores activos (solo lectura)
        $adminsActivos = 0;
        try {
            $adminsActivos = (int) $pdo->query(
                "SELECT COUNT(*) FROM usuarios WHERE rol = 'administrador' AND estado = 'activo'"
            )->fetchColumn();
            if ($adminsActivos === 0) {
                $advertencias[] = 'No se detectó ningún usuario administrador activo en la tabla usuarios.';
            }
        } catch (PDOException) {
            $advertencias[] = 'No se pudo consultar el conteo de administradores activos.';
        }

        // Verificar tablas complementarias faltantes o columnas opcionales (sin ejecutar migraciones)
        if (!empty($firma['complementarias_faltantes'])) {
            $advertencias[] = 'Faltan tablas complementarias opcionales: ' . implode(', ', $firma['complementarias_faltantes']) . '.';
        }
        if (!empty($firma['migraciones_opcionales_pendientes'])) {
            $advertencias[] = 'Columnas opcionales aún no aplicadas: ' . implode(', ', $firma['migraciones_opcionales_pendientes']) . ' (no se modificó la base de datos).';
        }

        // Inspeccionar plugins registrados y verificar archivos físicos (solo lectura)
        $pluginsActivos = 0;
        try {
            $filasPlugins = $pdo->query('SELECT identificador, nombre, activo, archivo_js FROM complementos ORDER BY id ASC')->fetchAll();
            foreach ($filasPlugins as $pl) {
                if ((int) ($pl['activo'] ?? 0) === 1) {
                    $pluginsActivos++;
                }
                $idPl = (string) ($pl['identificador'] ?? '');
                $jsPl = (string) ($pl['archivo_js'] ?? 'principal.js');
                if ($idPl !== '' && !is_file($this->dirRaiz . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . $idPl . DIRECTORY_SEPARATOR . $jsPl)) {
                    $advertencias[] = "El complemento registrado '{$idPl}' no tiene su archivo físico en plugins/{$idPl}/{$jsPl}.";
                }
            }
        } catch (PDOException) {
            $advertencias[] = 'No se pudo inspeccionar el estado detallado de complementos.';
        }

        // Inspeccionar temas registrados y verificar archivos físicos (solo lectura)
        $temaActivo = 'original';
        try {
            $filasTemas = $pdo->query('SELECT identificador, nombre, activo, archivo_css FROM temas ORDER BY id ASC')->fetchAll();
            foreach ($filasTemas as $tm) {
                $idTm = (string) ($tm['identificador'] ?? '');
                $cssTm = (string) ($tm['archivo_css'] ?? 'tema.css');
                if ((int) ($tm['activo'] ?? 0) === 1) {
                    $temaActivo = $idTm;
                }
                if ($idTm !== '' && !is_file($this->dirRaiz . DIRECTORY_SEPARATOR . 'temas' . DIRECTORY_SEPARATOR . $idTm . DIRECTORY_SEPARATOR . $cssTm)) {
                    $advertencias[] = "El tema registrado '{$idTm}' no cuenta con carpeta/CSS físico en temas/{$idTm}/{$cssTm} (se conservará sin borrar registros).";
                }
            }
        } catch (PDOException) {
            $advertencias[] = 'No se pudo inspeccionar el estado detallado de temas.';
        }

        // Verificar directorio uploads/ (solo lectura)
        $dirUploads = $this->dirRaiz . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($dirUploads)) {
            $advertencias[] = 'El directorio uploads/ no existe en la raíz del proyecto.';
        }

        $estructuraCompleta = count($firma['nucleo_faltantes']) === 0
            && count($firma['columnas_faltantes']) === 0
            && count($firma['complementarias_faltantes']) === 0;

        return [
            'ok'                    => true,
            'modo'                  => self::MODO_ADOPCION,
            'solo_lectura'          => true,
            'escrituras_ejecutadas' => 0,
            'clasificacion'         => $diagnosticoBd['clasificacion'],
            'base_datos'            => $baseDatos,
            'resumen'               => [
                'noticias'                => (int) ($conteos['noticias'] ?? 0),
                'usuarios'                => (int) ($conteos['usuarios'] ?? 0),
                'administradores_activos' => $adminsActivos,
                'categorias'              => (int) ($conteos['categorias'] ?? 0),
                'etiquetas'               => (int) ($conteos['etiquetas'] ?? 0),
                'plugins'                 => (int) ($conteos['complementos'] ?? 0),
                'plugins_activos'         => $pluginsActivos,
                'temas'                   => (int) ($conteos['temas'] ?? 0),
                'tema_activo'             => $temaActivo,
                'comentarios'             => (int) ($conteos['comentarios'] ?? 0),
                'suscriptores_newsletter' => (int) ($conteos['suscriptores_newsletter'] ?? 0),
            ],
            'estructura'            => [
                'estado'                            => $estructuraCompleta ? 'completa' : 'valida_con_pendientes',
                'total_tablas'                      => (int) $firma['total_tablas'],
                'es_firma_valida'                   => (bool) $firma['es_firma_valida'],
                'complementarias_faltantes'         => $firma['complementarias_faltantes'],
                'migraciones_opcionales_pendientes' => $firma['migraciones_opcionales_pendientes'],
            ],
            'advertencias'          => $advertencias,
            'mensaje'               => 'Instalación existente de NewsCMS reconocida correctamente en modo de solo lectura. Ningún dato fue modificado.',
        ];
    }

    // =========================================================================
    // 6. EJECUCIÓN INTERNA DE ETAPAS DE INSTALACIÓN NUEVA
    // =========================================================================

    private function ejecutarEtapasInstalacion(
        PDO $pdo,
        string $baseDatos,
        array $checkpoint,
        array $esquema,
        array $pluginsInfo,
        array $temasInfo,
        array $configPortal
    ): array {
        $pasos = $checkpoint['pasos_completados'];
        $huella = $checkpoint['huella_instalacion'];
        $resumenEtapas = [];

        try {
            // -----------------------------------------------------------------
            // ETAPA 2: CREAR configuracion + HUELLA PRIMERO, LUEGO LAS 16 TABLAS RESTANTES
            // (DDL con confirmaciones implícitas en MySQL/MariaDB)
            // -----------------------------------------------------------------
            $firmaActual = $this->baseDatosServicio->comprobarFirmaNewsCMS($pdo, $baseDatos);
            $esquemaRealCompleto = $firmaActual['es_firma_valida'] && $firmaActual['total_tablas'] >= 17;

            if (!in_array(self::ETAPA_ESQUEMA_CREADO, $pasos, true) || !$esquemaRealCompleto) {
                $ddlOrdenado = $esquema['ddl_ordenado'] ?? $esquema['ddl'];
                if (count($ddlOrdenado) !== 17 || strtolower((string) ($ddlOrdenado[0]['tabla'] ?? '')) !== 'configuracion') {
                    throw new RuntimeException('No se pudo preparar la secuencia segura con la tabla configuracion en primer lugar.');
                }

                // 2.1 Crear tabla configuracion primero (0 claves foráneas)
                $pdo->exec($ddlOrdenado[0]['sql']);

                // 2.2 Registrar inmediatamente la huella interna instalador_huella y verificarla con hash_equals()
                $stmtHuella = $pdo->prepare(
                    'INSERT INTO configuracion (clave, valor) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
                );
                $stmtHuella->execute([self::CLAVE_HUELLA_BD, $huella]);

                $stmtVerifHuella = $pdo->prepare('SELECT valor FROM configuracion WHERE clave = ? LIMIT 1');
                $stmtVerifHuella->execute([self::CLAVE_HUELLA_BD]);
                $huellaGuardada = (string) $stmtVerifHuella->fetchColumn();
                if (!hash_equals(strtolower($huella), strtolower(trim($huellaGuardada)))) {
                    throw new RuntimeException('No se pudo verificar la huella interna de instalación en configuracion.');
                }

                if (!in_array('huella_registrada', $pasos, true)) {
                    $pasos[] = 'huella_registrada';
                    $checkpoint = $this->actualizarCheckpoint($checkpoint, self::ETAPA_INICIADA, $pasos);
                }

                // 2.3 Crear las 16 tablas restantes respetando intacto el orden referencial de sql/newscms.sql
                $tablasCreadas = 1;
                for ($i = 1, $totalDdl = count($ddlOrdenado); $i < $totalDdl; $i++) {
                    $pdo->exec($ddlOrdenado[$i]['sql']);
                    $tablasCreadas++;
                }

                // 2.4 Asegurar columna es_predeterminado en complementos y temas
                $this->asegurarColumnaPredeterminado($pdo, $baseDatos, 'complementos');
                $this->asegurarColumnaPredeterminado($pdo, $baseDatos, 'temas');

                // 2.5 Verificar que las 17 tablas estén presentes
                $firmaPost = $this->baseDatosServicio->comprobarFirmaNewsCMS($pdo, $baseDatos);
                if (!$firmaPost['es_firma_valida'] || $firmaPost['total_tablas'] < 17) {
                    throw new RuntimeException('La verificación posterior a la creación del esquema no encontró las 17 tablas esperadas.');
                }

                $pasos[] = self::ETAPA_ESQUEMA_CREADO;
                $checkpoint = $this->actualizarCheckpoint($checkpoint, self::ETAPA_ESQUEMA_CREADO, $pasos);
                $resumenEtapas['esquema'] = [
                    'tablas_procesadas'     => $tablasCreadas,
                    'total_tablas_bd'       => $firmaPost['total_tablas'],
                    'huella_registrada_en'  => 'configuracion.' . self::CLAVE_HUELLA_BD,
                ];
            }

            // -----------------------------------------------------------------
            // ETAPA 3: CARGAR SEMILLAS REALES (DML dentro de transacción PDO)
            // -----------------------------------------------------------------
            $semillasRealesCompletas = $this->verificarSemillasPresentes($pdo);
            if (!in_array(self::ETAPA_SEMILLAS_CARGADAS, $pasos, true) || !$semillasRealesCompletas) {
                $pdo->beginTransaction();

                foreach ($esquema['semillas'] as $itemSeed) {
                    $pdo->exec($itemSeed['sql']);
                }

                $this->aplicarConfiguracionPortalInicial($pdo, $configPortal);

                $totalCat = (int) $pdo->query('SELECT COUNT(*) FROM categorias')->fetchColumn();
                $totalCfgPublicas = $this->contarConfiguracionesPublicas($pdo);
                $totalPerm = (int) $pdo->query('SELECT COUNT(*) FROM permisos_roles')->fetchColumn();

                if ($totalCat < 5 || $totalCfgPublicas < 5 || $totalPerm < 39) {
                    throw new RuntimeException(
                        "Verificación de semillas incompleta (categorias={$totalCat}, configuracion_publica={$totalCfgPublicas}, permisos_roles={$totalPerm})."
                    );
                }

                $pdo->commit();

                $pasos[] = self::ETAPA_SEMILLAS_CARGADAS;
                $checkpoint = $this->actualizarCheckpoint($checkpoint, self::ETAPA_SEMILLAS_CARGADAS, $pasos);
                $resumenEtapas['semillas'] = [
                    'categorias'            => $totalCat,
                    'configuracion_publica' => $totalCfgPublicas,
                    'permisos_roles'        => $totalPerm,
                ];
            }

            // -----------------------------------------------------------------
            // ETAPA 4: VERIFICAR NÚCLEO SIN EXTENSIONES PREINSTALADAS
            // (Fase 5.2 / 5.3: 0 plugins y 0 temas registrados; diseño original activo)
            // -----------------------------------------------------------------
            $extensionesRealesCompletas = $this->verificarExtensionesPresentes($pdo);
            if (!in_array(self::ETAPA_EXTENSIONES_REGISTRADAS, $pasos, true) || !$extensionesRealesCompletas) {
                if (!$extensionesRealesCompletas) {
                    throw new RuntimeException(
                        'Las tablas de extensiones (complementos/temas) deben permanecer vacías en una instalación nueva del núcleo.'
                    );
                }

                $pasos[] = self::ETAPA_EXTENSIONES_REGISTRADAS;
                $checkpoint = $this->actualizarCheckpoint($checkpoint, self::ETAPA_EXTENSIONES_REGISTRADAS, $pasos);
                $resumenEtapas['extensiones'] = [
                    'plugins_nuevos'   => 0,
                    'plugins_opcional' => true,
                    'temas_nuevos'     => 0,
                    'temas_opcional'   => true,
                    'tema_activo'      => 'original',
                ];
            }

            // -----------------------------------------------------------------
            // ETAPA 5: MARCAR LISTO PARA ARCHIVOS FINALES (Fase posterior)
            // -----------------------------------------------------------------
            if (!in_array(self::ETAPA_PENDIENTE_ARCHIVOS, $pasos, true)) {
                $pasos[] = self::ETAPA_PENDIENTE_ARCHIVOS;
            }
            $checkpoint = $this->actualizarCheckpoint($checkpoint, self::ETAPA_PENDIENTE_ARCHIVOS, $pasos);

            return [
                'ok'           => true,
                'modo'         => self::MODO_NUEVA,
                'estado'       => self::ETAPA_PENDIENTE_ARCHIVOS,
                'checkpoint'   => $checkpoint,
                'etapas'       => $resumenEtapas,
                'mensaje'      => 'Base de datos, semillas y extensiones inicializadas correctamente. Pendiente creación de usuario administrador y archivos finales.',
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return [
                'ok'          => false,
                'estado'      => $checkpoint['estado'] ?? self::ETAPA_INICIADA,
                'recuperable' => true,
                'mensaje'     => $this->sanitizarMensajeError($e),
            ];
        }
    }

    /**
     * Orquesta la instalación nueva completa en la Etapa 6 (creación diferida):
     * 1) Valida portal y administrador antes de tocar MariaDB.
     * 2) Crea la base de datos (sin IF NOT EXISTS), 17 tablas, semillas y verifica 0 plugins / 0 temas (o reanuda checkpoint de este mismo destino).
     * 3) Crea el primer administrador con password_hash(), guarda la configuración definitiva y escribe db_local.php + instalacion.php.
     * 4) Marca NewsCMS como instalado y bloquea definitivamente el instalador.
     */
    public function ejecutarInstalacionCompletaDiferida(
        array $parametrosBd,
        array $datosPortal,
        array $datosAdmin
    ): array {
        if ($this->estadoServicio->debeBloquearInstalador()) {
            return [
                'ok'        => true,
                'estado'    => EstadoServicio::ESTADO_FINALIZADA,
                'bloqueado' => true,
                'mensaje'   => 'NewsCMS ya se encuentra instalado y el instalador está bloqueado.',
            ];
        }

        $valPortal = $this->validarDatosPortalFinal($datosPortal);
        if (!$valPortal['ok']) {
            return ['ok' => false, 'mensaje' => $valPortal['mensaje']];
        }

        $valAdmin = $this->validarDatosAdministrador($datosAdmin);
        if (!$valAdmin['ok']) {
            return ['ok' => false, 'mensaje' => $valAdmin['mensaje']];
        }

        $baseDatos = trim((string) ($parametrosBd['base_datos'] ?? ''));
        $progreso = $this->consultarProgresoActual($baseDatos);

        $esMismoDestinoDiferido = ($progreso['tiene_checkpoint'] ?? false)
            && ($progreso['corresponde_a_destino'] ?? false)
            && ($progreso['flujo'] ?? '') === 'diferido_v2';

        if (!$esMismoDestinoDiferido || ($progreso['etapa_actual'] ?? '') !== self::ETAPA_PENDIENTE_ARCHIVOS) {
            if ($esMismoDestinoDiferido) {
                $resBase = $this->reanudarInstalacion($parametrosBd, [
                    'perfil' => self::PERFIL_ESTANDAR,
                ]);
            } else {
                $resBase = $this->ejecutarInstalacionNueva($parametrosBd, [
                    'modo'   => self::MODO_NUEVA,
                    'perfil' => self::PERFIL_ESTANDAR,
                ]);
            }

            if (!($resBase['ok'] ?? false)) {
                return $resBase;
            }
        }

        return $this->finalizarInstalacionNueva($parametrosBd, $datosPortal, $datosAdmin);
    }

    public function validarDatosPortalFinal(array $datos): array
    {
        $nombre = trim((string) ($datos['nombre_portal'] ?? 'NewsCMS'));
        $subtitulo = trim((string) ($datos['subtitulo_portal'] ?? 'Portal informativo universitario'));
        $correo = trim((string) ($datos['correo_contacto'] ?? ''));

        foreach ([$nombre, $subtitulo, $correo] as $v) {
            if (strip_tags($v) !== $v) {
                return ['ok' => false, 'mensaje' => 'No se permiten etiquetas HTML en la configuración del portal.'];
            }
        }
        if ($nombre === '' || mb_strlen($nombre) > 80) {
            return ['ok' => false, 'mensaje' => 'El nombre del portal es obligatorio (máximo 80 caracteres).'];
        }
        if (mb_strlen($subtitulo) > 150) {
            return ['ok' => false, 'mensaje' => 'El subtítulo del portal no debe superar los 150 caracteres.'];
        }
        if ($correo !== '' && (mb_strlen($correo) > 150 || !filter_var($correo, FILTER_VALIDATE_EMAIL))) {
            return ['ok' => false, 'mensaje' => 'Ingresa un correo de contacto válido para el portal.'];
        }

        return [
            'ok'    => true,
            'datos' => [
                'nombre_portal'    => $nombre,
                'subtitulo_portal' => $subtitulo,
                'correo_contacto'  => $correo,
            ],
        ];
    }

    private function crearOVerificarPrimerAdministrador(PDO $pdo, array $admin, ?array $metaAdminCp): array
    {
        // Verificar que los permisos RBAC del rol administrador existan (sin duplicar roles)
        $permAdmin = (int) $pdo->query(
            "SELECT COUNT(*) FROM permisos_roles WHERE rol = 'administrador' AND permitido = 1"
        )->fetchColumn();
        if ($permAdmin < 13) {
            return ['ok' => false, 'mensaje' => 'Los permisos RBAC del rol administrador no están completos en la base de datos.'];
        }

        $adminsExistentes = $pdo->query(
            "SELECT id, nombre, usuario, correo, contrasena
             FROM usuarios
             WHERE rol = 'administrador' AND estado = 'activo'
             ORDER BY id ASC"
        )->fetchAll();

        // Caso A: instalación fresca sin administrador -> insertar
        if (count($adminsExistentes) === 0) {
            $stmtDupU = $pdo->prepare('SELECT id FROM usuarios WHERE LOWER(usuario) = LOWER(?) LIMIT 1');
            $stmtDupU->execute([$admin['usuario']]);
            if ($stmtDupU->fetch()) {
                return ['ok' => false, 'mensaje' => 'Ya existe una cuenta con ese nombre de usuario.'];
            }

            $stmtDupC = $pdo->prepare('SELECT id FROM usuarios WHERE LOWER(correo) = LOWER(?) LIMIT 1');
            $stmtDupC->execute([$admin['correo']]);
            if ($stmtDupC->fetch()) {
                return ['ok' => false, 'mensaje' => 'Ya existe una cuenta con ese correo electrónico.'];
            }

            $hash = password_hash($admin['contrasena'], PASSWORD_DEFAULT);
            $stmtIns = $pdo->prepare(
                "INSERT INTO usuarios (nombre, usuario, correo, contrasena, rol, estado)
                 VALUES (?, ?, ?, ?, 'administrador', 'activo')"
            );
            $stmtIns->execute([
                $admin['nombre'],
                $admin['usuario'],
                $admin['correo'],
                $hash,
            ]);

            return [
                'ok'            => true,
                'creado'        => true,
                'reutilizado'   => false,
                'admin_usuario' => strtolower($admin['usuario']),
                'admin_correo'  => strtolower($admin['correo']),
            ];
        }

        // Caso B: recuperación idempotente de un administrador ya creado en esta misma instalación
        if (count($adminsExistentes) === 1) {
            $existente = $adminsExistentes[0];

            // Si el checkpoint ya registró usuario/correo normalizados, exigir coincidencia exacta
            if ($metaAdminCp !== null) {
                $cpUser = strtolower((string) ($metaAdminCp['admin_usuario'] ?? ''));
                $cpMail = strtolower((string) ($metaAdminCp['admin_correo'] ?? ''));
                if ($cpUser !== '' && $cpUser !== strtolower($admin['usuario'])) {
                    return ['ok' => false, 'mensaje' => 'El nombre de usuario no coincide con el administrador registrado en el checkpoint de esta instalación.'];
                }
                if ($cpMail !== '' && $cpMail !== strtolower($admin['correo'])) {
                    return ['ok' => false, 'mensaje' => 'El correo electrónico no coincide con el administrador registrado en el checkpoint de esta instalación.'];
                }
            }

            $coincideUsuario = strtolower((string) $existente['usuario']) === strtolower($admin['usuario']);
            $coincideCorreo = strtolower((string) $existente['correo']) === strtolower($admin['correo']);
            $coincideClave = is_string($existente['contrasena'] ?? null)
                && password_verify($admin['contrasena'], $existente['contrasena']);

            if (!$coincideUsuario || !$coincideCorreo || !$coincideClave) {
                return [
                    'ok'      => false,
                    'mensaje' => 'Ya existe un administrador creado en esta instalación, pero las credenciales ingresadas no coinciden. Ingresa exactamente el mismo usuario, correo y contraseña para reanudar.',
                ];
            }

            return [
                'ok'            => true,
                'creado'        => false,
                'reutilizado'   => true,
                'admin_usuario' => strtolower((string) $existente['usuario']),
                'admin_correo'  => strtolower((string) $existente['correo']),
            ];
        }

        return [
            'ok'      => false,
            'mensaje' => 'Se detectaron múltiples administradores existentes; no se permite finalizar como instalación nueva.',
        ];
    }

    private function actualizarConfiguracionPortalSiCambio(PDO $pdo, array $datosPortal): void
    {
        $stmtSel = $pdo->prepare('SELECT valor FROM configuracion WHERE clave = ? LIMIT 1');
        $stmtUpd = $pdo->prepare('UPDATE configuracion SET valor = ? WHERE clave = ?');

        foreach (['nombre_portal', 'subtitulo_portal', 'correo_contacto'] as $clave) {
            if (!array_key_exists($clave, $datosPortal)) {
                continue;
            }
            $nuevoValor = (string) $datosPortal[$clave];
            $stmtSel->execute([$clave]);
            $actual = $stmtSel->fetchColumn();
            if ($actual === false || (string) $actual !== $nuevoValor) {
                $stmtUpd->execute([$nuevoValor, $clave]);
            }
        }
    }

    private function escribirYVerificarArchivosFinales(
        string $host,
        int $puerto,
        string $baseDatos,
        string $usuario,
        string $clave,
        string $modo
    ): array {
        $dirConfig = dirname($this->estadoServicio->obtenerRutaInstalacion());
        $rutaDbLocal = $dirConfig . DIRECTORY_SEPARATOR . 'db_local.php';
        $rutaInstalacion = $this->estadoServicio->obtenerRutaInstalacion();

        // 1. Escribir y verificar config/db_local.php
        $validadorDb = static function (mixed $datos) use ($host, $puerto, $baseDatos, $usuario): bool {
            return is_array($datos)
                && trim((string) ($datos['host'] ?? '')) === trim($host)
                && (int) ($datos['puerto'] ?? 0) === $puerto
                && trim((string) ($datos['base_datos'] ?? '')) === trim($baseDatos)
                && (string) ($datos['usuario'] ?? '') === $usuario
                && array_key_exists('clave', $datos)
                && is_string($datos['clave']);
        };

        // Si db_local.php ya existe (ej. reintento tras fallo en instalacion.php), verificar que sea propio
        if (is_file($rutaDbLocal)) {
            $existenteDb = $this->incluirArchivoSeguro($rutaDbLocal);
            if (!$validadorDb($existenteDb)) {
                return [
                    'ok'      => false,
                    'mensaje' => 'Ya existe un archivo config/db_local.php que no coincide con esta instalación. Por seguridad no se sobrescribirá automáticamente.',
                ];
            }
        } else {
            $codigoDb = $this->generarCodigoPhpRetorno([
                'host'       => trim($host),
                'puerto'     => $puerto,
                'base_datos' => trim($baseDatos),
                'usuario'    => $usuario,
                'clave'      => $clave,
                'charset'    => 'utf8mb4',
            ]);

            if (!$this->escribirArchivoPhpAtomico($rutaDbLocal, $codigoDb, $validadorDb)) {
                return [
                    'ok'      => false,
                    'mensaje' => 'No se pudo escribir o verificar config/db_local.php. Revisa los permisos de config/ y vuelve a intentarlo.',
                ];
            }
        }

        // Confirmar que db_local.php existe y es válido ANTES de escribir instalacion.php
        if (!$validadorDb($this->incluirArchivoSeguro($rutaDbLocal))) {
            return [
                'ok'      => false,
                'mensaje' => 'La verificación final de config/db_local.php falló; no se declarará finalizada la instalación.',
            ];
        }

        // 2. Escribir y verificar config/instalacion.php
        $fechaIso = gmdate('Y-m-d\TH:i:s\Z');
        $validadorInst = static function (mixed $datos) use ($modo, $baseDatos): bool {
            return is_array($datos)
                && ($datos['instalado'] ?? null) === true
                && ($datos['modo'] ?? '') === $modo
                && ($datos['perfil'] ?? '') === self::PERFIL_ESTANDAR
                && trim((string) ($datos['version'] ?? '')) !== ''
                && trim((string) ($datos['fecha'] ?? '')) !== ''
                && trim((string) ($datos['base_datos'] ?? '')) === trim($baseDatos);
        };

        $codigoInst = $this->generarCodigoPhpRetorno([
            'instalado'  => true,
            'modo'       => $modo,
            'perfil'     => self::PERFIL_ESTANDAR,
            'version'    => '1.0.0',
            'base_datos' => trim($baseDatos),
            'fecha'      => $fechaIso,
        ]);

        if (!$this->escribirArchivoPhpAtomico($rutaInstalacion, $codigoInst, $validadorInst)) {
            return [
                'ok'      => false,
                'mensaje' => 'No se pudo escribir o verificar config/instalacion.php. Puedes reintentar la finalización sin duplicar datos.',
            ];
        }

        // 3. Reconfirmar mediante EstadoServicio que la instalación está formalmente finalizada
        if (!$this->estadoServicio->estaInstalado() || $this->estadoServicio->obtenerEstadoActual() !== EstadoServicio::ESTADO_FINALIZADA) {
            return [
                'ok'      => false,
                'mensaje' => 'EstadoServicio no pudo confirmar el estado finalizada tras escribir la configuración.',
            ];
        }

        return ['ok' => true];
    }

    private function generarCodigoPhpRetorno(array $datos): string
    {
        $lineas = [];
        foreach ($datos as $clave => $valor) {
            $lineas[] = '    ' . var_export((string) $clave, true) . ' => ' . var_export($valor, true) . ',';
        }

        return "<?php\n"
            . "declare(strict_types=1);\n\n"
            . "if (PHP_SAPI !== 'cli' && realpath(\$_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {\n"
            . "    http_response_code(403);\n"
            . "    exit('Acceso denegado.');\n"
            . "}\n\n"
            . "return [\n"
            . implode("\n", $lineas) . "\n"
            . "];\n";
    }

    private function escribirArchivoPhpAtomico(string $rutaDestino, string $contenidoPhp, callable $validador): bool
    {
        $rutaTmp = $rutaDestino . '.tmp';
        if (@file_put_contents($rutaTmp, $contenidoPhp, LOCK_EX) === false) {
            return false;
        }
        @chmod($rutaTmp, 0640);

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($rutaTmp, true);
        }

        $datosTmp = $this->incluirArchivoSeguro($rutaTmp);
        if (!$validador($datosTmp)) {
            @unlink($rutaTmp);
            return false;
        }

        if (!@rename($rutaTmp, $rutaDestino)) {
            @unlink($rutaTmp);
            return false;
        }
        @chmod($rutaDestino, 0640);

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($rutaDestino, true);
        }

        $datosFinal = $this->incluirArchivoSeguro($rutaDestino);
        return $validador($datosFinal);
    }

    private function incluirArchivoSeguro(string $ruta): mixed
    {
        if (!is_file($ruta) || !is_readable($ruta)) {
            return null;
        }
        try {
            return include $ruta;
        } catch (Throwable) {
            return null;
        }
    }

    private function leerMetadatosAdminCheckpoint(): ?array
    {
        $ruta = $this->estadoServicio->obtenerRutaCheckpoint();
        if (!is_file($ruta) || !is_readable($ruta)) {
            return null;
        }
        $raw = @file_get_contents($ruta);
        $datos = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($datos)) {
            return null;
        }
        if (empty($datos['admin_usuario']) && empty($datos['admin_correo'])) {
            return null;
        }
        return [
            'admin_usuario' => (string) ($datos['admin_usuario'] ?? ''),
            'admin_correo'  => (string) ($datos['admin_correo'] ?? ''),
        ];
    }

    /**
     * Elimina la clave temporal instalador_huella de configuracion.
     * Reservado para ser invocado exclusivamente al finalizar la instalación (fase de cierre).
     */
    public function eliminarHuellaInstalacion(PDO $pdo): void
    {
        $stmt = $pdo->prepare('DELETE FROM configuracion WHERE clave = ?');
        $stmt->execute([self::CLAVE_HUELLA_BD]);
    }

    private function contarConfiguracionesPublicas(PDO $pdo): int
    {
        $placeholders = implode(', ', array_fill(0, count(self::CLAVES_CONFIG_PUBLICAS), '?'));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM configuracion WHERE clave IN ({$placeholders})");
        $stmt->execute(self::CLAVES_CONFIG_PUBLICAS);
        return (int) $stmt->fetchColumn();
    }

    private function verificarSemillasPresentes(PDO $pdo): bool
    {
        $totalCat = (int) $pdo->query('SELECT COUNT(*) FROM categorias')->fetchColumn();
        $totalCfg = $this->contarConfiguracionesPublicas($pdo);
        $totalPerm = (int) $pdo->query('SELECT COUNT(*) FROM permisos_roles')->fetchColumn();
        return $totalCat >= 5 && $totalCfg >= 5 && $totalPerm >= 39;
    }

    private function verificarExtensionesPresentes(PDO $pdo): bool
    {
        $totalPlugins = (int) $pdo->query('SELECT COUNT(*) FROM complementos')->fetchColumn();
        $totalTemas = (int) $pdo->query('SELECT COUNT(*) FROM temas')->fetchColumn();
        return $totalPlugins === 0 && $totalTemas === 0;
    }

    private function asegurarColumnaPredeterminado(PDO $pdo, string $baseDatos, string $tabla): void
    {
        if (!in_array($tabla, ['complementos', 'temas'], true)) {
            throw new InvalidArgumentException("Tabla no autorizada: {$tabla}");
        }

        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$baseDatos, $tabla, 'es_predeterminado']);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `{$tabla}` ADD COLUMN es_predeterminado TINYINT(1) NOT NULL DEFAULT 0");
        }
    }

    private function aplicarConfiguracionPortalInicial(PDO $pdo, array $configPortal): void
    {
        $clavesPermitidas = [
            'nombre_portal'      => 120,
            'subtitulo_portal'   => 180,
            'descripcion_portal' => 400,
            'texto_pie_pagina'   => 400,
            'correo_contacto'    => 150,
        ];

        $stmtUpdate = $pdo->prepare('UPDATE configuracion SET valor = ? WHERE clave = ?');

        foreach ($clavesPermitidas as $clave => $maxLen) {
            if (!array_key_exists($clave, $configPortal)) {
                continue;
            }
            $valor = trim((string) $configPortal[$clave]);
            if ($valor === '' && $clave !== 'correo_contacto') {
                continue;
            }
            if ($clave === 'correo_contacto' && $valor !== '' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            if (mb_strlen($valor) > $maxLen) {
                $valor = mb_substr($valor, 0, $maxLen);
            }
            $stmtUpdate->execute([$valor, $clave]);
        }
    }

    private function registrarPluginsBase(PDO $pdo, array $plugins): array
    {
        $stmtExiste = $pdo->prepare('SELECT id FROM complementos WHERE identificador = ? LIMIT 1');
        $stmtInsert = $pdo->prepare(
            'INSERT INTO complementos
                (nombre, identificador, descripcion, version, zona, archivo_js, archivo_css, activo, es_predeterminado)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );

        $insertados = 0;
        $existentes = 0;

        foreach ($plugins as $plugin) {
            $stmtExiste->execute([$plugin['identificador']]);
            if ($stmtExiste->fetch()) {
                $existentes++;
                continue;
            }

            // Reforzar regla de seguridad: nunca activar automáticamente plugins que requieren credenciales externas
            $activo = $plugin['requiere_credenciales_externas'] ? 0 : (int) $plugin['activo_inicial'];

            $stmtInsert->execute([
                $plugin['nombre'],
                $plugin['identificador'],
                $plugin['descripcion'],
                $plugin['version'],
                $plugin['zona'],
                $plugin['archivo_js'],
                $plugin['archivo_css'],
                $activo,
            ]);
            $insertados++;
        }

        return ['insertados' => $insertados, 'existentes' => $existentes];
    }

    private function registrarTemasBase(PDO $pdo, array $temas): array
    {
        $stmtExiste = $pdo->prepare('SELECT id FROM temas WHERE identificador = ? LIMIT 1');
        $stmtInsert = $pdo->prepare(
            'INSERT INTO temas
                (nombre, identificador, descripcion, version, archivo_css, activo, es_predeterminado)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        );

        $insertados = 0;
        $existentes = 0;

        foreach ($temas as $tema) {
            $stmtExiste->execute([$tema['identificador']]);
            if ($stmtExiste->fetch()) {
                $existentes++;
                continue;
            }

            $stmtInsert->execute([
                $tema['nombre'],
                $tema['identificador'],
                $tema['descripcion'],
                $tema['version'],
                $tema['archivo_css'],
                (int) $tema['activo_inicial'],
            ]);
            $insertados++;
        }

        return ['insertados' => $insertados, 'existentes' => $existentes];
    }

    // =========================================================================
    // 7. HELPERS INTERNOS DE VALIDACIÓN, CONEXIÓN Y CHECKPOINT
    // =========================================================================

    private function abrirConexionDesdeParametros(array $parametrosBd): array
    {
        $host = trim((string) ($parametrosBd['host'] ?? ''));
        $puerto = (int) ($parametrosBd['puerto'] ?? 3306);
        $usuario = (string) ($parametrosBd['usuario'] ?? '');
        $clave = (string) ($parametrosBd['clave'] ?? '');
        $baseDatos = trim((string) ($parametrosBd['base_datos'] ?? ''));

        if ($host === '' || $usuario === '' || $baseDatos === '') {
            return [
                'ok'      => false,
                'mensaje' => 'Debes indicar servidor, usuario y nombre de base de datos explícitamente.',
            ];
        }

        $prueba = $this->baseDatosServicio->comprobarConexion($host, $puerto, $usuario, $clave, $baseDatos);
        if (!$prueba['ok']) {
            return [
                'ok'      => false,
                'mensaje' => $prueba['mensaje'] ?? 'No se pudo conectar a la base de datos especificada.',
            ];
        }
        if (!($prueba['bd_existe'] ?? false)) {
            return [
                'ok'      => false,
                'mensaje' => 'La base de datos indicada no existe. NewsCMS requiere crear previamente una base de datos vacía (el instalador no ejecuta CREATE DATABASE).',
            ];
        }

        try {
            $pdo = $this->baseDatosServicio->conectarTemporal($host, $puerto, $usuario, $clave, $baseDatos);
            $bdActiva = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
            if ($bdActiva !== $baseDatos) {
                return [
                    'ok'      => false,
                    'mensaje' => 'La conexión temporal no quedó asociada a la base de datos especificada.',
                ];
            }
            return [
                'ok'         => true,
                'pdo'        => $pdo,
                'host'       => $host,
                'puerto'     => $puerto,
                'base_datos' => $baseDatos,
            ];
        } catch (Throwable) {
            return [
                'ok'      => false,
                'mensaje' => 'No se pudo abrir la conexión temporal con la base de datos.',
            ];
        }
    }

    private function validarManifiestoPlugin(array $manifiesto, string $dirPlugin, string $idEsperado): array
    {
        $identificador = trim((string) ($manifiesto['identificador'] ?? ''));
        $nombre = trim((string) ($manifiesto['nombre'] ?? ''));
        $descripcion = trim((string) ($manifiesto['descripcion'] ?? ''));
        $version = trim((string) ($manifiesto['version'] ?? ''));
        $zona = trim((string) ($manifiesto['zona'] ?? 'portada_inferior'));
        $archivoJs = trim((string) ($manifiesto['archivo_js'] ?? 'principal.js'));
        $archivoCss = trim((string) ($manifiesto['archivo_css'] ?? ''));

        if ($identificador !== $idEsperado || !preg_match('/^[a-z][a-z0-9_]{1,50}$/', $identificador)) {
            return ['ok' => false, 'mensaje' => "Identificador inválido o inconsistente en plugins/{$idEsperado}/plugin.json."];
        }
        if ($nombre === '' || mb_strlen($nombre) > 120) {
            return ['ok' => false, 'mensaje' => "Nombre inválido en plugins/{$idEsperado}/plugin.json."];
        }
        if (mb_strlen($descripcion) > 255) {
            return ['ok' => false, 'mensaje' => "Descripción demasiado larga en plugins/{$idEsperado}/plugin.json."];
        }
        if ($version === '' || mb_strlen($version) > 30) {
            return ['ok' => false, 'mensaje' => "Versión inválida en plugins/{$idEsperado}/plugin.json."];
        }
        if (!preg_match('/^[a-z][a-z0-9_]{1,50}$/', $zona)) {
            return ['ok' => false, 'mensaje' => "Zona inválida en plugins/{$idEsperado}/plugin.json."];
        }
        if (!preg_match('/^[a-zA-Z0-9._-]+\.js$/', $archivoJs) || !is_file($dirPlugin . DIRECTORY_SEPARATOR . $archivoJs)) {
            return ['ok' => false, 'mensaje' => "Archivo JS faltante o inválido en plugins/{$idEsperado}/{$archivoJs}."];
        }
        if ($archivoCss !== '') {
            if (!preg_match('/^[a-zA-Z0-9._-]+\.css$/', $archivoCss) || !is_file($dirPlugin . DIRECTORY_SEPARATOR . $archivoCss)) {
                return ['ok' => false, 'mensaje' => "Archivo CSS faltante o inválido en plugins/{$idEsperado}/{$archivoCss}."];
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

    private function validarManifiestoTema(array $manifiesto, string $dirTema, string $idEsperado): array
    {
        $identificador = trim((string) ($manifiesto['identificador'] ?? ''));
        $nombre = trim((string) ($manifiesto['nombre'] ?? ''));
        $descripcion = trim((string) ($manifiesto['descripcion'] ?? ''));
        $version = trim((string) ($manifiesto['version'] ?? ''));
        $archivoCss = trim((string) ($manifiesto['archivo_css'] ?? 'tema.css'));

        if ($identificador !== $idEsperado || !preg_match('/^[a-z][a-z0-9_]{1,50}$/', $identificador)) {
            return ['ok' => false, 'mensaje' => "Identificador inválido o inconsistente en temas/{$idEsperado}/tema.json."];
        }
        if ($nombre === '' || mb_strlen($nombre) > 120) {
            return ['ok' => false, 'mensaje' => "Nombre inválido en temas/{$idEsperado}/tema.json."];
        }
        if (mb_strlen($descripcion) > 255) {
            return ['ok' => false, 'mensaje' => "Descripción demasiado larga en temas/{$idEsperado}/tema.json."];
        }
        if ($version === '' || mb_strlen($version) > 30) {
            return ['ok' => false, 'mensaje' => "Versión inválida en temas/{$idEsperado}/tema.json."];
        }
        if (!preg_match('/^[a-zA-Z0-9._-]+\.css$/', $archivoCss) || !is_file($dirTema . DIRECTORY_SEPARATOR . $archivoCss)) {
            return ['ok' => false, 'mensaje' => "Archivo CSS faltante o inválido en temas/{$idEsperado}/{$archivoCss}."];
        }

        return [
            'ok'    => true,
            'datos' => [
                'identificador' => $identificador,
                'nombre'        => $nombre,
                'descripcion'   => $descripcion !== '' ? $descripcion : null,
                'version'       => $version,
                'archivo_css'   => $archivoCss,
            ],
        ];
    }

    private function actualizarCheckpoint(
        array $checkpoint,
        string $nuevoEstado,
        array $pasos,
        ?bool $bdCreada = null,
        ?string $adminUsuario = null,
        ?string $adminCorreo = null
    ): array {
        $creada = $bdCreada ?? (
            !empty($checkpoint['bd_creada_por_instalador']) ||
            in_array('bd_creada_por_instalador', $pasos, true)
        );

        $actualizado = $this->construirDatosCheckpoint(
            $nuevoEstado,
            (string) $checkpoint['modo'],
            (string) $checkpoint['perfil'],
            (string) $checkpoint['host'],
            (int) $checkpoint['puerto'],
            (string) $checkpoint['bd_nombre'],
            $pasos,
            (string) $checkpoint['token_instalacion'],
            (string) $checkpoint['huella_instalacion'],
            $creada,
            $adminUsuario,
            $adminCorreo
        );
        $this->guardarCheckpoint($actualizado);
        return $actualizado;
    }

    private function guardarCheckpoint(array $datos): void
    {
        $this->asegurarCheckpointSinCredenciales($datos);

        $rutaDestino = $this->estadoServicio->obtenerRutaCheckpoint();
        $rutaTmp = $rutaDestino . '.tmp';
        $json = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new RuntimeException('No se pudo serializar el checkpoint de instalación.');
        }

        if (@file_put_contents($rutaTmp, $json . "\n", LOCK_EX) === false) {
            throw new RuntimeException('No se pudo escribir el archivo temporal de checkpoint en config/.');
        }

        if (!@rename($rutaTmp, $rutaDestino)) {
            @unlink($rutaTmp);
            throw new RuntimeException('No se pudo confirmar atómicamente el checkpoint de instalación.');
        }
    }

    private function asegurarCheckpointSinCredenciales(array $datos): void
    {
        foreach ($datos as $clave => $valor) {
            $claveLower = strtolower((string) $clave);
            if (in_array($claveLower, self::CLAVES_PROHIBIDAS_CHECKPOINT, true)) {
                throw new InvalidArgumentException("Campo sensible prohibido en el checkpoint: {$clave}");
            }
            if (is_array($valor)) {
                $this->asegurarCheckpointSinCredenciales($valor);
            }
        }
    }

    private function determinarSiguienteEtapa(string $estadoActual): string
    {
        return match ($estadoActual) {
            self::ETAPA_INICIADA                => self::ETAPA_ESQUEMA_CREADO,
            self::ETAPA_ESQUEMA_CREADO          => self::ETAPA_SEMILLAS_CARGADAS,
            self::ETAPA_SEMILLAS_CARGADAS       => self::ETAPA_EXTENSIONES_REGISTRADAS,
            self::ETAPA_EXTENSIONES_REGISTRADAS => self::ETAPA_PENDIENTE_ARCHIVOS,
            self::ETAPA_PENDIENTE_ARCHIVOS      => self::ETAPA_PENDIENTE_ARCHIVOS,
            default                             => self::ETAPA_ESQUEMA_CREADO,
        };
    }

    private function mensajeRechazoBaseNoVacia(string $clasificacion): string
    {
        return match ($clasificacion) {
            BaseDatosServicio::CLASIFICACION_NEWSCMS_RECONOCIDO         => 'La base de datos contiene una instalación existente de NewsCMS. No se permite sobrescribirla; utiliza el modo de adopción.',
            BaseDatosServicio::CLASIFICACION_PARCIAL_RECUPERABLE        => 'Se detectó una instalación interrumpida de NewsCMS. Utiliza la opción de recuperación controlada.',
            BaseDatosServicio::CLASIFICACION_INEXISTENTE_SIN_PRIVILEGIO => 'La base de datos no existe y el usuario MySQL no dispone de privilegios CREATE para crearla.',
            default                                                     => 'La base de datos seleccionada contiene tablas ajenas o incompatibles y ha sido rechazada por seguridad.',
        };
    }

    private function sanitizarMensajeError(Throwable $e): string
    {
        if ($e instanceof PDOException) {
            $codigo = (int) ($e->errorInfo[1] ?? 0);
            return "Error de base de datos durante la instalación (código SQL {$codigo}). El progreso válido anterior se conserva en el checkpoint.";
        }
        return 'Error controlado durante la instalación: ' . $e->getMessage();
    }
}
