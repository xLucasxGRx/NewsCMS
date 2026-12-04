<?php
declare(strict_types=1);

/**
 * NewsCMS Installer — Interfaz Principal de Instalación (Fase 3A)
 *
 * Evalúa el estado desde el servidor mediante EstadoServicio antes de renderizar la UI:
 * - Si NewsCMS ya está formalmente instalado: HTTP 403 (instalador bloqueado).
 * - Si config/instalacion.php está malformado: HTTP 503 (estado inválido controlado).
 * - En modo no_iniciada, legacy, iniciada, recuperable o incompleta: muestra el asistente de 6 etapas.
 */

require_once __DIR__ . '/servicios/EstadoServicio.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

$dirConfig = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config';
$estadoServicio = new EstadoServicio($dirConfig);

// 1. Pantalla de administración local cuando NewsCMS ya está formalmente instalado (Fase 5.9)
if ($estadoServicio->debeBloquearInstalador()) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $esHttpsSes = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $esHttpsSes,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }
    if (empty($_SESSION['instalador_gestion_csrf'])) {
        $_SESSION['instalador_gestion_csrf'] = bin2hex(random_bytes(32));
    }
    $csrfGestion = (string) $_SESSION['instalador_gestion_csrf'];

    // Detección dinámica del esquema, host, puerto real de Apache y URL del proyecto (sin valores fijos)
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $esquema = $esHttps ? 'https' : 'http';
    $hostHeader = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $hostSinPuerto = preg_replace('/:\d+$/', '', $hostHeader) ?: 'localhost';
    $puertoDetectado = (int) ($_SERVER['SERVER_PORT'] ?? 0);
    if ($puertoDetectado <= 0 && preg_match('/:(\d+)$/', $hostHeader, $mPuerto)) {
        $puertoDetectado = (int) $mPuerto[1];
    }
    if ($puertoDetectado <= 0) {
        $puertoDetectado = $esHttps ? 443 : 80;
    }
    $puertoEnUrl = (($esHttps && $puertoDetectado === 443) || (!$esHttps && $puertoDetectado === 80))
        ? ''
        : ':' . $puertoDetectado;
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/NewsCMS/instalar/index.php')));
    $rutaBaseProyecto = preg_replace('#/instalar$#', '', rtrim($scriptDir, '/')) . '/';
    $urlPortalReal = "{$esquema}://{$hostSinPuerto}{$puertoEnUrl}{$rutaBaseProyecto}";
    $urlEsc = htmlspecialchars($urlPortalReal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $csrfEsc = htmlspecialchars($csrfGestion, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>NewsCMS — Administración local</title>
  <link rel="stylesheet" href="css/instalar.css">
</head>
<body class="pantalla-gestion-local">
  <main class="panel-gestion-local" role="main">
    <header class="cabecera-gestion-local">
      <div class="marca-gestion-local">
        <span class="insignia-logo" aria-hidden="true">N</span>
        <div>
          <h1>NewsCMS</h1>
          <span class="estado-instalado-badge">Instalado</span>
        </div>
      </div>

      <dl class="meta-gestion-local">
        <div><dt>Proyecto</dt><dd>NewsCMS</dd></div>
        <div><dt>Dirección</dt><dd><code><?php echo $urlEsc; ?></code></dd></div>
        <div><dt>Puerto</dt><dd><?php echo $puertoDetectado; ?></dd></div>
        <div><dt>Estado</dt><dd>Instalado</dd></div>
      </dl>
    </header>

    <div class="acciones-gestion-local" role="group" aria-label="Acciones locales de NewsCMS">
      <a class="btn-gestion-local" href="<?php echo $urlEsc; ?>" target="_blank" rel="noopener">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
          <polyline points="15 3 21 3 21 9"/>
          <line x1="10" y1="14" x2="21" y2="3"/>
        </svg>
        <span>Abrir portal</span>
      </a>

      <button type="button" class="btn-gestion-local" id="btn-abrir-carpeta">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
        </svg>
        <span>Abrir carpeta</span>
      </button>

      <button type="button" class="btn-gestion-local btn-gestion-peligro" id="btn-desinstalar">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="3 6 5 6 21 6"/>
          <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
          <path d="M10 11v6"/>
          <path d="M14 11v6"/>
          <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
        </svg>
        <span>Desinstalar</span>
      </button>
    </div>

    <div id="mensaje-gestion-local" class="mensaje-gestion-local" role="status" hidden></div>

    <div id="modal-desinstalar" class="modal-desinstalar" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-desinstalar" hidden>
      <div class="modal-desinstalar-caja">
        <h2 id="titulo-modal-desinstalar">Confirmar desinstalación definitiva</h2>
        <p>
          Se eliminará permanentemente la instalación actual de NewsCMS y su base de datos en MariaDB. Esta acción no crea copias de seguridad y no se puede deshacer. El código fuente del proyecto se conservará intacto.
        </p>
        <div class="modal-desinstalar-acciones">
          <button type="button" class="btn-modal-cancelar" id="btn-cancelar-desinstalar">Cancelar</button>
          <button type="button" class="btn-modal-peligro" id="btn-confirmar-desinstalar">Sí, desinstalar</button>
        </div>
      </div>
    </div>
  </main>

  <script>
  (function () {
    "use strict";
    const CSRF_GESTION = "<?php echo $csrfEsc; ?>";
    const btnCarpeta = document.getElementById("btn-abrir-carpeta");
    const btnDesinstalar = document.getElementById("btn-desinstalar");
    const modal = document.getElementById("modal-desinstalar");
    const btnCancelar = document.getElementById("btn-cancelar-desinstalar");
    const btnConfirmar = document.getElementById("btn-confirmar-desinstalar");
    const mensajeBox = document.getElementById("mensaje-gestion-local");

    function mostrarMensaje(texto, esError) {
      mensajeBox.textContent = texto;
      mensajeBox.className = "mensaje-gestion-local " + (esError ? "es-error" : "es-ok");
      mensajeBox.hidden = false;
    }

    async function enviarAccionGestion(payload) {
      const resp = await fetch("gestion_local.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-CSRF-Token": CSRF_GESTION
        },
        credentials: "same-origin",
        body: JSON.stringify(payload)
      });
      const texto = await resp.text();
      let data = null;
      try {
        data = texto ? JSON.parse(texto) : null;
      } catch {
        return {
          ok: false,
          status: resp.status,
          mensaje: `Respuesta inesperada del servidor (HTTP ${resp.status}).`
        };
      }
      return {
        ok: resp.ok && Boolean(data && data.ok),
        status: resp.status,
        data: data || {},
        mensaje: (data && data.mensaje) || `Error del servidor (HTTP ${resp.status}).`
      };
    }

    btnCarpeta.addEventListener("click", async () => {
      btnCarpeta.disabled = true;
      try {
        const res = await enviarAccionGestion({ accion: "abrir_carpeta" });
        mostrarMensaje(res.mensaje, !res.ok);
      } catch {
        mostrarMensaje("No se pudo establecer conexión con el servidor local.", true);
      } finally {
        btnCarpeta.disabled = false;
      }
    });

    btnDesinstalar.addEventListener("click", () => {
      modal.hidden = false;
    });

    btnCancelar.addEventListener("click", () => {
      modal.hidden = true;
    });

    btnConfirmar.addEventListener("click", async () => {
      btnConfirmar.disabled = true;
      btnCancelar.disabled = true;
      btnConfirmar.textContent = "Desinstalando...";
      try {
        const res = await enviarAccionGestion({ accion: "desinstalar", confirmado: true });
        if (res.ok) {
          window.location.href = (res.data && res.data.redirigir) || "index.php";
          return;
        }
        modal.hidden = true;
        mostrarMensaje(res.mensaje, true);
      } catch {
        modal.hidden = true;
        mostrarMensaje("No se pudo establecer conexión con el servidor local durante la desinstalación.", true);
      } finally {
        btnConfirmar.disabled = false;
        btnCancelar.disabled = false;
        btnConfirmar.textContent = "Sí, desinstalar";
      }
    });
  })();
  </script>
</body>
</html>
    <?php
    exit;
}

// 2. Estado inválido: archivo instalacion.php presente pero malformado o contradictorio
$instalacionMalformada = is_file($estadoServicio->obtenerRutaInstalacion())
    && !$estadoServicio->estaInstalado();

if ($instalacionMalformada) {
    http_response_code(503);
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Estado inválido — NewsCMS Installer</title>
  <link rel="stylesheet" href="css/instalar.css">
</head>
<body class="estado-pantalla-unica">
  <main class="tarjeta-bloqueo" role="main">
    <div class="marca-bloqueo">
      <span class="insignia-logo" aria-hidden="true">N</span>
      <div>
        <h1>NewsCMS Installer</h1>
        <p class="subtitulo-bloqueo">Estado de configuración no verificable</p>
      </div>
    </div>
    <div class="alerta alerta-error" role="alert">
      <strong>Configuración contradictoria o dañada.</strong> Se detectó un archivo <code>config/instalacion.php</code> que no pudo verificarse correctamente. Por seguridad, el asistente no continuará automáticamente.
    </div>
    <p class="texto-secundario">Revisa el archivo de instalación o restaura tu copia de seguridad antes de reintentar.</p>
  </main>
</body>
</html>
    <?php
    exit;
}

$estadoInicial = $estadoServicio->obtenerEstadoActual();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Instalador de NewsCMS — Asistente de configuración</title>
  <link rel="stylesheet" href="css/instalar.css">
</head>
<body data-estado-servidor="<?php echo htmlspecialchars($estadoInicial, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
  <div class="layout-instalador">
    <!-- Barra lateral de escritorio / indicador compacto en móvil -->
    <aside class="sidebar-instalador" aria-label="Progreso de instalación">
      <div class="sidebar-marca">
        <div class="insignia-logo" aria-hidden="true">N</div>
        <div>
          <strong class="marca-titulo">NewsCMS</strong>
          <span class="marca-version">1.0.0</span>
        </div>
      </div>

      <div class="progreso-movil" aria-live="polite">
        <span class="progreso-movil-texto" id="progreso-movil-texto">Etapa 1 de 6 — Idioma</span>
        <div class="barra-mini">
          <div class="barra-mini-relleno" id="barra-mini-relleno" style="width: 16.66%;"></div>
        </div>
      </div>

      <nav class="lista-etapas-nav" aria-label="Etapas del instalador">
        <ol class="lista-etapas" id="lista-etapas">
          <li class="etapa-item activa" data-etapa="1" aria-current="step">
            <span class="etapa-indicador" aria-hidden="true">1</span>
            <span class="etapa-texto">
              <span class="etapa-nombre">Elegir idioma</span>
              <span class="etapa-desc">Idioma de la interfaz</span>
            </span>
          </li>
          <li class="etapa-item pendiente" data-etapa="2">
            <span class="etapa-indicador" aria-hidden="true">2</span>
            <span class="etapa-texto">
              <span class="etapa-nombre">Seleccionar perfil</span>
              <span class="etapa-desc">NewsCMS Estándar</span>
            </span>
          </li>
          <li class="etapa-item pendiente" data-etapa="3">
            <span class="etapa-indicador" aria-hidden="true">3</span>
            <span class="etapa-texto">
              <span class="etapa-nombre">Verificar requisitos</span>
              <span class="etapa-desc">Entorno del servidor</span>
            </span>
          </li>
          <li class="etapa-item pendiente" data-etapa="4">
            <span class="etapa-indicador" aria-hidden="true">4</span>
            <span class="etapa-texto">
              <span class="etapa-nombre">Configurar base de datos</span>
              <span class="etapa-desc">Conexión y diagnóstico</span>
            </span>
          </li>
          <li class="etapa-item pendiente" data-etapa="5">
            <span class="etapa-indicador" aria-hidden="true">5</span>
            <span class="etapa-texto">
              <span class="etapa-nombre">Configurar portal</span>
              <span class="etapa-desc">Sitio y administrador</span>
            </span>
          </li>
          <li class="etapa-item pendiente" data-etapa="6">
            <span class="etapa-indicador" aria-hidden="true">6</span>
            <span class="etapa-texto">
              <span class="etapa-nombre">Instalar NewsCMS</span>
              <span class="etapa-desc">Instalación y cierre</span>
            </span>
          </li>
        </ol>
      </nav>

      <div class="sidebar-estado" id="sidebar-estado">
        <span class="pildora-estado" id="pildora-estado-servidor">Instalación nueva</span>
      </div>
    </aside>

    <!-- Área principal -->
    <div class="area-contenido">
      <header class="encabezado-instalador">
        <h1 id="titulo-etapa-actual">Elegir idioma</h1>
      </header>

      <!-- Aviso contextual según estado real del backend -->
      <div id="banner-contexto" class="alerta" role="status" hidden></div>

      <main class="panel-principal" role="main">
        <!-- ETAPA 1: IDIOMA -->
        <section class="panel-etapa" data-panel="1" aria-labelledby="h2-etapa-1">
          <h2 id="h2-etapa-1" class="sr-only">Elegir idioma</h2>
          <p class="intro-etapa">
            Selecciona el idioma en el que deseas ejecutar el asistente de instalación de NewsCMS.
          </p>

          <div class="campo-grupo">
            <label for="select-idioma" class="campo-etiqueta">Idioma de instalación</label>
            <select id="select-idioma" name="idioma" class="campo-control">
              <option value="es" selected>Español (es) — Predeterminado</option>
            </select>
          </div>
        </section>

        <!-- ETAPA 2: PERFIL (Fase 5.4: diseño minimalista sin tarjetas ni avisos recargados) -->
        <section class="panel-etapa" data-panel="2" aria-labelledby="h2-etapa-2" hidden>
          <h2 id="h2-etapa-2" class="sr-only">Seleccionar perfil de instalación</h2>
          <p class="intro-etapa">
            Selecciona el perfil que deseas utilizar para instalar NewsCMS.
          </p>

          <fieldset class="grupo-perfil">
            <legend class="sr-only">Perfil de instalación</legend>
            <label class="opcion-perfil">
              <input type="radio" name="perfil" value="estandar" checked>
              <span class="opcion-perfil-texto">
                <strong class="opcion-perfil-titulo">NewsCMS Estándar</strong>
                <span class="opcion-perfil-desc">
                  Instala el núcleo de NewsCMS con las herramientas esenciales para gestionar noticias, usuarios, categorías, permisos y contenido editorial.
                </span>
              </span>
            </label>
          </fieldset>
        </section>

        <!-- ETAPA 3: REQUISITOS -->
        <section class="panel-etapa" data-panel="3" aria-labelledby="h2-etapa-3" hidden>
          <h2 id="h2-etapa-3" class="sr-only">Verificar requisitos</h2>
          <div class="cabecera-seccion-inline">
            <p class="intro-etapa">
              Comprobación en solo lectura del entorno PHP, extensiones, permisos de directorios y archivos esenciales de NewsCMS.
            </p>
            <button type="button" class="btn btn-secundario btn-sm" id="btn-reverificar-req">
              Volver a verificar
            </button>
          </div>

          <div id="resumen-requisitos" class="alerta" role="status" hidden></div>

          <div id="contenedor-requisitos" class="lista-requisitos" aria-live="polite">
            <p class="cargando-texto">Evaluando requisitos del servidor...</p>
          </div>
        </section>

        <!-- ETAPA 4: BASE DE DATOS (Fase 5.5: diseño minimalista ref. Drupal 10) -->
        <section class="panel-etapa" data-panel="4" aria-labelledby="h2-etapa-4" hidden>
          <h2 id="h2-etapa-4" class="sr-only">Configurar base de datos</h2>
          <p class="intro-etapa">
            Introduce los datos de acceso al servidor MariaDB/MySQL para configurar la base de datos de NewsCMS.
          </p>

          <form id="form-base-datos" class="formulario-bd" novalidate autocomplete="off">
            <div class="campo-grupo">
              <label for="bd-nombre" class="campo-etiqueta">Nombre de la base de datos <span class="req">*</span></label>
              <input type="text" id="bd-nombre" name="srv_db_schema" class="campo-control" value="" required maxlength="64" placeholder="Ej. newscms_db" autocomplete="one-time-code">
              <span class="campo-error" id="err-bd-nombre" aria-live="polite"></span>
            </div>

            <div class="campo-grupo">
              <label for="bd-usuario" class="campo-etiqueta">Usuario de base de datos <span class="req">*</span></label>
              <input type="text" id="bd-usuario" name="srv_db_ident" class="campo-control" required maxlength="80" autocomplete="one-time-code" readonly placeholder="root">
              <span class="campo-error" id="err-bd-usuario" aria-live="polite"></span>
            </div>

            <div class="campo-grupo">
              <label for="bd-clave" class="campo-etiqueta">Contraseña</label>
              <input type="password" id="bd-clave" name="srv_db_secret" class="campo-control" autocomplete="new-password" readonly placeholder="Opcional en servidor local">
              <span class="campo-error" id="err-bd-clave" aria-live="polite"></span>
            </div>

            <details class="opciones-avanzadas-bd" id="opciones-avanzadas-bd">
              <summary>Opciones avanzadas</summary>
              <div class="opciones-avanzadas-contenido">
                <div class="campo-grupo">
                  <label for="bd-host" class="campo-etiqueta">Servidor (Host) <span class="req">*</span></label>
                  <input type="text" id="bd-host" name="srv_db_host" class="campo-control" value="127.0.0.1" required maxlength="120" placeholder="127.0.0.1" autocomplete="off">
                  <span class="campo-error" id="err-bd-host" aria-live="polite"></span>
                </div>

                <div class="campo-grupo">
                  <label for="bd-puerto" class="campo-etiqueta">Puerto <span class="req">*</span></label>
                  <input type="number" id="bd-puerto" name="srv_db_port" class="campo-control" value="3306" required min="1" max="65535" placeholder="3306" autocomplete="off">
                  <span class="campo-error" id="err-bd-puerto" aria-live="polite"></span>
                </div>
              </div>
            </details>
          </form>

          <div id="resultado-conexion" class="bloque-diagnostico" aria-live="polite" hidden></div>
        </section>

        <!-- ETAPA 5: CONFIGURAR PORTAL (Fase 5.7: antes de crear la base de datos) -->
        <section class="panel-etapa" data-panel="5" aria-labelledby="h2-etapa-5" hidden>
          <h2 id="h2-etapa-5" class="sr-only">Configurar portal</h2>

          <div id="bloque-etapa6-nueva">
            <form id="form-config-final" class="formulario-config-final" novalidate autocomplete="off">
              <fieldset class="seccion-config-final">
                <legend>Información del sitio</legend>

                <div class="campo-grupo">
                  <label for="cfg-nombre-portal" class="campo-etiqueta">Nombre del sitio <span class="req">*</span></label>
                  <input type="text" id="cfg-nombre-portal" name="nombre_portal" class="campo-control" value="" required maxlength="80" placeholder="Nombre de tu portal" autocomplete="off">
                  <span class="campo-error" id="err-cfg-nombre-portal" aria-live="polite"></span>
                </div>

                <div class="campo-grupo">
                  <label for="cfg-subtitulo" class="campo-etiqueta">Subtítulo del sitio (opcional)</label>
                  <input type="text" id="cfg-subtitulo" name="subtitulo_portal" class="campo-control" value="" maxlength="150" placeholder="Descripción breve de tu portal" autocomplete="off">
                  <span class="campo-error" id="err-cfg-subtitulo" aria-live="polite"></span>
                </div>

                <div class="campo-grupo">
                  <label for="cfg-correo-contacto" class="campo-etiqueta">Correo electrónico de contacto</label>
                  <input type="email" id="cfg-correo-contacto" name="correo_contacto" class="campo-control" value="" maxlength="150" placeholder="contacto@ejemplo.edu" autocomplete="off">
                  <span class="campo-error" id="err-cfg-correo-contacto" aria-live="polite"></span>
                </div>
              </fieldset>

              <fieldset class="seccion-config-final">
                <legend>Cuenta del administrador</legend>

                <div class="campo-grupo">
                  <label for="adm-nombre" class="campo-etiqueta">Nombre completo <span class="req">*</span></label>
                  <input type="text" id="adm-nombre" name="admin_nombre" class="campo-control" required maxlength="120" placeholder="Nombre del administrador">
                  <span class="campo-error" id="err-adm-nombre" aria-live="polite"></span>
                </div>

                <div class="campo-grupo">
                  <label for="adm-usuario" class="campo-etiqueta">Nombre de usuario <span class="req">*</span></label>
                  <input type="text" id="adm-usuario" name="admin_usuario" class="campo-control" required minlength="3" maxlength="60" placeholder="admin">
                  <p class="campo-ayuda">Entre 3 y 60 caracteres: letras, números, punto, guion o guion bajo.</p>
                  <span class="campo-error" id="err-adm-usuario" aria-live="polite"></span>
                </div>

                <div class="campo-grupo">
                  <label for="adm-pass" class="campo-etiqueta">Contraseña <span class="req">*</span></label>
                  <div class="campo-clave-envoltura">
                    <input type="password" id="adm-pass" name="admin_contrasena" class="campo-control" required minlength="10" autocomplete="new-password" placeholder="Mínimo 10 caracteres">
                    <button type="button" class="btn-ver-clave" data-toggle-clave="adm-pass" aria-label="Mostrar u ocultar contraseña" aria-pressed="false">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/>
                        <circle cx="12" cy="12" r="3"/>
                      </svg>
                    </button>
                  </div>
                  <div class="fortaleza-clave" id="fortaleza-clave" hidden>
                    <div class="fortaleza-barra"><div class="fortaleza-barra-relleno" id="fortaleza-barra-relleno"></div></div>
                    <span class="fortaleza-texto" id="fortaleza-texto"></span>
                  </div>
                  <span class="campo-error" id="err-adm-pass" aria-live="polite"></span>
                </div>

                <div class="campo-grupo">
                  <label for="adm-pass2" class="campo-etiqueta">Confirmar contraseña <span class="req">*</span></label>
                  <div class="campo-clave-envoltura">
                    <input type="password" id="adm-pass2" name="admin_confirmar" class="campo-control" required minlength="10" autocomplete="new-password" placeholder="Repite la contraseña">
                    <button type="button" class="btn-ver-clave" data-toggle-clave="adm-pass2" aria-label="Mostrar u ocultar confirmación de contraseña" aria-pressed="false">
                      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/>
                        <circle cx="12" cy="12" r="3"/>
                      </svg>
                    </button>
                  </div>
                  <span class="coincidencia-clave" id="coincidencia-clave" aria-live="polite" hidden></span>
                  <span class="campo-error" id="err-adm-pass2" aria-live="polite"></span>
                </div>

                <div class="campo-grupo">
                  <label for="adm-correo" class="campo-etiqueta">Correo electrónico <span class="req">*</span></label>
                  <input type="email" id="adm-correo" name="admin_correo" class="campo-control" required maxlength="150" placeholder="admin@ejemplo.edu">
                  <span class="campo-error" id="err-adm-correo" aria-live="polite"></span>
                </div>
              </fieldset>

              <div id="resultado-validacion-etapa6" class="alerta" role="status" hidden></div>

              <div class="acciones-inline">
                <button type="submit" class="btn btn-primario" id="btn-validar-etapa6">
                  Finalizar instalación
                </button>
              </div>
            </form>
          </div>
        </section>

        <!-- ETAPA 6: INSTALAR NEWSCMS (única etapa que crea BD, tablas, admin y archivos definitivos) -->
        <section class="panel-etapa" data-panel="6" aria-labelledby="h2-etapa-6" hidden>
          <h2 id="h2-etapa-6" class="sr-only">Instalando NewsCMS</h2>

          <div id="bloque-progreso-etapa6">
            <p class="intro-etapa">
              Espera mientras NewsCMS crea la base de datos, instala el núcleo y configura tu portal.
            </p>

            <div class="bloque-progreso-instalacion">
              <div class="progreso-cabecera">
                <span id="actividad-instalacion" class="progreso-actividad">Creando la base de datos...</span>
                <strong id="porcentaje-instalacion" class="progreso-porcentaje">0%</strong>
              </div>
              <div class="barra-progreso" role="progressbar" id="barra-progreso-aria" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                <div class="barra-progreso-relleno" id="barra-progreso-relleno" style="width: 0%;"></div>
              </div>

              <ul class="lista-pasos-motor" id="lista-pasos-motor">
                <li class="paso-motor pendiente" data-hito="bd_verificada"><span class="punto" aria-hidden="true"></span><span>Creando la base de datos.</span></li>
                <li class="paso-motor pendiente" data-hito="huella_registrada"><span class="punto" aria-hidden="true"></span><span>Creando la estructura del sistema.</span></li>
                <li class="paso-motor pendiente" data-hito="esquema_creado"><span class="punto" aria-hidden="true"></span><span>Creando las tablas del núcleo.</span></li>
                <li class="paso-motor pendiente" data-hito="semillas_cargadas"><span class="punto" aria-hidden="true"></span><span>Cargando categorías y configuración base.</span></li>
                <li class="paso-motor pendiente" data-hito="semillas_cargadas"><span class="punto" aria-hidden="true"></span><span>Registrando permisos del sistema.</span></li>
                <li class="paso-motor pendiente" data-hito="extensiones_registradas"><span class="punto" aria-hidden="true"></span><span>Verificando núcleo sin extensiones preinstaladas.</span></li>
                <li class="paso-motor pendiente" data-hito="admin_creado"><span class="punto" aria-hidden="true"></span><span>Creando cuenta del administrador y configuración definitiva.</span></li>
                <li class="paso-motor pendiente" data-hito="finalizada"><span class="punto" aria-hidden="true"></span><span>Finalizando y asegurando el sitio.</span></li>
              </ul>
            </div>

            <div id="resultado-ejecucion-etapa5" class="alerta" role="status" hidden></div>

            <div class="acciones-inline" id="acciones-recuperacion-etapa5" hidden>
              <button type="button" class="btn btn-primario" id="btn-reanudar-instalacion">
                Reanudar instalación
              </button>
            </div>
          </div>

          <!-- Pantalla final tras confirmación del backend -->
          <div id="bloque-instalacion-finalizada" hidden>
            <div class="alerta alerta-exito" role="status">
              <strong>¡NewsCMS instalado correctamente!</strong><br>
              <span id="mensaje-finalizacion-ok">El sitio quedó configurado y listo para usar.</span>
            </div>
            <div class="acciones-bloqueo">
              <a class="btn btn-primario" href="../">Ir al portal público</a>
              <a class="btn btn-secundario" href="../acceso.html">Iniciar sesión en el panel</a>
            </div>
          </div>
        </section>

        <!-- Barra de navegación inferior entre etapas -->
        <div class="navegacion-etapas">
          <button type="button" class="btn btn-secundario" id="btn-anterior" disabled>
            &larr; Anterior
          </button>
          <button type="button" class="btn btn-primario" id="btn-siguiente">
            Guardar y continuar
          </button>
        </div>
      </main>
    </div>
  </div>

  <script src="js/instalar.js" defer></script>
</body>
</html>
