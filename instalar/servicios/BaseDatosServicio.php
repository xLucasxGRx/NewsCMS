<?php
declare(strict_types=1);

/**
 * NewsCMS Installer — Servicio de Conexión y Diagnóstico de Base de Datos (Fase 1A: solo lectura)
 *
 * - Usa exclusivamente conexiones PDO temporales con parámetros explícitos.
 * - NUNCA incluye config/conexion.php ni utiliza automáticamente newscms_db.
 * - NUNCA almacena contraseñas ni las expone en mensajes de error.
 * - Ejecuta únicamente consultas SELECT / INFORMATION_SCHEMA (cero escritura).
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado.');
}

final class BaseDatosServicio
{
    public const CLASIFICACION_INEXISTENTE_CREABLE        = 'inexistente_creable';
    public const CLASIFICACION_INEXISTENTE_SIN_PRIVILEGIO = 'inexistente_sin_privilegio';
    public const CLASIFICACION_VACIA                      = 'vacia';
    public const CLASIFICACION_NEWSCMS_RECONOCIDO         = 'newscms_reconocido';
    public const CLASIFICACION_PARCIAL_RECUPERABLE        = 'parcial_recuperable';
    public const CLASIFICACION_AJENA_INCOMPATIBLE         = 'ajena_o_incompatible';

    /**
     * Esquemas internos del servidor que nunca pueden ser objetivo del instalador.
     */
    private const ESQUEMAS_SISTEMA_PROHIBIDOS = [
        'mysql',
        'information_schema',
        'performance_schema',
        'sys',
        'phpmyadmin',
    ];

    /**
     * 10 tablas núcleo que conforman la firma estructural mínima de NewsCMS.
     */
    public const TABLAS_FIRMA_NUCLEO = [
        'usuarios',
        'categorias',
        'etiquetas',
        'noticias',
        'noticias_etiquetas',
        'revisiones_editoriales',
        'configuracion',
        'permisos_roles',
        'complementos',
        'temas',
    ];

    /**
     * 7 tablas complementarias esperadas en el esquema completo de 17 tablas.
     */
    public const TABLAS_COMPLEMENTARIAS = [
        'actualizaciones_noticias',
        'enlaces_sociales',
        'anuncios',
        'suscriptores_newsletter',
        'boletines_newsletter',
        'usuarios_sociales',
        'comentarios',
    ];

    /**
     * Columnas críticas verificadas vía INFORMATION_SCHEMA para confirmar la firma real de NewsCMS.
     */
    private const COLUMNAS_CRITICAS_ESPERADAS = [
        'usuarios'               => ['id', 'nombre', 'usuario', 'correo', 'contrasena', 'rol', 'estado'],
        'categorias'             => ['id', 'nombre', 'identificador'],
        'etiquetas'              => ['id', 'nombre', 'identificador'],
        'noticias'               => ['id', 'titulo', 'identificador', 'contenido', 'categoria_id', 'autor_id', 'estado'],
        'noticias_etiquetas'     => ['noticia_id', 'etiqueta_id'],
        'revisiones_editoriales' => ['id', 'noticia_id', 'editor_id', 'accion'],
        'configuracion'          => ['clave', 'valor'],
        'permisos_roles'         => ['rol', 'permiso', 'permitido'],
        'complementos'           => ['id', 'nombre', 'identificador', 'activo'],
        'temas'                  => ['id', 'nombre', 'identificador', 'archivo_css', 'activo'],
    ];

    /**
     * Abre una conexión PDO temporal con parámetros explícitos.
     * Si $baseDatos es null o vacío, conecta al servidor sin seleccionar esquema.
     */
    public function conectarTemporal(
        string $host,
        int $puerto,
        string $usuario,
        string $clave,
        ?string $baseDatos = null
    ): PDO {
        $hostLimpio = trim($host);
        if ($hostLimpio === '' || $puerto <= 0 || $puerto > 65535) {
            throw new InvalidArgumentException('El servidor o puerto de base de datos no es válido.');
        }

        $dsn = "mysql:host={$hostLimpio};port={$puerto};charset=utf8mb4";
        if ($baseDatos !== null && trim($baseDatos) !== '') {
            $bdLimpia = trim($baseDatos);
            if (!preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $bdLimpia)) {
                throw new InvalidArgumentException('El nombre de la base de datos contiene caracteres no permitidos.');
            }
            $dsn .= ";dbname={$bdLimpia}";
        }

        return new PDO($dsn, $usuario, $clave, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
    }

    /**
     * Valida estrictamente el nombre de base de datos y rechaza esquemas del sistema.
     */
    public function validarNombreBaseDatosSeguro(string $baseDatos): array
    {
        $limpio = trim($baseDatos);
        if ($limpio === '' || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $limpio)) {
            return [
                'ok'      => false,
                'nombre'  => '',
                'mensaje' => 'Ingresa un nombre de base de datos válido (1 a 64 caracteres: letras, números, guion o guion bajo).',
            ];
        }

        if (in_array(strtolower($limpio), self::ESQUEMAS_SISTEMA_PROHIBIDOS, true)) {
            return [
                'ok'      => false,
                'nombre'  => '',
                'mensaje' => 'El nombre indicado corresponde a una base de datos interna del servidor y no está permitido.',
            ];
        }

        return [
            'ok'      => true,
            'nombre'  => $limpio,
            'mensaje' => 'Nombre de base de datos válido.',
        ];
    }

    /**
     * Comprueba en solo lectura si un esquema existe en el servidor mediante INFORMATION_SCHEMA.SCHEMATA.
     */
    public function existeBaseDatos(PDO $pdoServidor, string $baseDatos): bool
    {
        $stmt = $pdoServidor->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?'
        );
        $stmt->execute([$baseDatos]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Evalúa de forma informativa (solo lectura) si el usuario conectado cuenta con
     * privilegios para crear la base de datos. Devuelve estado de 3 niveles:
     * confirmado | indeterminado | denegado.
     */
    public function comprobarPrivilegioCrearBd(PDO $pdoServidor, string $baseDatos): array
    {
        $tieneCreateGlobal = false;
        $tieneCreateEsquema = false;
        $tieneRolOComodin = false;

        try {
            $stmtGlob = $pdoServidor->query(
                "SELECT PRIVILEGE_TYPE
                 FROM INFORMATION_SCHEMA.USER_PRIVILEGES
                 WHERE PRIVILEGE_TYPE IN ('CREATE', 'ALL PRIVILEGES')"
            );
            if ($stmtGlob && $stmtGlob->fetch()) {
                $tieneCreateGlobal = true;
            }
        } catch (PDOException) {
            $tieneRolOComodin = true;
        }

        if (!$tieneCreateGlobal) {
            try {
                $stmtSch = $pdoServidor->prepare(
                    "SELECT TABLE_SCHEMA, PRIVILEGE_TYPE
                     FROM INFORMATION_SCHEMA.SCHEMA_PRIVILEGES
                     WHERE PRIVILEGE_TYPE IN ('CREATE', 'ALL PRIVILEGES')"
                );
                $stmtSch->execute();
                foreach ($stmtSch->fetchAll() as $fila) {
                    $patron = (string) ($fila['TABLE_SCHEMA'] ?? '');
                    if ($patron === $baseDatos) {
                        $tieneCreateEsquema = true;
                        break;
                    }
                    if (str_contains($patron, '%') || str_contains($patron, '_')) {
                        $tieneRolOComodin = true;
                    }
                }
            } catch (PDOException) {
                $tieneRolOComodin = true;
            }
        }

        // Complementar con SHOW GRANTS FOR CURRENT_USER() contemplando sintaxis MySQL 8 / MariaDB y roles
        if (!$tieneCreateGlobal && !$tieneCreateEsquema) {
            try {
                $grants = $pdoServidor->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
                $bdEsc = preg_quote($baseDatos, '/');
                foreach ($grants as $linea) {
                    $txt = (string) $linea;
                    if (preg_match('/GRANT\s+(ALL\s+PRIVILEGES|[^;]*\bCREATE\b)[^;]*ON\s+\*\.\*/i', $txt)) {
                        $tieneCreateGlobal = true;
                        break;
                    }
                    if (preg_match('/GRANT\s+(ALL\s+PRIVILEGES|[^;]*\bCREATE\b)[^;]*ON\s+`?' . $bdEsc . '`?\.\*/i', $txt)) {
                        $tieneCreateEsquema = true;
                        break;
                    }
                    if (preg_match('/GRANT\s+`[^`]+`\s+TO\s+/i', $txt) || preg_match('/ON\s+`[^`]*[%_][^`]*`\.\*/i', $txt)) {
                        $tieneRolOComodin = true;
                    }
                }
            } catch (PDOException) {
                $tieneRolOComodin = true;
            }
        }

        if ($tieneCreateGlobal || $tieneCreateEsquema) {
            return [
                'estado'         => 'confirmado',
                'puede_intentar' => true,
                'mensaje'        => 'El usuario cuenta con privilegios aparentes para crear la base de datos (sujeto a validación en tiempo de ejecución).',
            ];
        }

        if ($tieneRolOComodin) {
            return [
                'estado'         => 'indeterminado',
                'puede_intentar' => true,
                'mensaje'        => 'Los privilegios dependen de roles o comodines del servidor; se verificará al confirmar la instalación.',
            ];
        }

        return [
            'estado'         => 'denegado',
            'puede_intentar' => false,
            'mensaje'        => 'El usuario MySQL conectado no tiene privilegio CREATE para crear nuevas bases de datos.',
        ];
    }

    /**
     * Diagnostica en modo 100% solo lectura un destino conectándose primero al servidor
     * sin seleccionar base de datos y clasificando entre los 6 estados oficiales.
     * Nunca crea bases de datos ni ejecuta sentencias de escritura.
     */
    public function diagnosticarDestinoServidor(
        string $host,
        int $puerto,
        string $usuario,
        string $clave,
        string $baseDatos,
        ?array $checkpoint = null
    ): array {
        $valNombre = $this->validarNombreBaseDatosSeguro($baseDatos);
        if (!$valNombre['ok']) {
            return [
                'ok'            => false,
                'conectado'     => false,
                'bd_existe'     => false,
                'clasificacion' => null,
                'mensaje'       => $valNombre['mensaje'],
            ];
        }
        $bdLimpia = $valNombre['nombre'];

        try {
            $pdoSrv = $this->conectarTemporal($host, $puerto, $usuario, $clave, null);
            $versionServidor = (string) $pdoSrv->query('SELECT VERSION()')->fetchColumn();
        } catch (PDOException $e) {
            $err = $this->construirErrorSeguro($e);
            $err['conectado'] = false;
            return $err;
        } catch (InvalidArgumentException $e) {
            return [
                'ok'        => false,
                'conectado' => false,
                'bd_existe' => false,
                'mensaje'   => $e->getMessage(),
            ];
        }

        // Comprobar existencia de la base mediante INFORMATION_SCHEMA.SCHEMATA
        if (!$this->existeBaseDatos($pdoSrv, $bdLimpia)) {
            $priv = $this->comprobarPrivilegioCrearBd($pdoSrv, $bdLimpia);
            $puedeCrear = (bool) $priv['puede_intentar'];

            return [
                'ok'                   => true,
                'conectado'            => true,
                'bd_existe'            => false,
                'version_servidor'     => $versionServidor,
                'clasificacion'        => $puedeCrear
                    ? self::CLASIFICACION_INEXISTENTE_CREABLE
                    : self::CLASIFICACION_INEXISTENTE_SIN_PRIVILEGIO,
                'permite_nueva'        => $puedeCrear,
                'requiere_crear_bd'    => $puedeCrear,
                'permite_adopcion'     => false,
                'permite_recuperacion' => false,
                'privilegios_create'   => $priv,
                'mensaje'              => $puedeCrear
                    ? 'Base de datos no encontrada. NewsCMS podrá crearla automáticamente durante la instalación. Se requiere un usuario MySQL con privilegios suficientes.'
                    : 'Base de datos no encontrada y el usuario MySQL no dispone de privilegios CREATE para crearla automáticamente.',
                'firma'                => [
                    'es_firma_valida'                   => false,
                    'total_tablas'                      => 0,
                    'tablas_existentes'                 => [],
                    'nucleo_faltantes'                  => self::TABLAS_FIRMA_NUCLEO,
                    'columnas_faltantes'                => [],
                    'complementarias_faltantes'         => self::TABLAS_COMPLEMENTARIAS,
                    'tablas_desconocidas'               => [],
                    'migraciones_opcionales_pendientes' => [],
                ],
                'resumen'              => [
                    'base_datos'   => $bdLimpia,
                    'total_tablas' => 0,
                    'conteos'      => [],
                ],
            ];
        }

        // La base existe: abrir PDO sobre el esquema y clasificar
        try {
            $pdoDb = $this->conectarTemporal($host, $puerto, $usuario, $clave, $bdLimpia);
            $diag = $this->detectarEstadoBaseDatos($pdoDb, $bdLimpia, $host, $puerto, $checkpoint);
            $diag['ok'] = true;
            $diag['conectado'] = true;
            $diag['bd_existe'] = true;
            $diag['requiere_crear_bd'] = false;
            $diag['version_servidor'] = $versionServidor;
            return $diag;
        } catch (PDOException $e) {
            $err = $this->construirErrorSeguro($e);
            $err['conectado'] = true;
            $err['bd_existe'] = true;
            return $err;
        }
    }

    /**
     * Comprueba conectividad PDO sin exponer credenciales en mensajes de error.
     */
    public function comprobarConexion(
        string $host,
        int $puerto,
        string $usuario,
        string $clave,
        string $baseDatos
    ): array {
        $bdLimpia = trim($baseDatos);
        if ($bdLimpia === '' || !preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $bdLimpia)) {
            return [
                'ok'                 => false,
                'bd_existe'          => false,
                'requiere_privilegio'=> false,
                'mensaje'            => 'Ingresa un nombre de base de datos válido (letras, números, guion o guion bajo).',
            ];
        }

        try {
            $pdo = $this->conectarTemporal($host, $puerto, $usuario, $clave, $bdLimpia);
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

            return [
                'ok'                  => true,
                'bd_existe'           => true,
                'requiere_privilegio' => false,
                'version_servidor'    => $version,
                'mensaje'             => 'Conexión establecida correctamente con la base de datos.',
            ];
        } catch (PDOException $e) {
            $codigoMysql = (int) ($e->errorInfo[1] ?? 0);

            // 1049: Unknown database — comprobar si al menos las credenciales del servidor son válidas
            if ($codigoMysql === 1049) {
                try {
                    $pdoSrv = $this->conectarTemporal($host, $puerto, $usuario, $clave, null);
                    $version = (string) $pdoSrv->query('SELECT VERSION()')->fetchColumn();
                    return [
                        'ok'                  => true,
                        'bd_existe'           => false,
                        'requiere_privilegio' => false,
                        'version_servidor'    => $version,
                        'mensaje'             => 'Conexión al servidor correcta, pero la base de datos indicada aún no existe.',
                    ];
                } catch (PDOException $e2) {
                    return $this->construirErrorSeguro($e2);
                }
            }

            return $this->construirErrorSeguro($e);
        } catch (InvalidArgumentException $e) {
            return [
                'ok'                  => false,
                'bd_existe'           => false,
                'requiere_privilegio' => false,
                'mensaje'             => $e->getMessage(),
            ];
        }
    }

    /**
     * Consulta en INFORMATION_SCHEMA las columnas existentes de las tablas indicadas.
     */
    public function obtenerColumnasCriticas(PDO $pdo, string $baseDatos): array
    {
        $stmt = $pdo->prepare(
            'SELECT TABLE_NAME, COLUMN_NAME
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = ?'
        );
        $stmt->execute([$baseDatos]);

        $mapa = [];
        foreach ($stmt->fetchAll() as $fila) {
            $tabla = (string) $fila['TABLE_NAME'];
            $col = (string) $fila['COLUMN_NAME'];
            $mapa[$tabla][$col] = true;
        }
        return $mapa;
    }

    /**
     * Evalúa si el esquema cumple la firma estructural real de NewsCMS (10 tablas núcleo + columnas críticas).
     */
    public function comprobarFirmaNewsCMS(PDO $pdo, string $baseDatos): array
    {
        $tablasExistentes = $this->listarTablasEsquema($pdo, $baseDatos);
        $setExistentes = array_fill_keys($tablasExistentes, true);
        $columnasPorTabla = $this->obtenerColumnasCriticas($pdo, $baseDatos);

        $nucleoFaltantes = [];
        $columnasFaltantes = [];
        foreach (self::COLUMNAS_CRITICAS_ESPERADAS as $tabla => $colsRequeridas) {
            if (!isset($setExistentes[$tabla])) {
                $nucleoFaltantes[] = $tabla;
                continue;
            }
            foreach ($colsRequeridas as $col) {
                if (!isset($columnasPorTabla[$tabla][$col])) {
                    $columnasFaltantes[] = "{$tabla}.{$col}";
                }
            }
        }

        $complementariasFaltantes = [];
        foreach (self::TABLAS_COMPLEMENTARIAS as $tablaComp) {
            if (!isset($setExistentes[$tablaComp])) {
                $complementariasFaltantes[] = $tablaComp;
            }
        }

        $conocidas = array_fill_keys(
            array_merge(self::TABLAS_FIRMA_NUCLEO, self::TABLAS_COMPLEMENTARIAS),
            true
        );
        $tablasDesconocidas = [];
        foreach ($tablasExistentes as $t) {
            if (!isset($conocidas[$t])) {
                $tablasDesconocidas[] = $t;
            }
        }

        $migracionesOpcionalesPendientes = [];
        if (isset($setExistentes['complementos']) && !isset($columnasPorTabla['complementos']['es_predeterminado'])) {
            $migracionesOpcionalesPendientes[] = 'complementos.es_predeterminado';
        }
        if (isset($setExistentes['temas']) && !isset($columnasPorTabla['temas']['es_predeterminado'])) {
            $migracionesOpcionalesPendientes[] = 'temas.es_predeterminado';
        }
        if (isset($setExistentes['etiquetas']) && !isset($columnasPorTabla['etiquetas']['clave_normalizada'])) {
            $migracionesOpcionalesPendientes[] = 'etiquetas.clave_normalizada';
        }

        $esFirmaValida = count($nucleoFaltantes) === 0
            && count($columnasFaltantes) === 0
            && count($tablasDesconocidas) === 0;

        return [
            'es_firma_valida'                   => $esFirmaValida,
            'total_tablas'                      => count($tablasExistentes),
            'tablas_existentes'                 => $tablasExistentes,
            'nucleo_faltantes'                  => $nucleoFaltantes,
            'columnas_faltantes'                => $columnasFaltantes,
            'complementarias_faltantes'         => $complementariasFaltantes,
            'tablas_desconocidas'               => $tablasDesconocidas,
            'migraciones_opcionales_pendientes' => $migracionesOpcionalesPendientes,
        ];
    }

    /**
     * Genera un resumen seguro de solo lectura (conteos por tabla conocida, sin datos personales).
     */
    public function obtenerResumenBaseDatos(PDO $pdo, string $baseDatos): array
    {
        $tablas = $this->listarTablasEsquema($pdo, $baseDatos);
        $conocidas = array_merge(self::TABLAS_FIRMA_NUCLEO, self::TABLAS_COMPLEMENTARIAS);
        $conteos = [];

        foreach ($tablas as $tabla) {
            if (!in_array($tabla, $conocidas, true)) {
                continue;
            }
            try {
                $conteos[$tabla] = (int) $pdo->query("SELECT COUNT(*) FROM `{$tabla}`")->fetchColumn();
            } catch (PDOException) {
                $conteos[$tabla] = null;
            }
        }

        return [
            'base_datos'   => $baseDatos,
            'total_tablas' => count($tablas),
            'conteos'      => $conteos,
        ];
    }

    /**
     * Clasifica la base de datos en uno de los 4 estados:
     * vacia | newscms_reconocido | parcial_recuperable | ajena_o_incompatible.
     */
    public function detectarEstadoBaseDatos(
        PDO $pdo,
        string $baseDatos,
        string $host = '',
        int $puerto = 3306,
        ?array $checkpoint = null
    ): array {
        $firma = $this->comprobarFirmaNewsCMS($pdo, $baseDatos);

        // A. Base de datos vacía
        if ($firma['total_tablas'] === 0) {
            return [
                'clasificacion' => self::CLASIFICACION_VACIA,
                'permite_nueva' => true,
                'permite_adopcion' => false,
                'permite_recuperacion' => false,
                'mensaje'       => 'La base de datos está vacía y lista para una instalación nueva de NewsCMS.',
                'firma'         => $firma,
                'resumen'       => $this->obtenerResumenBaseDatos($pdo, $baseDatos),
            ];
        }

        // B. Instalación NewsCMS reconocida por firma estructural completa
        if ($firma['es_firma_valida']) {
            return [
                'clasificacion' => self::CLASIFICACION_NEWSCMS_RECONOCIDO,
                'permite_nueva' => false,
                'permite_adopcion' => true,
                'permite_recuperacion' => false,
                'mensaje'       => 'Se reconoció una instalación válida de NewsCMS. Puedes adoptarla conservando todos los datos existentes.',
                'firma'         => $firma,
                'resumen'       => $this->obtenerResumenBaseDatos($pdo, $baseDatos),
            ];
        }

        // D. Instalación parcial recuperable SOLO si existe checkpoint verificado con huella de correspondencia
        if ($checkpoint !== null && count($firma['tablas_desconocidas']) === 0) {
            $verifCp = $this->validarCorrespondenciaCheckpoint($pdo, $baseDatos, $host, $puerto, $checkpoint, $firma);
            if ($verifCp['corresponde']) {
                return [
                    'clasificacion'        => self::CLASIFICACION_PARCIAL_RECUPERABLE,
                    'permite_nueva'        => false,
                    'permite_adopcion'     => false,
                    'permite_recuperacion' => true,
                    'mensaje'              => 'Se detectó una instalación interrumpida de NewsCMS verificada por checkpoint. Puede reanudarse de forma segura.',
                    'verificacion_checkpoint' => $verifCp,
                    'firma'                => $firma,
                    'resumen'              => $this->obtenerResumenBaseDatos($pdo, $baseDatos),
                ];
            }
        }

        // C. Base de datos ajena o estructura incompleta sin checkpoint válido
        return [
            'clasificacion'        => self::CLASIFICACION_AJENA_INCOMPATIBLE,
            'permite_nueva'        => false,
            'permite_adopcion'     => false,
            'permite_recuperacion' => false,
            'mensaje'              => 'La base de datos contiene tablas ajenas o una estructura incompleta que no corresponde a una instalación válida de NewsCMS.',
            'firma'                => $firma,
            'resumen'              => $this->obtenerResumenBaseDatos($pdo, $baseDatos),
        ];
    }

    /**
     * Valida correspondencia estricta entre el checkpoint local y la base de datos real:
     * 1) Coincidencia exacta de host, puerto y nombre de BD.
     * 2) Cero tablas ajenas al esquema oficial de NewsCMS.
     * 3) Existencia obligatoria de la tabla configuracion y de la clave interna 'instalador_huella'.
     * 4) Coincidencia criptográfica en tiempo constante mediante hash_equals().
     *
     * Nunca acepta una base parcial sin huella verificable (fail-closed).
     */
    public function validarCorrespondenciaCheckpoint(
        PDO $pdo,
        string $baseDatos,
        string $host,
        int $puerto,
        array $checkpoint,
        ?array $firma = null
    ): array {
        if (($checkpoint['modo'] ?? '') !== 'nueva') {
            return ['corresponde' => false, 'motivo' => 'El checkpoint activo no corresponde a una instalación nueva recuperable.'];
        }

        $coincideDestino = strtolower(trim($host)) === strtolower(trim((string) ($checkpoint['host'] ?? '')))
            && $puerto === (int) ($checkpoint['puerto'] ?? 0)
            && $baseDatos === (string) ($checkpoint['bd_nombre'] ?? '');

        if (!$coincideDestino) {
            return ['corresponde' => false, 'motivo' => 'El destino de base de datos no coincide con el checkpoint activo.'];
        }

        $firma = $firma ?? $this->comprobarFirmaNewsCMS($pdo, $baseDatos);
        if (count($firma['tablas_desconocidas']) > 0) {
            return ['corresponde' => false, 'motivo' => 'La base de datos contiene tablas ajenas al esquema de NewsCMS.'];
        }

        $huellaCheckpoint = strtolower(trim((string) ($checkpoint['huella_instalacion'] ?? '')));
        if ($huellaCheckpoint === '' || !preg_match('/^[a-f0-9]{64}$/', $huellaCheckpoint)) {
            return ['corresponde' => false, 'motivo' => 'El checkpoint no posee una huella de instalación válida.'];
        }

        if (!in_array('configuracion', $firma['tablas_existentes'], true)) {
            return [
                'corresponde' => false,
                'motivo'      => 'La tabla configuracion no existe; no es posible demostrar la correspondencia mediante huella.',
            ];
        }

        try {
            $stmt = $pdo->prepare('SELECT valor FROM configuracion WHERE clave = ? LIMIT 1');
            $stmt->execute(['instalador_huella']);
            $huellaBd = $stmt->fetchColumn();
        } catch (PDOException) {
            return ['corresponde' => false, 'motivo' => 'No se pudo consultar la huella de instalación en configuracion.'];
        }

        if (!is_string($huellaBd)) {
            // Excepción estrictamente acotada (Fase 3B0.2):
            // Solo si la interrupción ocurrió entre CREATE TABLE configuracion e INSERT instalador_huella.
            // Exige simultáneamente las 6 condiciones de seguridad; ante cualquier discrepancia, rechaza.
            $esPreHuellaValida = ($checkpoint['estado'] ?? '') === 'iniciada'
                && count($firma['tablas_existentes']) === 1
                && $firma['tablas_existentes'][0] === 'configuracion'
                && count($firma['tablas_desconocidas']) === 0;

            if ($esPreHuellaValida) {
                $colsMapa = $this->obtenerColumnasCriticas($pdo, $baseDatos);
                $colsConfig = array_keys($colsMapa['configuracion'] ?? []);
                sort($colsConfig);
                $estructuraExacta = ($colsConfig === ['clave', 'valor']);

                $filasConfig = -1;
                try {
                    $filasConfig = (int) $pdo->query('SELECT COUNT(*) FROM configuracion')->fetchColumn();
                } catch (PDOException) {
                    $filasConfig = -1;
                }

                if ($estructuraExacta && $filasConfig === 0) {
                    return [
                        'corresponde'                    => true,
                        'metodo'                         => 'configuracion_vacia_pre_huella',
                        'requiere_confirmacion_operador' => true,
                    ];
                }
            }

            return [
                'corresponde' => false,
                'motivo'      => 'La base de datos no contiene la huella interna instalador_huella; se rechaza la recuperación automática.',
            ];
        }

        $huellaBdLimpia = strtolower(trim($huellaBd));
        if (!preg_match('/^[a-f0-9]{64}$/', $huellaBdLimpia)) {
            return ['corresponde' => false, 'motivo' => 'La huella almacenada en base de datos tiene un formato inválido.'];
        }

        if (!hash_equals($huellaCheckpoint, $huellaBdLimpia)) {
            return ['corresponde' => false, 'motivo' => 'La huella de instalación en base de datos no coincide con el checkpoint local.'];
        }

        return ['corresponde' => true, 'metodo' => 'huella_bd_y_destino'];
    }

    /**
     * Lista únicamente los nombres de tablas del esquema consultado vía INFORMATION_SCHEMA.
     */
    private function listarTablasEsquema(PDO $pdo, string $baseDatos): array
    {
        $stmt = $pdo->prepare(
            'SELECT TABLE_NAME
             FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ?
             ORDER BY TABLE_NAME ASC'
        );
        $stmt->execute([$baseDatos, 'BASE TABLE']);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Traduce errores PDO a mensajes claros para el usuario sin exponer credenciales.
     */
    private function construirErrorSeguro(PDOException $e): array
    {
        $codigo = (int) ($e->errorInfo[1] ?? 0);
        $requierePrivilegio = in_array($codigo, [1044, 1142, 1227], true);

        $mensaje = match ($codigo) {
            1045       => 'Acceso denegado: verifica el usuario y la contraseña de la base de datos.',
            1044, 1142, 1227 => 'El usuario de base de datos no tiene los privilegios necesarios para inspeccionar este esquema.',
            2002       => 'No se pudo conectar al servidor de base de datos. Verifica que MariaDB/MySQL esté activo y el host/puerto sean correctos.',
            default    => 'No se pudo establecer conexión con la base de datos. Revisa los parámetros ingresados.',
        };

        return [
            'ok'                  => false,
            'bd_existe'           => false,
            'requiere_privilegio' => $requierePrivilegio,
            'codigo_sql'          => $codigo,
            'mensaje'             => $mensaje,
        ];
    }
}
