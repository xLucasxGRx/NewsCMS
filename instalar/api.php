<?php
declare(strict_types=1);

/**
 * NewsCMS Installer — API de Diagnóstico y Solo Lectura (Fase 3A)
 *
 * Acciones autorizadas en esta fase (cero escrituras SQL, cero escritura de archivos):
 * - GET  ?accion=consultar_estado
 * - GET  ?accion=consultar_requisitos
 * - POST (JSON) accion=probar_conexion
 * - POST (JSON) accion=diagnosticar_adopcion
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/servicios/EstadoServicio.php';
require_once __DIR__ . '/servicios/RequisitosServicio.php';
require_once __DIR__ . '/servicios/BaseDatosServicio.php';
require_once __DIR__ . '/servicios/InstaladorServicio.php';

$dirRaiz = dirname(__DIR__);
$dirConfig = $dirRaiz . DIRECTORY_SEPARATOR . 'config';

$estadoServicio = new EstadoServicio($dirConfig);
$requisitosServicio = new RequisitosServicio($dirRaiz);
$baseDatosServicio = new BaseDatosServicio();
$instaladorServicio = new InstaladorServicio($dirRaiz, $estadoServicio, $requisitosServicio, $baseDatosServicio);

/**
 * Envía una respuesta JSON consistente y termina la ejecución.
 */
function responderJson(int $codigoHttp, array $payload): never
{
    http_response_code($codigoHttp);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Inicia la sesión exclusiva del instalador con banderas seguras.
 */
function iniciarSesionInstalador(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    session_name('NEWSCMS_INSTALADOR_SESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

/**
 * Obtiene o genera el token CSRF de la sesión del instalador.
 */
function obtenerTokenCsrfInstalador(): string
{
    iniciarSesionInstalador();
    if (empty($_SESSION['instalador_csrf']) || !is_string($_SESSION['instalador_csrf'])) {
        $_SESSION['instalador_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['instalador_csrf'];
}

/**
 * Valida el token CSRF con comparación en tiempo constante (hash_equals).
 */
function validarCsrfInstalador(string $tokenRecibido): bool
{
    iniciarSesionInstalador();
    $esperado = (string) ($_SESSION['instalador_csrf'] ?? '');
    if ($esperado === '' || $tokenRecibido === '') {
        return false;
    }
    return hash_equals($esperado, $tokenRecibido);
}

/**
 * Lee el cuerpo JSON de una petición POST validando Content-Type.
 */
function leerEntradaJsonPost(): array
{
    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
    if (!str_contains($contentType, 'application/json')) {
        responderJson(415, [
            'ok'      => false,
            'mensaje' => 'Content-Type no soportado. Envía los datos en formato application/json.',
        ]);
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        responderJson(400, [
            'ok'      => false,
            'mensaje' => 'El cuerpo de la solicitud JSON está vacío.',
        ]);
    }

    $datos = json_decode($raw, true);
    if (!is_array($datos)) {
        responderJson(400, [
            'ok'      => false,
            'mensaje' => 'El cuerpo de la solicitud no es un JSON válido.',
        ]);
    }

    return $datos;
}

// -----------------------------------------------------------------------------
// 1. Bloqueo absoluto si NewsCMS ya está formalmente instalado
// -----------------------------------------------------------------------------
if ($estadoServicio->debeBloquearInstalador()) {
    responderJson(403, [
        'ok'        => false,
        'bloqueado' => true,
        'estado'    => EstadoServicio::ESTADO_FINALIZADA,
        'mensaje'   => 'El instalador de NewsCMS está bloqueado porque la instalación ya fue finalizada.',
    ]);
}

// Detectar estado inválido (instalacion.php presente pero malformado/contradictorio)
$instalacionMalformada = is_file($estadoServicio->obtenerRutaInstalacion())
    && !$estadoServicio->estaInstalado();

$metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// -----------------------------------------------------------------------------
// 2. Acciones GET (solo lectura)
// -----------------------------------------------------------------------------
if ($metodo === 'GET') {
    $accion = trim((string) ($_GET['accion'] ?? ''));

    if ($accion === 'consultar_estado') {
        $diagnostico = $estadoServicio->obtenerDiagnosticoEstado();
        $estadoReal = $instalacionMalformada ? 'invalido' : $diagnostico['estado'];
        $csrf = obtenerTokenCsrfInstalador();

        $bdSesion = $_SESSION['instalador_bd_temp'] ?? null;
        $tieneSesionBd = is_array($bdSesion)
            && !empty($bdSesion['host'])
            && !empty($bdSesion['base_datos']);

        // Fase 5.8: limpiar datos temporales obsoletos o de bases ya existentes (salvo recuperación diferida vigente)
        if ($tieneSesionBd) {
            $flujoSesion = (string) ($bdSesion['flujo'] ?? '');
            $verificadoEn = (int) ($bdSesion['verificado_en'] ?? 0);
            $esReciente = $verificadoEn > 0 && (time() - $verificadoEn) <= 1800;
            $sesionValida = ($flujoSesion === 'diferido_v2') && $esReciente;

            if ($sesionValida) {
                try {
                    $cpActual = $estadoServicio->leerCheckpoint();
                    $diagCheck = $baseDatosServicio->diagnosticarDestinoServidor(
                        (string) $bdSesion['host'],
                        (int) ($bdSesion['puerto'] ?? 3306),
                        (string) ($bdSesion['usuario'] ?? ''),
                        (string) ($bdSesion['clave'] ?? ''),
                        (string) $bdSesion['base_datos'],
                        $cpActual
                    );
                    $bdYaExiste = (bool) ($diagCheck['bd_existe'] ?? false);
                    $esRecuperacionDiferida = $bdYaExiste
                        && is_array($cpActual)
                        && ($cpActual['flujo'] ?? '') === 'diferido_v2'
                        && strtolower((string) ($cpActual['bd_nombre'] ?? '')) === strtolower((string) $bdSesion['base_datos']);

                    if ($bdYaExiste && !$esRecuperacionDiferida) {
                        $sesionValida = false;
                    }
                } catch (Throwable) {
                    $sesionValida = false;
                }
            }

            if (!$sesionValida) {
                unset($_SESSION['instalador_bd_temp'], $_SESSION['instalador_config_temp']);
                $bdSesion = null;
                $tieneSesionBd = false;
            }
        }

        $cfgSesion = $_SESSION['instalador_config_temp'] ?? null;
        $tieneSesionCfg = is_array($cfgSesion)
            && !empty($cfgSesion['portal']['nombre_portal'])
            && !empty($cfgSesion['admin']['usuario']);

        responderJson(200, [
            'ok'                          => true,
            'fase'                        => '5.7_creacion_diferida',
            'solo_lectura'                => false,
            'csrf_token'                  => $csrf,
            'estado'                      => $estadoReal,
            'instalacion_malformada'      => $instalacionMalformada,
            'diagnostico'                 => $diagnostico,
            'idioma_defecto'              => 'es',
            'perfil_unico'                => InstaladorServicio::PERFIL_ESTANDAR,
            'plugins_incluidos_en_nucleo' => false,
            'temas_incluidos_en_nucleo'   => false,
            'tiene_conexion_en_sesion'    => $tieneSesionBd,
            'destino_en_sesion'           => $tieneSesionBd ? [
                'host'       => (string) $bdSesion['host'],
                'puerto'     => (int) $bdSesion['puerto'],
                'base_datos' => (string) $bdSesion['base_datos'],
            ] : null,
            'tiene_config_en_sesion'      => $tieneSesionCfg,
            'config_portal_en_sesion'     => $tieneSesionCfg ? [
                'nombre_portal'    => (string) ($cfgSesion['portal']['nombre_portal'] ?? 'NewsCMS'),
                'subtitulo_portal' => (string) ($cfgSesion['portal']['subtitulo_portal'] ?? ''),
                'correo_contacto'  => (string) ($cfgSesion['portal']['correo_contacto'] ?? ''),
                'admin_nombre'     => (string) ($cfgSesion['admin']['nombre'] ?? ''),
                'admin_usuario'    => (string) ($cfgSesion['admin']['usuario'] ?? ''),
                'admin_correo'     => (string) ($cfgSesion['admin']['correo'] ?? ''),
            ] : null,
            'plugins_base'                => [],
            'temas_base'                  => [],
        ]);
    }

    if ($accion === 'consultar_requisitos') {
        $requisitos = $requisitosServicio->verificarTodos();
        responderJson(200, [
            'ok'         => true,
            'requisitos' => $requisitos,
        ]);
    }

    if ($accion === 'consultar_progreso') {
        $bdEsperada = isset($_SESSION['instalador_bd_temp']['base_datos'])
            ? (string) $_SESSION['instalador_bd_temp']['base_datos']
            : null;
        responderJson(200, $instaladorServicio->consultarProgresoActual($bdEsperada));
    }

    responderJson(400, [
        'ok'      => false,
        'mensaje' => 'Acción GET no reconocida.',
    ]);
}

// -----------------------------------------------------------------------------
// 3. Acciones POST (diagnóstico de solo lectura con CSRF obligatorio)
// -----------------------------------------------------------------------------
if ($metodo === 'POST') {
    if ($instalacionMalformada) {
        responderJson(503, [
            'ok'      => false,
            'estado'  => 'invalido',
            'mensaje' => 'Se detectó un archivo config/instalacion.php malformado o contradictorio. Revisa el estado antes de continuar.',
        ]);
    }

    $entrada = leerEntradaJsonPost();
    $accion = trim((string) ($entrada['accion'] ?? ''));

    $tokenHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $tokenBody = trim((string) ($entrada['csrf_token'] ?? ''));
    $tokenRecibido = $tokenHeader !== '' ? $tokenHeader : $tokenBody;

    if (!validarCsrfInstalador($tokenRecibido)) {
        responderJson(403, [
            'ok'      => false,
            'mensaje' => 'Token CSRF inválido o expirado. Recarga el instalador e inténtalo de nuevo.',
        ]);
    }

    // -------------------------------------------------------------------------
    // Acción: probar_conexion (100% solo lectura — conecta al servidor sin BD primero)
    // -------------------------------------------------------------------------
    if ($accion === 'probar_conexion') {
        $host = trim((string) ($entrada['host'] ?? ''));
        $puerto = (int) ($entrada['puerto'] ?? 0);
        $baseDatos = trim((string) ($entrada['base_datos'] ?? ''));
        $usuario = (string) ($entrada['usuario'] ?? '');
        $clave = array_key_exists('clave', $entrada) ? (string) $entrada['clave'] : '';

        if ($host === '' || strlen($host) > 120 || preg_match('/[\s;]/', $host)) {
            responderJson(400, ['ok' => false, 'mensaje' => 'Ingresa un servidor (host) de base de datos válido.']);
        }
        if ($puerto <= 0 || $puerto > 65535) {
            responderJson(400, ['ok' => false, 'mensaje' => 'El puerto debe estar comprendido entre 1 y 65535.']);
        }
        if (trim($usuario) === '') {
            responderJson(400, ['ok' => false, 'mensaje' => 'Ingresa el usuario de base de datos.']);
        }

        $checkpoint = $estadoServicio->leerCheckpoint();
        $diagBd = $baseDatosServicio->diagnosticarDestinoServidor($host, $puerto, $usuario, $clave, $baseDatos, $checkpoint);

        if (!($diagBd['ok'] ?? false)) {
            unset($_SESSION['instalador_bd_temp']);
            responderJson(200, [
                'ok'        => false,
                'conectado' => (bool) ($diagBd['conectado'] ?? false),
                'bd_existe' => (bool) ($diagBd['bd_existe'] ?? false),
                'mensaje'   => $diagBd['mensaje'] ?? 'No se pudo conectar con la base de datos.',
            ]);
        }

        try {
            $clasificacion = (string) ($diagBd['clasificacion'] ?? '');
            $bdExiste = (bool) ($diagBd['bd_existe'] ?? false);
            $requiereCrearBd = (bool) ($diagBd['requiere_crear_bd'] ?? false);

            $modoRecomendado = null;
            $puedeContinuar = false;
            $adopcionDiagnostico = null;
            $recuperacionDiagnostico = null;
            $mensajeRespuesta = (string) ($diagBd['mensaje'] ?? '');

            if ($clasificacion === BaseDatosServicio::CLASIFICACION_INEXISTENTE_CREABLE) {
                $modoRecomendado = 'nueva';
                $puedeContinuar = true;
            } elseif ($bdExiste) {
                // Solo permitir recuperación si existe un checkpoint activo del flujo diferido_v2 para esta misma BD
                if (
                    $checkpoint !== null &&
                    ($checkpoint['flujo'] ?? '') === 'diferido_v2' &&
                    in_array($clasificacion, [
                        BaseDatosServicio::CLASIFICACION_VACIA,
                        BaseDatosServicio::CLASIFICACION_NEWSCMS_RECONOCIDO,
                        BaseDatosServicio::CLASIFICACION_PARCIAL_RECUPERABLE,
                    ], true)
                ) {
                    $pdo = $baseDatosServicio->conectarTemporal($host, $puerto, $usuario, $clave, $baseDatos);
                    $evalRec = $instaladorServicio->evaluarRecuperacion($pdo, $host, $puerto, $baseDatos);
                    if ($evalRec['recuperable'] ?? false) {
                        $modoRecomendado = 'recuperacion';
                        $puedeContinuar = true;
                        $recuperacionDiagnostico = [
                            'siguiente_etapa' => $evalRec['siguiente_etapa'] ?? null,
                            'mensaje'         => $evalRec['mensaje'] ?? '',
                        ];
                    }
                }

                // Fase 5.4 / 5.5: instalación exclusivamente nueva; rechazar cualquier base ya existente (vacía o con datos)
                if ($modoRecomendado === null) {
                    $puedeContinuar = false;
                    $mensajeRespuesta = 'La base de datos indicada ya existe. Para realizar una instalación nueva, utiliza un nombre de base de datos que todavía no esté creado.';
                }
            }

            if ($puedeContinuar) {
                // Conservar credenciales temporalmente SOLO en la sesión PHP del servidor
                $_SESSION['instalador_bd_temp'] = [
                    'flujo'             => 'diferido_v2',
                    'host'              => $host,
                    'puerto'            => $puerto,
                    'base_datos'        => $baseDatos,
                    'usuario'           => $usuario,
                    'clave'             => $clave,
                    'clasificacion'     => $clasificacion,
                    'modo_recomendado'  => $modoRecomendado,
                    'requiere_crear_bd' => $requiereCrearBd,
                    'verificado_en'     => time(),
                ];
            } else {
                unset($_SESSION['instalador_bd_temp']);
            }

            responderJson(200, [
                'ok'                       => true,
                'conectado'                => true,
                'bd_existe'                => $bdExiste,
                'requiere_crear_bd'        => $requiereCrearBd,
                'solo_lectura'             => true,
                'version_servidor'         => $diagBd['version_servidor'] ?? null,
                'clasificacion'            => $clasificacion,
                'modo_recomendado'         => $modoRecomendado,
                'puede_continuar'          => $puedeContinuar,
                'privilegios_create'       => $diagBd['privilegios_create'] ?? null,
                'mensaje'                  => $mensajeRespuesta,
                'destino'                  => [
                    'host'       => $host,
                    'puerto'     => $puerto,
                    'base_datos' => $baseDatos,
                ],
                'resumen_bd'               => $diagBd['resumen'] ?? null,
                'firma'                    => [
                    'es_firma_valida'                   => (bool) ($diagBd['firma']['es_firma_valida'] ?? false),
                    'total_tablas'                      => (int) ($diagBd['firma']['total_tablas'] ?? 0),
                    'tablas_desconocidas'               => $diagBd['firma']['tablas_desconocidas'] ?? [],
                    'complementarias_faltantes'         => $diagBd['firma']['complementarias_faltantes'] ?? [],
                    'migraciones_opcionales_pendientes' => $diagBd['firma']['migraciones_opcionales_pendientes'] ?? [],
                ],
                'diagnostico_adopcion'     => $adopcionDiagnostico,
                'diagnostico_recuperacion' => $recuperacionDiagnostico,
            ]);
        } catch (Throwable) {
            unset($_SESSION['instalador_bd_temp']);
            responderJson(500, [
                'ok'      => false,
                'mensaje' => 'No se pudo completar el diagnóstico de la base de datos. Revisa los parámetros de conexión.',
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Acción: guardar_config_portal (Etapa 5 — valida y guarda en sesión PHP, 0 escrituras SQL)
    // -------------------------------------------------------------------------
    if ($accion === 'guardar_config_portal') {
        $sesionBd = $_SESSION['instalador_bd_temp'] ?? null;
        if (!is_array($sesionBd) || empty($sesionBd['host']) || empty($sesionBd['base_datos']) || empty($sesionBd['usuario'])) {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'Primero debes configurar y verificar los datos de base de datos en la Etapa 4.',
            ]);
        }

        $datosPortal = [
            'nombre_portal'    => (string) ($entrada['nombre_portal'] ?? 'NewsCMS'),
            'subtitulo_portal' => (string) ($entrada['subtitulo_portal'] ?? 'Portal informativo universitario'),
            'correo_contacto'  => (string) ($entrada['correo_contacto'] ?? ''),
        ];
        $datosAdmin = [
            'nombre'               => (string) ($entrada['admin_nombre'] ?? ''),
            'usuario'              => (string) ($entrada['admin_usuario'] ?? ''),
            'correo'               => (string) ($entrada['admin_correo'] ?? ''),
            'contrasena'           => (string) ($entrada['admin_contrasena'] ?? ''),
            'confirmar_contrasena' => (string) ($entrada['admin_confirmar'] ?? ''),
        ];

        $valPortal = $instaladorServicio->validarDatosPortalFinal($datosPortal);
        if (!$valPortal['ok']) {
            responderJson(400, ['ok' => false, 'mensaje' => $valPortal['mensaje']]);
        }

        $valAdmin = $instaladorServicio->validarDatosAdministrador($datosAdmin);
        if (!$valAdmin['ok']) {
            responderJson(400, ['ok' => false, 'mensaje' => $valAdmin['mensaje']]);
        }

        $_SESSION['instalador_config_temp'] = [
            'portal'      => $valPortal['datos'],
            'admin'       => [
                'nombre'               => $valAdmin['datos']['nombre'],
                'usuario'              => $valAdmin['datos']['usuario'],
                'correo'               => $valAdmin['datos']['correo'],
                'contrasena'           => $valAdmin['datos']['contrasena'],
                'confirmar_contrasena' => $valAdmin['datos']['contrasena'],
            ],
            'guardado_en' => time(),
        ];

        responderJson(200, [
            'ok'              => true,
            'solo_lectura'    => true,
            'config_guardada' => true,
            'mensaje'         => 'Configuración validada y conservada en sesión. Listo para iniciar la instalación.',
        ]);
    }

    // -------------------------------------------------------------------------
    // Acción: ejecutar_instalacion_completa (Etapa 6 — creación diferida BD + tablas + admin + cierre)
    // -------------------------------------------------------------------------
    if ($accion === 'ejecutar_instalacion_completa') {
        $sesionBd = $_SESSION['instalador_bd_temp'] ?? null;
        $sesionCfg = $_SESSION['instalador_config_temp'] ?? null;

        if (!is_array($sesionBd) || empty($sesionBd['host']) || empty($sesionBd['base_datos']) || empty($sesionBd['usuario'])) {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'No hay una conexión verificada en la sesión del servidor. Vuelve a la Etapa 4.',
            ]);
        }
        if (!is_array($sesionCfg) || empty($sesionCfg['portal']) || empty($sesionCfg['admin'])) {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'Completa primero los datos del portal y del administrador en la Etapa 5.',
            ]);
        }

        $paramsBd = [
            'host'       => (string) $sesionBd['host'],
            'puerto'     => (int) $sesionBd['puerto'],
            'usuario'    => (string) $sesionBd['usuario'],
            'clave'      => (string) ($sesionBd['clave'] ?? ''),
            'base_datos' => (string) $sesionBd['base_datos'],
        ];
        $datosPortal = $sesionCfg['portal'];
        $datosAdmin = $sesionCfg['admin'];

        // Liberar bloqueo de sesión PHP para permitir lecturas concurrentes de consultar_progreso
        session_write_close();

        $resFin = $instaladorServicio->ejecutarInstalacionCompletaDiferida($paramsBd, $datosPortal, $datosAdmin);
        $resFin['progreso'] = $instaladorServicio->consultarProgresoActual($paramsBd['base_datos']);

        if (($resFin['estado'] ?? '') === EstadoServicio::ESTADO_FINALIZADA) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                @session_start();
            }
            unset($_SESSION['instalador_bd_temp'], $_SESSION['instalador_config_temp'], $_SESSION['instalador_csrf']);
            session_write_close();
        }

        responderJson(200, $resFin);
    }

    // -------------------------------------------------------------------------
    // Acción: ejecutar_instalacion (compatibilidad interna)
    // -------------------------------------------------------------------------
    if ($accion === 'ejecutar_instalacion') {
        $sesionBd = $_SESSION['instalador_bd_temp'] ?? null;
        if (!is_array($sesionBd) || empty($sesionBd['host']) || empty($sesionBd['base_datos']) || empty($sesionBd['usuario'])) {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'No hay una conexión verificada en la sesión del servidor. Vuelve a la Etapa 4 y pulsa Probar conexión.',
            ]);
        }

        $modoSolicitado = trim((string) ($entrada['modo'] ?? ($sesionBd['modo_recomendado'] ?? '')));
        $paramsBd = [
            'host'       => (string) $sesionBd['host'],
            'puerto'     => (int) $sesionBd['puerto'],
            'usuario'    => (string) $sesionBd['usuario'],
            'clave'      => (string) ($sesionBd['clave'] ?? ''),
            'base_datos' => (string) $sesionBd['base_datos'],
        ];

        if ($modoSolicitado === 'adopcion') {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'La adopción de bases de datos existentes no está habilitada. NewsCMS solo permite instalación nueva sobre una base de datos inexistente.',
            ]);
        }

        if ($modoSolicitado === 'nueva') {
            // Liberar el bloqueo de sesión PHP para permitir lecturas concurrentes de consultar_progreso (progreso real)
            session_write_close();

            // Prevención de instalaciones duplicadas: verificar progreso real en servidor antes de ejecutar
            $progresoPrevio = $instaladorServicio->consultarProgresoActual();
            if (($progresoPrevio['tiene_checkpoint'] ?? false) && ($progresoPrevio['etapa_actual'] ?? '') === InstaladorServicio::ETAPA_PENDIENTE_ARCHIVOS) {
                responderJson(200, [
                    'ok'            => true,
                    'ya_completada' => true,
                    'modo'          => InstaladorServicio::MODO_NUEVA,
                    'estado'        => InstaladorServicio::ETAPA_PENDIENTE_ARCHIVOS,
                    'progreso'      => $progresoPrevio,
                    'mensaje'       => 'El núcleo de NewsCMS ya se encuentra instalado y listo para la configuración inicial.',
                ]);
            }

            if ($progresoPrevio['tiene_checkpoint'] ?? false) {
                $resNueva = $instaladorServicio->reanudarInstalacion($paramsBd, [
                    'perfil' => InstaladorServicio::PERFIL_ESTANDAR,
                ]);
            } else {
                $resNueva = $instaladorServicio->ejecutarInstalacionNueva($paramsBd, [
                    'modo'   => InstaladorServicio::MODO_NUEVA,
                    'perfil' => InstaladorServicio::PERFIL_ESTANDAR,
                ]);
            }
            $resNueva['progreso'] = $instaladorServicio->consultarProgresoActual();
            responderJson(200, $resNueva);
        }

        responderJson(400, [
            'ok'      => false,
            'mensaje' => 'Modo de instalación no válido. Utiliza nueva o reanudar_instalacion.',
        ]);
    }

    // -------------------------------------------------------------------------
    // Acción: reanudar_instalacion (Fase 3B / 5.6 — recuperación controlada por checkpoint)
    // -------------------------------------------------------------------------
    if ($accion === 'reanudar_instalacion') {
        $sesionBd = $_SESSION['instalador_bd_temp'] ?? null;
        if (!is_array($sesionBd) || empty($sesionBd['host']) || empty($sesionBd['base_datos']) || empty($sesionBd['usuario'])) {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'Verifica nuevamente la conexión en la Etapa 4 antes de reanudar la instalación.',
            ]);
        }

        $paramsBd = [
            'host'       => (string) $sesionBd['host'],
            'puerto'     => (int) $sesionBd['puerto'],
            'usuario'    => (string) $sesionBd['usuario'],
            'clave'      => (string) ($sesionBd['clave'] ?? ''),
            'base_datos' => (string) $sesionBd['base_datos'],
        ];

        session_write_close();

        $progresoPrevio = $instaladorServicio->consultarProgresoActual();
        if (($progresoPrevio['tiene_checkpoint'] ?? false) && ($progresoPrevio['etapa_actual'] ?? '') === InstaladorServicio::ETAPA_PENDIENTE_ARCHIVOS) {
            responderJson(200, [
                'ok'            => true,
                'ya_completada' => true,
                'modo'          => InstaladorServicio::MODO_NUEVA,
                'estado'        => InstaladorServicio::ETAPA_PENDIENTE_ARCHIVOS,
                'progreso'      => $progresoPrevio,
                'mensaje'       => 'El núcleo de NewsCMS ya se encuentra instalado y listo para la configuración inicial.',
            ]);
        }

        $resRec = $instaladorServicio->reanudarInstalacion($paramsBd, [
            'perfil' => InstaladorServicio::PERFIL_ESTANDAR,
        ]);
        $resRec['progreso'] = $instaladorServicio->consultarProgresoActual();
        responderJson(200, $resRec);
    }

    // -------------------------------------------------------------------------
    // Acción: finalizar_instalacion (Fase 3C — admin idempotente + archivos finales + cierre)
    // -------------------------------------------------------------------------
    if ($accion === 'finalizar_instalacion') {
        $sesionBd = $_SESSION['instalador_bd_temp'] ?? null;
        if (!is_array($sesionBd) || empty($sesionBd['host']) || empty($sesionBd['base_datos']) || empty($sesionBd['usuario'])) {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'No hay una conexión verificada en la sesión del servidor. Vuelve a la Etapa 4 y pulsa Probar conexión.',
            ]);
        }

        $modoSolicitado = trim((string) ($entrada['modo'] ?? ($sesionBd['modo_recomendado'] ?? '')));
        $paramsBd = [
            'host'       => (string) $sesionBd['host'],
            'puerto'     => (int) $sesionBd['puerto'],
            'usuario'    => (string) $sesionBd['usuario'],
            'clave'      => (string) ($sesionBd['clave'] ?? ''),
            'base_datos' => (string) $sesionBd['base_datos'],
        ];

        if ($modoSolicitado === 'adopcion') {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'La adopción de bases de datos existentes no está habilitada en esta versión.',
            ]);
        }

        if ($modoSolicitado === 'nueva' || $modoSolicitado === 'recuperacion') {
            $resFin = $instaladorServicio->finalizarInstalacionNueva(
                $paramsBd,
                [
                    'nombre_portal'    => (string) ($entrada['nombre_portal'] ?? 'NewsCMS'),
                    'subtitulo_portal' => (string) ($entrada['subtitulo_portal'] ?? 'Portal informativo universitario'),
                    'correo_contacto'  => (string) ($entrada['correo_contacto'] ?? ''),
                ],
                [
                    'nombre'               => (string) ($entrada['admin_nombre'] ?? ''),
                    'usuario'              => (string) ($entrada['admin_usuario'] ?? ''),
                    'correo'               => (string) ($entrada['admin_correo'] ?? ''),
                    'contrasena'           => (string) ($entrada['admin_contrasena'] ?? ''),
                    'confirmar_contrasena' => (string) ($entrada['admin_confirmar'] ?? ''),
                ]
            );

            if (!empty($resFin['ok'])) {
                unset($_SESSION['instalador_bd_temp'], $_SESSION['instalador_csrf']);
            }
            responderJson(200, $resFin);
        }

        responderJson(400, [
            'ok'      => false,
            'mensaje' => 'Modo de finalización no válido.',
        ]);
    }

    // -------------------------------------------------------------------------
    // Acción: diagnosticar_adopcion (100% solo lectura)
    // -------------------------------------------------------------------------
    if ($accion === 'diagnosticar_adopcion') {
        $sesionBd = $_SESSION['instalador_bd_temp'] ?? null;

        $host = trim((string) ($entrada['host'] ?? ($sesionBd['host'] ?? '')));
        $puerto = (int) ($entrada['puerto'] ?? ($sesionBd['puerto'] ?? 3306));
        $baseDatos = trim((string) ($entrada['base_datos'] ?? ($sesionBd['base_datos'] ?? '')));
        $usuario = (string) ($entrada['usuario'] ?? ($sesionBd['usuario'] ?? ''));
        $clave = array_key_exists('clave', $entrada)
            ? (string) $entrada['clave']
            : (string) ($sesionBd['clave'] ?? '');

        if ($host === '' || $usuario === '' || $baseDatos === '') {
            responderJson(400, [
                'ok'      => false,
                'mensaje' => 'Primero verifica una conexión de base de datos válida antes de diagnosticar la adopción.',
            ]);
        }

        $resultado = $instaladorServicio->diagnosticarAdopcion([
            'host'       => $host,
            'puerto'     => $puerto,
            'usuario'    => $usuario,
            'clave'      => $clave,
            'base_datos' => $baseDatos,
        ]);

        responderJson(200, $resultado);
    }

    responderJson(400, [
        'ok'      => false,
        'mensaje' => 'Acción POST no permitida en esta fase.',
    ]);
}

responderJson(405, [
    'ok'      => false,
    'mensaje' => 'Método HTTP no permitido.',
]);
