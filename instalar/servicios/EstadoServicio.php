<?php
declare(strict_types=1);

/**
 * NewsCMS Installer — Servicio de Estado de Instalación (Fase 1A: solo lectura)
 *
 * Reconoce los 6 estados posibles de NewsCMS validando el contenido real de:
 * - config/instalacion.php
 * - config/.instalacion_progreso.json
 * - config/.legacy_local
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado.');
}

final class EstadoServicio
{
    public const ESTADO_NO_INICIADA = 'no_iniciada';
    public const ESTADO_INICIADA    = 'iniciada';
    public const ESTADO_INCOMPLETA  = 'incompleta';
    public const ESTADO_RECUPERABLE = 'recuperable';
    public const ESTADO_FINALIZADA  = 'finalizada';
    public const ESTADO_LEGACY      = 'legacy';

    private const MODOS_VALIDOS = ['nueva', 'adopcion'];
    private const ESTADOS_CHECKPOINT_VALIDOS = [
        'iniciada',
        'esquema_creado',
        'semillas_cargadas',
        'extensiones_registradas',
        'pendiente_archivos_finales',
    ];

    private string $dirConfig;

    public function __construct(?string $dirConfig = null)
    {
        $this->dirConfig = $dirConfig !== null
            ? rtrim($dirConfig, '/\\')
            : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config';
    }

    public function obtenerRutaInstalacion(): string
    {
        return $this->dirConfig . DIRECTORY_SEPARATOR . 'instalacion.php';
    }

    public function obtenerRutaCheckpoint(): string
    {
        return $this->dirConfig . DIRECTORY_SEPARATOR . '.instalacion_progreso.json';
    }

    public function obtenerRutaLegacy(): string
    {
        return $this->dirConfig . DIRECTORY_SEPARATOR . '.legacy_local';
    }

    /**
     * Lee y valida estructuralmente config/instalacion.php.
     * No asume que la mera existencia del archivo signifique una instalación válida.
     */
    public function leerArchivoInstalacion(): ?array
    {
        $ruta = $this->obtenerRutaInstalacion();
        if (!is_file($ruta) || !is_readable($ruta)) {
            return null;
        }

        try {
            $datos = include $ruta;
        } catch (Throwable) {
            return null;
        }

        if (!is_array($datos)) {
            return null;
        }

        $instalado = ($datos['instalado'] ?? null) === true;
        $modo = (string) ($datos['modo'] ?? '');
        $version = trim((string) ($datos['version'] ?? ''));
        $fecha = trim((string) ($datos['fecha'] ?? ''));

        if (
            !$instalado ||
            !in_array($modo, self::MODOS_VALIDOS, true) ||
            $version === '' ||
            $fecha === ''
        ) {
            return null;
        }

        return [
            'instalado' => true,
            'modo'      => $modo,
            'perfil'    => (string) ($datos['perfil'] ?? 'estandar'),
            'version'   => $version,
            'fecha'     => $fecha,
        ];
    }

    /**
     * Indica si NewsCMS cuenta con una instalación formal finalizada y válida.
     */
    public function estaInstalado(): bool
    {
        return $this->leerArchivoInstalacion() !== null;
    }

    /**
     * Indica si existe un marcador explícito de compatibilidad Legacy local
     * (solo aplica cuando aún no existe config/instalacion.php válido).
     */
    public function esInstalacionLegacy(): bool
    {
        if ($this->estaInstalado()) {
            return false;
        }

        if (getenv('NEWSCMS_LEGACY_LOCAL') === '1') {
            return true;
        }

        $ruta = $this->obtenerRutaLegacy();
        if (!is_file($ruta) || !is_readable($ruta)) {
            return false;
        }

        $contenido = trim((string) @file_get_contents($ruta));
        return $contenido !== '' && in_array(strtolower($contenido), ['1', 'true', 'legacy', 'activo'], true);
    }

    /**
     * Indica si existe un archivo de checkpoint estructuralmente válido.
     */
    public function existeCheckpoint(): bool
    {
        return $this->leerCheckpoint() !== null;
    }

    /**
     * Lee y valida config/.instalacion_progreso.json.
     * Rechaza checkpoints corruptos o que contengan campos sensibles prohibidos.
     */
    public function leerCheckpoint(): ?array
    {
        $ruta = $this->obtenerRutaCheckpoint();
        if (!is_file($ruta) || !is_readable($ruta)) {
            return null;
        }

        $raw = @file_get_contents($ruta);
        if ($raw === false || trim($raw) === '') {
            return null;
        }

        $datos = json_decode($raw, true);
        if (!is_array($datos)) {
            return null;
        }

        // Prohibir explícitamente cualquier campo de contraseña en el checkpoint
        foreach (['password', 'pass', 'clave', 'contrasena', 'db_pass'] as $prohibido) {
            if (array_key_exists($prohibido, $datos)) {
                return null;
            }
        }

        $estado = (string) ($datos['estado'] ?? '');
        $modo = (string) ($datos['modo'] ?? '');
        $token = (string) ($datos['token_instalacion'] ?? '');
        $host = trim((string) ($datos['host'] ?? ''));
        $puerto = (int) ($datos['puerto'] ?? 0);
        $bdNombre = trim((string) ($datos['bd_nombre'] ?? ''));
        $pasos = $datos['pasos_completados'] ?? null;
        $huella = trim((string) ($datos['huella_instalacion'] ?? ''));

        if (
            !in_array($estado, self::ESTADOS_CHECKPOINT_VALIDOS, true) ||
            !in_array($modo, self::MODOS_VALIDOS, true) ||
            !preg_match('/^[a-f0-9]{64}$/i', $token) ||
            $host === '' ||
            $puerto <= 0 ||
            $puerto > 65535 ||
            $bdNombre === '' ||
            !is_array($pasos)
        ) {
            return null;
        }

        return [
            'estado'             => $estado,
            'modo'               => $modo,
            'perfil'             => (string) ($datos['perfil'] ?? 'estandar'),
            'flujo'              => (string) ($datos['flujo'] ?? 'legado'),
            'token_instalacion'  => strtolower($token),
            'huella_instalacion' => $huella,
            'host'               => $host,
            'puerto'             => $puerto,
            'bd_nombre'          => $bdNombre,
            'pasos_completados'  => array_values(array_filter($pasos, 'is_string')),
            'actualizado_en'     => (string) ($datos['actualizado_en'] ?? ''),
        ];
    }

    /**
     * Determina el estado general de la instalación entre los 6 estados definidos.
     */
    public function obtenerEstadoActual(): string
    {
        if ($this->estaInstalado()) {
            return self::ESTADO_FINALIZADA;
        }

        $rutaCheckpoint = $this->obtenerRutaCheckpoint();
        if (is_file($rutaCheckpoint)) {
            $checkpoint = $this->leerCheckpoint();
            if ($checkpoint === null) {
                return self::ESTADO_INCOMPLETA;
            }
            if ($checkpoint['estado'] === 'iniciada' && count($checkpoint['pasos_completados']) === 0) {
                return self::ESTADO_INICIADA;
            }
            return self::ESTADO_RECUPERABLE;
        }

        if ($this->esInstalacionLegacy()) {
            return self::ESTADO_LEGACY;
        }

        return self::ESTADO_NO_INICIADA;
    }

    /**
     * Determina si el instalador debe bloquearse por completo (HTTP 403).
     * Solo se bloquea cuando existe una instalación finalizada válida.
     */
    public function debeBloquearInstalador(): bool
    {
        return $this->estaInstalado();
    }

    /**
     * Indica si el controlador raíz puede servir el portal público.
     */
    public function puedeServirPortal(): bool
    {
        return $this->estaInstalado() || $this->esInstalacionLegacy();
    }

    /**
     * Devuelve un diagnóstico estructurado sin exponer credenciales.
     */
    public function obtenerDiagnosticoEstado(): array
    {
        $instalacion = $this->leerArchivoInstalacion();
        $checkpoint = $this->leerCheckpoint();

        return [
            'estado'               => $this->obtenerEstadoActual(),
            'instalado'            => $instalacion !== null,
            'legacy'               => $this->esInstalacionLegacy(),
            'bloqueado'            => $this->debeBloquearInstalador(),
            'puede_servir_portal'  => $this->puedeServirPortal(),
            'tiene_checkpoint'     => $checkpoint !== null,
            'checkpoint_estado'    => $checkpoint['estado'] ?? null,
            'checkpoint_pasos'     => $checkpoint['pasos_completados'] ?? [],
            'instalacion_metadata' => $instalacion,
        ];
    }
}
