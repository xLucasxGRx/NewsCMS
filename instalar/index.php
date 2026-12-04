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

// 1. Bloqueo estricto cuando NewsCMS ya está formalmente instalado
if ($estadoServicio->debeBloquearInstalador()) {
    http_response_code(403);
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Instalador bloqueado — NewsCMS</title>
  <link rel="stylesheet" href="css/instalar.css">
</head>
<body class="estado-pantalla-unica">
  <main class="tarjeta-bloqueo" role="main">
    <div class="marca-bloqueo">
      <span class="insignia-logo" aria-hidden="true">N</span>
      <div>
        <h1>NewsCMS Installer</h1>
        <p class="subtitulo-bloqueo">Versión 1.0</p>
      </div>
    </div>
    <div class="alerta alerta-exito" role="status">
      <strong>Instalación ya finalizada.</strong> NewsCMS se encuentra instalado y el instalador web ha sido bloqueado por seguridad.
    </div>
    <p class="texto-secundario">Si necesitas administrar el sitio, accede al portal público o al panel administrativo.</p>
    <div class="acciones-bloqueo">
      <a class="btn btn-primario" href="../">Ir al portal público</a>
      <a class="btn btn-secundario" href="../acceso.html">Acceder al panel</a>
    </div>
  </main>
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
              <span class="etapa-nombre">Instalar sitio</span>
              <span class="etapa-desc">Resumen y progreso</span>
            </span>
          </li>
          <li class="etapa-item pendiente" data-etapa="6">
            <span class="etapa-indicador" aria-hidden="true">6</span>
            <span class="etapa-texto">
              <span class="etapa-nombre">Configurar portal</span>
              <span class="etapa-desc">Sitio y administrador</span>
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
              <input type="text" id="bd-nombre" name="srv_db_schema" class="campo-control" required maxlength="64" placeholder="newscms_db" autocomplete="off">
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

        <!-- ETAPA 5: INSTALACIÓN AUTOMÁTICA (Fase 5.6: flujo estilo Drupal 10) -->
        <section class="panel-etapa" data-panel="5" aria-labelledby="h2-etapa-5" hidden>
          <h2 id="h2-etapa-5" class="sr-only">Instalando NewsCMS</h2>
          <p class="intro-etapa">
            Espera mientras NewsCMS prepara e instala los componentes esenciales del sistema.
          </p>

          <div class="bloque-progreso-instalacion">
            <div class="progreso-cabecera">
              <span id="actividad-instalacion" class="progreso-actividad">Preparando la base de datos...</span>
              <strong id="porcentaje-instalacion" class="progreso-porcentaje">0%</strong>
            </div>
            <div class="barra-progreso" role="progressbar" id="barra-progreso-aria" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
              <div class="barra-progreso-relleno" id="barra-progreso-relleno" style="width: 0%;"></div>
            </div>

            <ul class="lista-pasos-motor" id="lista-pasos-motor">
              <li class="paso-motor pendiente" data-hito="bd_verificada"><span class="punto" aria-hidden="true"></span><span>Preparando la base de datos.</span></li>
              <li class="paso-motor pendiente" data-hito="huella_registrada"><span class="punto" aria-hidden="true"></span><span>Creando la estructura del sistema.</span></li>
              <li class="paso-motor pendiente" data-hito="esquema_creado"><span class="punto" aria-hidden="true"></span><span>Configurando las tablas.</span></li>
              <li class="paso-motor pendiente" data-hito="semillas_cargadas"><span class="punto" aria-hidden="true"></span><span>Cargando categorías iniciales.</span></li>
              <li class="paso-motor pendiente" data-hito="semillas_cargadas"><span class="punto" aria-hidden="true"></span><span>Configurando permisos y usuarios del sistema.</span></li>
              <li class="paso-motor pendiente" data-hito="extensiones_registradas"><span class="punto" aria-hidden="true"></span><span>Verificando la instalación.</span></li>
              <li class="paso-motor pendiente" data-hito="pendiente_archivos_finales"><span class="punto" aria-hidden="true"></span><span>Preparando la configuración inicial.</span></li>
            </ul>
          </div>

          <div id="resultado-ejecucion-etapa5" class="alerta" role="status" hidden></div>

          <div class="acciones-inline" id="acciones-recuperacion-etapa5" hidden>
            <button type="button" class="btn btn-primario" id="btn-reanudar-instalacion">
              Reanudar instalación
            </button>
          </div>
        </section>

        <!-- ETAPA 6: CONFIGURACIÓN DEFINITIVA, ADMINISTRADOR Y CIERRE (FASE 3C) -->
        <section class="panel-etapa" data-panel="6" aria-labelledby="h2-etapa-6" hidden>
          <h2 id="h2-etapa-6" class="sr-only">Configurar portal y finalizar instalación</h2>

          <!-- Modalidad A: Instalación nueva -->
          <div id="bloque-etapa6-nueva">
            <div class="alerta alerta-info" role="note">
              <strong>Último paso (Instalación nueva):</strong> define la identidad del portal y la cuenta del primer administrador. Al confirmar se escribirán de forma atómica <code>config/db_local.php</code> y <code>config/instalacion.php</code>, y el instalador quedará bloqueado.
            </div>

            <form id="form-config-final" class="formulario-secciones" novalidate autocomplete="off">
              <fieldset class="subtarjeta">
                <legend>Identidad del portal</legend>
                <div class="formulario-grid">
                  <div class="campo-grupo">
                    <label for="cfg-nombre-portal" class="campo-etiqueta">Nombre del portal <span class="req">*</span></label>
                    <input type="text" id="cfg-nombre-portal" name="nombre_portal" class="campo-control" value="NewsCMS" required maxlength="80">
                    <span class="campo-error" id="err-cfg-nombre-portal"></span>
                  </div>

                  <div class="campo-grupo">
                    <label for="cfg-subtitulo" class="campo-etiqueta">Subtítulo del portal</label>
                    <input type="text" id="cfg-subtitulo" name="subtitulo_portal" class="campo-control" value="Portal informativo universitario" maxlength="150">
                    <span class="campo-error" id="err-cfg-subtitulo"></span>
                  </div>

                  <div class="campo-grupo campo-ancho-completo">
                    <label for="cfg-correo-contacto" class="campo-etiqueta">Correo de contacto (opcional)</label>
                    <input type="email" id="cfg-correo-contacto" name="correo_contacto" class="campo-control" maxlength="150" placeholder="redaccion@ejemplo.edu">
                    <span class="campo-error" id="err-cfg-correo-contacto"></span>
                  </div>
                </div>
              </fieldset>

              <fieldset class="subtarjeta">
                <legend>Cuenta del primer administrador</legend>
                <div class="formulario-grid">
                  <div class="campo-grupo">
                    <label for="adm-nombre" class="campo-etiqueta">Nombre completo <span class="req">*</span></label>
                    <input type="text" id="adm-nombre" name="admin_nombre" class="campo-control" required maxlength="120" placeholder="Nombre del administrador">
                    <span class="campo-error" id="err-adm-nombre"></span>
                  </div>

                  <div class="campo-grupo">
                    <label for="adm-usuario" class="campo-etiqueta">Nombre de usuario <span class="req">*</span></label>
                    <input type="text" id="adm-usuario" name="admin_usuario" class="campo-control" required minlength="3" maxlength="60" placeholder="admin">
                    <p class="campo-ayuda">Entre 3 y 60 caracteres: letras, números, punto, guion o guion bajo.</p>
                    <span class="campo-error" id="err-adm-usuario"></span>
                  </div>

                  <div class="campo-grupo campo-ancho-completo">
                    <label for="adm-correo" class="campo-etiqueta">Correo electrónico <span class="req">*</span></label>
                    <input type="email" id="adm-correo" name="admin_correo" class="campo-control" required maxlength="150" placeholder="admin@ejemplo.edu">
                    <span class="campo-error" id="err-adm-correo"></span>
                  </div>

                  <div class="campo-grupo">
                    <label for="adm-pass" class="campo-etiqueta">Contraseña <span class="req">*</span></label>
                    <input type="password" id="adm-pass" name="admin_contrasena" class="campo-control" required minlength="10" autocomplete="new-password" placeholder="Mínimo 10 caracteres">
                    <span class="campo-error" id="err-adm-pass"></span>
                  </div>

                  <div class="campo-grupo">
                    <label for="adm-pass2" class="campo-etiqueta">Confirmar contraseña <span class="req">*</span></label>
                    <input type="password" id="adm-pass2" name="admin_confirmar" class="campo-control" required minlength="10" autocomplete="new-password" placeholder="Repite la contraseña">
                    <span class="campo-error" id="err-adm-pass2"></span>
                  </div>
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

          <!-- Modalidad B: Adopción conservadora (0 escrituras SQL, sin crear usuarios nuevos) -->
          <div id="bloque-etapa6-adopcion" hidden>
            <div class="alerta alerta-info" role="note">
              <strong>Formalización de adopción (0 escrituras SQL):</strong> se conservarán íntegramente todos los usuarios, noticias, categorías, plugins, temas y registros históricos existentes. No se creará ningún administrador adicional.
            </div>

            <form id="form-adopcion-final" class="formulario-secciones" novalidate autocomplete="off">
              <fieldset class="subtarjeta">
                <legend>Verificación de administrador existente</legend>
                <div class="formulario-grid">
                  <div class="campo-grupo">
                    <label for="adop-identificador" class="campo-etiqueta">Usuario o correo del administrador <span class="req">*</span></label>
                    <input type="text" id="adop-identificador" name="adop_admin_ident" class="campo-control" required maxlength="150" autocomplete="one-time-code" placeholder="Usuario o correo existente">
                    <span class="campo-error" id="err-adop-identificador"></span>
                  </div>

                  <div class="campo-grupo">
                    <label for="adop-pass" class="campo-etiqueta">Contraseña actual <span class="req">*</span></label>
                    <input type="password" id="adop-pass" name="adop_admin_secret" class="campo-control" required autocomplete="current-password" placeholder="Contraseña del administrador">
                    <span class="campo-error" id="err-adop-pass"></span>
                  </div>
                </div>
              </fieldset>

              <div id="resultado-adopcion-etapa6" class="alerta" role="status" hidden></div>

              <div class="acciones-inline">
                <button type="submit" class="btn btn-primario" id="btn-finalizar-adopcion">
                  Verificar y formalizar adopción
                </button>
              </div>
            </form>
          </div>

          <!-- Pantalla final tras confirmación del backend -->
          <div id="bloque-instalacion-finalizada" hidden>
            <div class="alerta alerta-exito" role="status">
              <strong>¡NewsCMS instalado y formalizado correctamente!</strong><br>
              <span id="mensaje-finalizacion-ok">La configuración definitiva ha sido verificada y el instalador ha quedado bloqueado por seguridad (HTTP 403).</span>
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
