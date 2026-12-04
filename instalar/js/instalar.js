/**
 * NewsCMS Installer — Controlador Frontend (Fase 3A: diagnóstico y solo lectura)
 *
 * - 100% JavaScript nativo sin dependencias externas.
 * - No almacena credenciales en localStorage, sessionStorage ni cookies.
 * - Conserva el token CSRF únicamente en memoria.
 * - No ejecuta escrituras SQL ni instalaciones reales en Fase 3A.
 */

(function () {
  "use strict";

  const TITULOS_ETAPAS = {
    1: "Elegir idioma",
    2: "Seleccionar perfil de instalación",
    3: "Verificar requisitos",
    4: "Configurar base de datos",
    5: "Instalando NewsCMS",
    6: "Configurar portal",
  };

  const ETIQUETAS_ESTADO = {
    no_iniciada: "Instalación nueva",
    legacy: "Legacy (adopción disponible)",
    iniciada: "Instalación iniciada",
    recuperable: "Recuperación disponible",
    incompleta: "Checkpoint incompleto",
    finalizada: "Instalación finalizada",
    invalido: "Estado inválido",
  };

  const estadoApp = {
    etapaActual: 1,
    etapaMaximaAlcanzada: 1,
    csrfToken: "",
    estadoServidor: document.body.dataset.estadoServidor || "no_iniciada",
    requisitosCargados: false,
    requisitosOk: false,
    conexionValida: false,
    modoDetectado: null,
    requiereCrearBd: false,
    destinoDetectado: null,
    diagnosticoConexion: null,
    etapa5Confirmada: false,
    instalacionEnCurso: false,
    ocupado: false,
  };

  // Referencias DOM
  const tituloEtapa = document.getElementById("titulo-etapa-actual");
  const bannerContexto = document.getElementById("banner-contexto");
  const pildoraEstado = document.getElementById("pildora-estado-servidor");
  const progresoMovilTexto = document.getElementById("progreso-movil-texto");
  const barraMiniRelleno = document.getElementById("barra-mini-relleno");
  const btnAnterior = document.getElementById("btn-anterior");
  const btnSiguiente = document.getElementById("btn-siguiente");
  const listaEtapasItems = Array.from(document.querySelectorAll("#lista-etapas .etapa-item"));
  const paneles = Array.from(document.querySelectorAll(".panel-etapa"));

  const btnReverificarReq = document.getElementById("btn-reverificar-req");
  const resumenReq = document.getElementById("resumen-requisitos");
  const contenedorReq = document.getElementById("contenedor-requisitos");

  const formBd = document.getElementById("form-base-datos");
  const opcionesAvanzadasBd = document.getElementById("opciones-avanzadas-bd");
  const resultadoConexion = document.getElementById("resultado-conexion");

  const actividadInstalacion = document.getElementById("actividad-instalacion");
  const porcentajeInstalacion = document.getElementById("porcentaje-instalacion");
  const barraProgresoAria = document.getElementById("barra-progreso-aria");
  const barraProgresoRelleno = document.getElementById("barra-progreso-relleno");
  const listaPasosMotor = Array.from(document.querySelectorAll("#lista-pasos-motor .paso-motor"));
  const accionesRecuperacion5 = document.getElementById("acciones-recuperacion-etapa5");
  const btnReanudarInstalacion = document.getElementById("btn-reanudar-instalacion");
  const resultadoEjecucion5 = document.getElementById("resultado-ejecucion-etapa5");

  const inputBdUsuario = document.getElementById("bd-usuario");
  const inputBdClave = document.getElementById("bd-clave");

  const formConfigFinal = document.getElementById("form-config-final");
  const btnValidarEtapa6 = document.getElementById("btn-validar-etapa6");
  const resultadoValidacion6 = document.getElementById("resultado-validacion-etapa6");
  const bloqueEtapa6Nueva = document.getElementById("bloque-etapa6-nueva");
  const bloqueEtapa6Adopcion = document.getElementById("bloque-etapa6-adopcion");
  const formAdopcionFinal = document.getElementById("form-adopcion-final");
  const btnFinalizarAdopcion = document.getElementById("btn-finalizar-adopcion");
  const resultadoAdopcion6 = document.getElementById("resultado-adopcion-etapa6");
  const bloqueFinalizada = document.getElementById("bloque-instalacion-finalizada");
  const mensajeFinalizacionOk = document.getElementById("mensaje-finalizacion-ok");

  function escaparHtml(texto) {
    return String(texto ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function mostrarAlerta(elemento, tipo, html) {
    if (!elemento) return;
    elemento.className = "alerta alerta-" + tipo;
    elemento.innerHTML = html;
    elemento.hidden = false;
  }

  function ocultarAlerta(elemento) {
    if (!elemento) return;
    elemento.hidden = true;
    elemento.innerHTML = "";
  }

  // ---------------------------------------------------------------------------
  // Navegación entre las 6 etapas
  // ---------------------------------------------------------------------------

  function irAEtapa(numero) {
    if (numero < 1 || numero > 6) return;
    estadoApp.etapaActual = numero;
    if (numero > estadoApp.etapaMaximaAlcanzada) {
      estadoApp.etapaMaximaAlcanzada = numero;
    }

    paneles.forEach((panel) => {
      panel.hidden = Number(panel.dataset.panel) !== numero;
    });

    tituloEtapa.textContent = TITULOS_ETAPAS[numero] || "";
    progresoMovilTexto.textContent = `Etapa ${numero} de 6 — ${TITULOS_ETAPAS[numero].replace(/^\d+\.\s*/, "")}`;
    barraMiniRelleno.style.width = `${(numero / 6) * 100}%`;

    listaEtapasItems.forEach((item) => {
      const n = Number(item.dataset.etapa);
      const indicador = item.querySelector(".etapa-indicador");
      item.classList.remove("activa", "completada", "pendiente");
      item.removeAttribute("aria-current");

      if (n === numero) {
        item.classList.add("activa");
        item.setAttribute("aria-current", "step");
        if (indicador) indicador.textContent = String(n);
      } else if (n < numero) {
        item.classList.add("completada");
        if (indicador) indicador.textContent = "✓";
      } else {
        item.classList.add("pendiente");
        if (indicador) indicador.textContent = String(n);
      }
    });

    if (numero === 3 && !estadoApp.requisitosCargados) {
      cargarRequisitos();
    }
    if (numero === 5) {
      iniciarEtapa5Automatica();
    }
    if (numero === 6) {
      actualizarVistaEtapa6();
    }

    actualizarBotonesNavegacion();
  }

  function actualizarBotonesNavegacion() {
    const n = estadoApp.etapaActual;
    btnAnterior.disabled = n <= 1 || estadoApp.ocupado;

    if (n === 6) {
      btnSiguiente.hidden = true;
      return;
    }

    btnSiguiente.hidden = false;
    btnSiguiente.textContent = n === 5 ? "Ir a configuración →" : "Guardar y continuar →";

    if (estadoApp.ocupado) {
      btnSiguiente.disabled = true;
      return;
    }

    if (n === 3) {
      btnSiguiente.disabled = !estadoApp.requisitosOk;
    } else if (n === 4) {
      btnSiguiente.disabled = false;
    } else if (n === 5) {
      btnSiguiente.disabled = !estadoApp.etapa5Confirmada;
    } else {
      btnSiguiente.disabled = false;
    }
  }

  // ---------------------------------------------------------------------------
  // 1. Consulta inicial de estado (backend)
  // ---------------------------------------------------------------------------

  async function cargarEstadoInicial() {
    try {
      const resp = await fetch("api.php?accion=consultar_estado", {
        method: "GET",
        headers: { Accept: "application/json" },
        credentials: "same-origin",
      });
      const data = await resp.json();

      if (!resp.ok || !data.ok) {
        mostrarAlerta(
          bannerContexto,
          "error",
          `<strong>Instalador no disponible:</strong> ${escaparHtml(data.mensaje || "No se pudo consultar el estado.")}`
        );
        btnSiguiente.disabled = true;
        return;
      }

      estadoApp.csrfToken = data.csrf_token || "";
      estadoApp.estadoServidor = data.estado || "no_iniciada";
      if (pildoraEstado) {
        pildoraEstado.textContent = "Instalación nueva";
      }

      renderizarBannerEstado(data);

      // Si el usuario recarga la página con una instalación ya completada en Etapa 5, sincronizar estado real sin re-ejecutar
      if ((data.estado === "recuperable" || data.estado === "iniciada") && data.tiene_conexion_en_sesion) {
        try {
          const rProg = await fetch("api.php?accion=consultar_progreso", {
            method: "GET",
            headers: { Accept: "application/json" },
            credentials: "same-origin",
          });
          const prog = await rProg.json();
          if (rProg.ok && prog.ok && prog.tiene_checkpoint) {
            estadoApp.conexionValida = true;
            estadoApp.modoDetectado = prog.etapa_actual === "pendiente_archivos_finales" ? "nueva" : "recuperacion";
            if (prog.etapa_actual === "pendiente_archivos_finales") {
              estadoApp.etapa5Confirmada = true;
            }
          }
        } catch {
          // Continuar en flujo normal
        }
      }
    } catch {
      mostrarAlerta(
        bannerContexto,
        "error",
        "<strong>Error de comunicación:</strong> No se pudo contactar con <code>instalar/api.php</code>."
      );
    }
  }

  function renderizarBannerEstado(data) {
    const est = data.estado;
    if (est === "recuperable" || est === "iniciada") {
      mostrarAlerta(
        bannerContexto,
        "advertencia",
        "<strong>Instalación interrumpida detectada:</strong> existe un checkpoint local activo. En la Etapa 4 podrás comprobar la correspondencia con la base de datos."
      );
    } else if (est === "incompleta" || est === "invalido") {
      mostrarAlerta(
        bannerContexto,
        "error",
        "<strong>Estado incompleto o no verificable:</strong> revisa el checkpoint o los archivos de configuración antes de continuar."
      );
    } else {
      ocultarAlerta(bannerContexto);
    }
  }

  // ---------------------------------------------------------------------------
  // 2. Etapa 3 — Requisitos del servidor
  // ---------------------------------------------------------------------------

  async function cargarRequisitos() {
    if (estadoApp.ocupado) return;
    estadoApp.ocupado = true;
    btnReverificarReq.disabled = true;
    contenedorReq.innerHTML = '<p class="cargando-texto">Comprobando entorno PHP, extensiones y permisos...</p>';
    actualizarBotonesNavegacion();

    try {
      const resp = await fetch("api.php?accion=consultar_requisitos", {
        method: "GET",
        headers: { Accept: "application/json" },
        credentials: "same-origin",
      });
      const data = await resp.json();

      if (!resp.ok || !data.ok || !data.requisitos) {
        estadoApp.requisitosOk = false;
        mostrarAlerta(resumenReq, "error", "No se pudieron evaluar los requisitos del servidor.");
        contenedorReq.innerHTML = "";
        return;
      }

      const r = data.requisitos;
      estadoApp.requisitosCargados = true;
      estadoApp.requisitosOk = Boolean(r.puede_continuar);

      if (r.puede_continuar) {
        mostrarAlerta(
          resumenReq,
          "exito",
          "<strong>Requisitos obligatorios cumplidos.</strong> El servidor está listo para continuar con el diagnóstico de la base de datos."
        );
      } else {
        const itemsBloq = (r.bloqueantes || []).map((b) => `<li>${escaparHtml(b)}</li>`).join("");
        mostrarAlerta(
          resumenReq,
          "error",
          `<strong>Requisitos bloqueantes detectados (${r.total_bloqueantes}):</strong><ul>${itemsBloq}</ul>`
        );
      }

      const bloquesHtml = [];

      // PHP
      bloquesHtml.push(
        construirGrupoReq("Versión de PHP", [
          {
            titulo: `PHP ${r.php.actual}`,
            detalle: r.php.mensaje,
            estado: r.php.ok ? "ok" : "bloqueante",
          },
        ])
      );

      // Extensiones obligatorias
      bloquesHtml.push(
        construirGrupoReq(
          "Extensiones obligatorias",
          (r.extensiones_obligatorias || []).map((e) => ({
            titulo: e.nombre,
            detalle: e.descripcion,
            estado: e.ok ? "ok" : "bloqueante",
          }))
        )
      );

      // Extensiones opcionales
      bloquesHtml.push(
        construirGrupoReq(
          "Extensiones opcionales (informativas)",
          (r.extensiones_opcionales || []).map((e) => ({
            titulo: e.nombre,
            detalle: e.descripcion,
            estado: e.ok ? "ok" : "advertencia",
          }))
        )
      );

      // Directorios
      bloquesHtml.push(
        construirGrupoReq(
          "Permisos de directorios",
          (r.directorios || []).map((d) => ({
            titulo: d.ruta,
            detalle: `${d.uso} — ${d.mensaje}`,
            estado: d.ok ? "ok" : d.obligatorio ? "bloqueante" : "advertencia",
          }))
        )
      );

      // Archivos esenciales
      bloquesHtml.push(
        construirGrupoReq(
          "Archivos esenciales de NewsCMS",
          (r.archivos || []).map((a) => ({
            titulo: a.ruta,
            detalle: `${a.uso} — ${a.mensaje}`,
            estado: a.ok ? "ok" : "bloqueante",
          }))
        )
      );

      contenedorReq.innerHTML = bloquesHtml.join("");
    } catch {
      estadoApp.requisitosOk = false;
      mostrarAlerta(resumenReq, "error", "Error de red al consultar los requisitos del servidor.");
    } finally {
      estadoApp.ocupado = false;
      btnReverificarReq.disabled = false;
      actualizarBotonesNavegacion();
    }
  }

  function construirGrupoReq(titulo, filas) {
    const cuerpo = filas
      .map((f) => {
        const badge =
          f.estado === "ok"
            ? '<span class="badge badge-ok">Correcto</span>'
            : f.estado === "advertencia"
            ? '<span class="badge badge-adv">Advertencia</span>'
            : '<span class="badge badge-err">Bloqueante</span>';
        return `<div class="fila-req"><div><strong>${escaparHtml(f.titulo)}</strong><span class="fila-req-detalle">${escaparHtml(f.detalle)}</span></div>${badge}</div>`;
      })
      .join("");
    return `<div class="grupo-req"><div class="grupo-req-titulo">${escaparHtml(titulo)}</div>${cuerpo}</div>`;
  }

  // ---------------------------------------------------------------------------
  // 3. Etapa 4 — Prueba de conexión y diagnóstico (solo lectura)
  // ---------------------------------------------------------------------------

  function limpiarErroresBd() {
    ["bd-host", "bd-puerto", "bd-nombre", "bd-usuario", "bd-clave"].forEach((id) => {
      const input = document.getElementById(id);
      const err = document.getElementById("err-" + id);
      if (input) input.classList.remove("invalido");
      if (err) err.textContent = "";
    });
  }

  function marcarErrorCampo(inputId, mensaje) {
    const input = document.getElementById(inputId);
    const err = document.getElementById("err-" + inputId);
    if (input) input.classList.add("invalido");
    if (err) err.textContent = mensaje;
  }

  async function probarConexionBd(evento) {
    if (evento && typeof evento.preventDefault === "function") {
      evento.preventDefault();
    }
    if (estadoApp.ocupado) return;

    limpiarErroresBd();
    resultadoConexion.hidden = true;
    resultadoConexion.innerHTML = "";

    const host = document.getElementById("bd-host").value.trim();
    const puerto = parseInt(document.getElementById("bd-puerto").value, 10);
    const baseDatos = document.getElementById("bd-nombre").value.trim();
    const usuario = document.getElementById("bd-usuario").value;
    const clave = document.getElementById("bd-clave").value;

    let valido = true;
    let errorAvanzado = false;

    if (!baseDatos) {
      marcarErrorCampo("bd-nombre", "Ingresa el nombre de la base de datos.");
      valido = false;
    } else if (!/^[a-zA-Z0-9_$-]{1,64}$/.test(baseDatos)) {
      marcarErrorCampo("bd-nombre", "Nombre de base de datos no válido (usa letras, números o guion bajo).");
      valido = false;
    }
    if (!usuario.trim()) {
      marcarErrorCampo("bd-usuario", "Ingresa el usuario de base de datos.");
      valido = false;
    }
    if (!host || /[\s;]/.test(host)) {
      marcarErrorCampo("bd-host", "Ingresa un servidor (host) válido.");
      valido = false;
      errorAvanzado = true;
    }
    if (!Number.isInteger(puerto) || puerto < 1 || puerto > 65535) {
      marcarErrorCampo("bd-puerto", "El puerto debe estar entre 1 y 65535.");
      valido = false;
      errorAvanzado = true;
    }

    if (errorAvanzado && opcionesAvanzadasBd) {
      opcionesAvanzadasBd.open = true;
    }
    if (!valido) return;

    estadoApp.ocupado = true;
    estadoApp.conexionValida = false;
    actualizarBotonesNavegacion();
    btnSiguiente.textContent = "Comprobando...";

    let avanzarEtapa5 = false;

    try {
      const resp = await fetch("api.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-CSRF-Token": estadoApp.csrfToken,
        },
        credentials: "same-origin",
        body: JSON.stringify({
          accion: "probar_conexion",
          host,
          puerto,
          base_datos: baseDatos,
          usuario,
          clave,
        }),
      });
      const data = await resp.json();

      if (!resp.ok || !data.ok) {
        estadoApp.conexionValida = false;
        estadoApp.modoDetectado = null;
        resultadoConexion.hidden = false;
        resultadoConexion.innerHTML = `<div class="alerta alerta-error"><strong>No se pudo conectar con la base de datos:</strong> ${escaparHtml(data.mensaje || "Verifica los datos de acceso e inténtalo de nuevo.")}</div>`;
        return;
      }

      estadoApp.diagnosticoConexion = data;
      estadoApp.destinoDetectado = data.destino || null;
      estadoApp.modoDetectado = data.modo_recomendado || null;
      estadoApp.requiereCrearBd = Boolean(data.requiere_crear_bd);
      estadoApp.conexionValida = Boolean(data.puede_continuar);
      estadoApp.etapa5Confirmada = false;

      if (data.puede_continuar) {
        avanzarEtapa5 = true;
      } else {
        resultadoConexion.hidden = false;
        renderizarResultadoConexion(data);
      }
    } catch {
      estadoApp.conexionValida = false;
      resultadoConexion.hidden = false;
      resultadoConexion.innerHTML = '<div class="alerta alerta-error">Error de comunicación con el servidor al comprobar la conexión.</div>';
    } finally {
      estadoApp.ocupado = false;
      if (avanzarEtapa5) {
        irAEtapa(5);
      } else {
        actualizarBotonesNavegacion();
      }
    }
  }

  function renderizarResultadoConexion(data) {
    const c = data.clasificacion;
    let html = "";

    if (c === "inexistente_creable") {
      const priv = data.privilegios_create || {};
      const notaPriv = priv.mensaje ? `<br><small>${escaparHtml(priv.mensaje)}</small>` : "";
      html = `
        <div class="alerta alerta-exito">
          <strong>Base de datos disponible para instalación nueva.</strong><br>
          La base de datos no existe en el servidor y será creada automáticamente durante la Etapa 5.${notaPriv}
        </div>`;
    } else if (c === "inexistente_sin_privilegio") {
      html = `
        <div class="alerta alerta-error">
          <strong>Sin privilegios para crear la base de datos.</strong><br>
          ${escaparHtml(data.mensaje)}
        </div>`;
    } else if (data.modo_recomendado === "recuperacion") {
      const rec = data.diagnostico_recuperacion || {};
      html = `
        <div class="alerta alerta-advertencia">
          <strong>Instalación parcial verificada — Recuperación disponible.</strong><br>
          ${escaparHtml(rec.mensaje || data.mensaje)}
        </div>`;
    } else {
      html = `
        <div class="alerta alerta-error">
          <strong>La base de datos ya existe.</strong><br>
          ${escaparHtml(data.mensaje || "La base de datos indicada ya existe en el servidor y no será adoptada, reutilizada ni modificada. Ingresa un nombre de base de datos disponible.")}
        </div>`;
    }

    resultadoConexion.innerHTML = html;
  }

  // ---------------------------------------------------------------------------
  // 4. Etapa 5 — Instalación automática y progreso real confirmado por servidor
  // ---------------------------------------------------------------------------

  function aplicarProgresoReal(porcentaje, pasosCompletados, enCurso) {
    const pct = Math.max(0, Math.min(100, Number(porcentaje) || 0));
    barraProgresoRelleno.style.width = `${pct}%`;
    if (barraProgresoAria) barraProgresoAria.setAttribute("aria-valuenow", String(pct));
    if (porcentajeInstalacion) porcentajeInstalacion.textContent = `${pct}%`;

    const setPasos = new Set(Array.isArray(pasosCompletados) ? pasosCompletados : []);
    let activoAsignado = false;
    let textoActivo = pct >= 100 ? "Instalación del núcleo completada." : "Preparando la base de datos...";

    listaPasosMotor.forEach((li) => {
      const hito = li.dataset.hito || "";
      const punto = li.querySelector(".punto");
      const textoSpan = li.querySelector("span:last-child");
      const textoPaso = textoSpan ? textoSpan.textContent.trim() : "";

      li.classList.remove("pendiente", "en-curso", "completada");
      if (setPasos.has(hito)) {
        li.classList.add("completada");
        if (punto) punto.textContent = "✓";
      } else if (enCurso && !activoAsignado) {
        activoAsignado = true;
        li.classList.add("en-curso");
        if (punto) punto.textContent = "";
        if (textoPaso) textoActivo = textoPaso;
      } else {
        li.classList.add("pendiente");
        if (punto) punto.textContent = "";
      }
    });

    if (actividadInstalacion) {
      actividadInstalacion.textContent = textoActivo;
    }
  }

  async function consultarProgresoServidor() {
    try {
      const resp = await fetch("api.php?accion=consultar_progreso", {
        method: "GET",
        headers: { Accept: "application/json" },
        credentials: "same-origin",
      });
      if (!resp.ok) return null;
      const prog = await resp.json();
      return prog && prog.ok ? prog : null;
    } catch {
      return null;
    }
  }

  async function iniciarEtapa5Automatica() {
    ocultarAlerta(resultadoEjecucion5);
    if (accionesRecuperacion5) accionesRecuperacion5.hidden = true;

    const prog = await consultarProgresoServidor();

    // Si ya terminó en el servidor, mostrar 100% sin volver a ejecutar
    if (prog && prog.tiene_checkpoint && prog.etapa_actual === "pendiente_archivos_finales") {
      estadoApp.etapa5Confirmada = true;
      aplicarProgresoReal(100, prog.pasos_completados, false);
      mostrarAlerta(
        resultadoEjecucion5,
        "exito",
        "<strong>Instalación completada.</strong> El núcleo de NewsCMS se instaló correctamente y está listo para configurar el portal."
      );
      actualizarBotonesNavegacion();
      return;
    }

    if (prog && prog.tiene_checkpoint) {
      aplicarProgresoReal(prog.porcentaje_real, prog.pasos_completados, true);
    } else {
      aplicarProgresoReal(0, [], true);
    }

    if (!estadoApp.conexionValida || estadoApp.instalacionEnCurso || estadoApp.etapa5Confirmada) {
      actualizarBotonesNavegacion();
      return;
    }

    const accionApi =
      (prog && prog.tiene_checkpoint) || estadoApp.modoDetectado === "recuperacion"
        ? "reanudar_instalacion"
        : "ejecutar_instalacion";

    await ejecutarOperacionEtapa5(accionApi);
  }

  async function ejecutarOperacionEtapa5(accionApi) {
    if (estadoApp.ocupado || estadoApp.instalacionEnCurso || !estadoApp.conexionValida) return;

    estadoApp.ocupado = true;
    estadoApp.instalacionEnCurso = true;
    if (accionesRecuperacion5) accionesRecuperacion5.hidden = true;
    if (btnReanudarInstalacion) btnReanudarInstalacion.disabled = true;
    ocultarAlerta(resultadoEjecucion5);
    actualizarBotonesNavegacion();

    // Consulta periódica de solo lectura del checkpoint real mientras se ejecuta el POST
    const idPoller = window.setInterval(async () => {
      if (!estadoApp.instalacionEnCurso) return;
      const p = await consultarProgresoServidor();
      if (p && p.tiene_checkpoint) {
        aplicarProgresoReal(p.porcentaje_real, p.pasos_completados, true);
      }
    }, 350);

    let exito = false;

    try {
      const resp = await fetch("api.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-CSRF-Token": estadoApp.csrfToken,
        },
        credentials: "same-origin",
        body: JSON.stringify({
          accion: accionApi,
          modo: "nueva",
        }),
      });
      const data = await resp.json();

      if (data.progreso && data.progreso.tiene_checkpoint) {
        aplicarProgresoReal(
          data.ok ? 100 : data.progreso.porcentaje_real,
          data.progreso.pasos_completados,
          false
        );
      }

      if (!resp.ok || !data.ok) {
        estadoApp.etapa5Confirmada = false;
        mostrarAlerta(
          resultadoEjecucion5,
          "error",
          `<strong>No se pudo completar la instalación:</strong> ${escaparHtml(data.mensaje || "Ocurrió un error al preparar el sistema.")}`
        );
        if (accionesRecuperacion5) accionesRecuperacion5.hidden = false;
        return;
      }

      exito = true;
      estadoApp.etapa5Confirmada = true;
      mostrarAlerta(
        resultadoEjecucion5,
        "exito",
        "<strong>Instalación completada.</strong> El núcleo de NewsCMS se instaló correctamente. Continuando a la configuración inicial..."
      );
    } catch {
      estadoApp.etapa5Confirmada = false;
      mostrarAlerta(
        resultadoEjecucion5,
        "error",
        "Error de comunicación con el servidor durante la instalación. Puedes reanudar de forma segura."
      );
      if (accionesRecuperacion5) accionesRecuperacion5.hidden = false;
    } finally {
      window.clearInterval(idPoller);
      estadoApp.instalacionEnCurso = false;
      estadoApp.ocupado = false;
      if (btnReanudarInstalacion) btnReanudarInstalacion.disabled = false;
      actualizarBotonesNavegacion();

      if (exito) {
        window.setTimeout(() => {
          if (estadoApp.etapaActual === 5 && estadoApp.etapa5Confirmada) {
            irAEtapa(6);
          }
        }, 900);
      }
    }
  }

  // ---------------------------------------------------------------------------
  // 5. Etapa 6 — Finalización real (instalación nueva o adopción conservadora)
  // ---------------------------------------------------------------------------

  function actualizarVistaEtapa6() {
    if (bloqueFinalizada && !bloqueFinalizada.hidden) {
      return;
    }
    const esAdopcion = estadoApp.modoDetectado === "adopcion";
    if (bloqueEtapa6Nueva) bloqueEtapa6Nueva.hidden = esAdopcion;
    if (bloqueEtapa6Adopcion) bloqueEtapa6Adopcion.hidden = !esAdopcion;
  }

  function mostrarPantallaFinalizada(mensaje) {
    if (bloqueEtapa6Nueva) bloqueEtapa6Nueva.hidden = true;
    if (bloqueEtapa6Adopcion) bloqueEtapa6Adopcion.hidden = true;
    if (bloqueFinalizada) bloqueFinalizada.hidden = false;
    if (mensajeFinalizacionOk && mensaje) {
      mensajeFinalizacionOk.textContent = mensaje;
    }
    btnAnterior.disabled = true;
    btnSiguiente.hidden = true;
    pildoraEstado.textContent = ETIQUETAS_ESTADO.finalizada;
    listaEtapasItems.forEach((item) => {
      item.classList.remove("activa", "pendiente");
      item.classList.add("completada");
      const ind = item.querySelector(".etapa-indicador");
      if (ind) ind.textContent = "✓";
    });
  }

  async function validarFormularioEtapa6(evento) {
    evento.preventDefault();
    if (estadoApp.ocupado) return;
    ocultarAlerta(resultadoValidacion6);

    const camposIds = [
      "cfg-nombre-portal",
      "cfg-subtitulo",
      "cfg-correo-contacto",
      "adm-nombre",
      "adm-usuario",
      "adm-correo",
      "adm-pass",
      "adm-pass2",
    ];
    camposIds.forEach((id) => {
      const inp = document.getElementById(id);
      const err = document.getElementById("err-" + id);
      if (inp) inp.classList.remove("invalido", "valido");
      if (err) err.textContent = "";
    });

    const nombrePortal = document.getElementById("cfg-nombre-portal").value.trim();
    const subtitulo = document.getElementById("cfg-subtitulo").value.trim();
    const correoContacto = document.getElementById("cfg-correo-contacto").value.trim();
    const admNombre = document.getElementById("adm-nombre").value.trim();
    const admUsuario = document.getElementById("adm-usuario").value.trim();
    const admCorreo = document.getElementById("adm-correo").value.trim();
    const admPass = document.getElementById("adm-pass").value;
    const admPass2 = document.getElementById("adm-pass2").value;

    const regexCorreo = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    let ok = true;

    if (!nombrePortal || nombrePortal.length > 80) {
      marcarErrorCampo("cfg-nombre-portal", "El nombre del portal es obligatorio (máximo 80 caracteres).");
      ok = false;
    }
    if (subtitulo.length > 150) {
      marcarErrorCampo("cfg-subtitulo", "El subtítulo no debe superar los 150 caracteres.");
      ok = false;
    }
    if (correoContacto !== "" && (!regexCorreo.test(correoContacto) || correoContacto.length > 150)) {
      marcarErrorCampo("cfg-correo-contacto", "Ingresa un correo de contacto válido.");
      ok = false;
    }
    if (!admNombre || admNombre.length > 120) {
      marcarErrorCampo("adm-nombre", "El nombre completo es obligatorio (máximo 120 caracteres).");
      ok = false;
    }
    if (!/^[a-zA-Z0-9._-]{3,60}$/.test(admUsuario)) {
      marcarErrorCampo("adm-usuario", "Usuario inválido (3 a 60 caracteres: letras, números, ., _ o -).");
      ok = false;
    }
    if (!regexCorreo.test(admCorreo) || admCorreo.length > 150) {
      marcarErrorCampo("adm-correo", "Ingresa un correo electrónico válido.");
      ok = false;
    }
    if (admPass.length < 10) {
      marcarErrorCampo("adm-pass", "La contraseña debe tener al menos 10 caracteres.");
      ok = false;
    }
    if (admPass !== admPass2) {
      marcarErrorCampo("adm-pass2", "Las contraseñas no coinciden.");
      ok = false;
    }

    if (!ok) {
      mostrarAlerta(resultadoValidacion6, "error", "<strong>Corrige los campos marcados</strong> antes de finalizar.");
      return;
    }

    estadoApp.ocupado = true;
    if (btnValidarEtapa6) {
      btnValidarEtapa6.disabled = true;
      btnValidarEtapa6.textContent = "Finalizando instalación...";
    }
    mostrarAlerta(resultadoValidacion6, "info", "Configurando el sitio y creando la cuenta del administrador...");
    actualizarBotonesNavegacion();

    try {
      const resp = await fetch("api.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-CSRF-Token": estadoApp.csrfToken,
        },
        credentials: "same-origin",
        body: JSON.stringify({
          accion: "finalizar_instalacion",
          modo: estadoApp.modoDetectado || "nueva",
          nombre_portal: nombrePortal,
          subtitulo_portal: subtitulo,
          correo_contacto: correoContacto,
          admin_nombre: admNombre,
          admin_usuario: admUsuario,
          admin_correo: admCorreo,
          admin_contrasena: admPass,
          admin_confirmar: admPass2,
        }),
      });
      const data = await resp.json();

      if (!resp.ok || !data.ok || data.estado !== "finalizada") {
        mostrarAlerta(
          resultadoValidacion6,
          "error",
          `<strong>No se pudo finalizar:</strong> ${escaparHtml(data.mensaje || "Error desconocido.")}`
        );
        return;
      }

      mostrarPantallaFinalizada(data.mensaje);
    } catch {
      mostrarAlerta(resultadoValidacion6, "error", "Error de red al finalizar la instalación. Puedes reintentar de forma segura.");
    } finally {
      estadoApp.ocupado = false;
      if (btnValidarEtapa6) {
        btnValidarEtapa6.disabled = false;
        btnValidarEtapa6.textContent = "Finalizar instalación";
      }
      actualizarBotonesNavegacion();
    }
  }

  async function finalizarAdopcionEtapa6(evento) {
    evento.preventDefault();
    if (estadoApp.ocupado) return;
    ocultarAlerta(resultadoAdopcion6);

    ["adop-identificador", "adop-pass"].forEach((id) => {
      const inp = document.getElementById(id);
      const err = document.getElementById("err-" + id);
      if (inp) inp.classList.remove("invalido");
      if (err) err.textContent = "";
    });

    const ident = document.getElementById("adop-identificador").value.trim();
    const pass = document.getElementById("adop-pass").value;

    let ok = true;
    if (!ident) {
      marcarErrorCampo("adop-identificador", "Ingresa el usuario o correo del administrador existente.");
      ok = false;
    }
    if (!pass) {
      marcarErrorCampo("adop-pass", "Ingresa la contraseña actual del administrador.");
      ok = false;
    }
    if (!ok) return;

    estadoApp.ocupado = true;
    if (btnFinalizarAdopcion) {
      btnFinalizarAdopcion.disabled = true;
      btnFinalizarAdopcion.textContent = "Verificando y formalizando...";
    }
    mostrarAlerta(resultadoAdopcion6, "info", "Verificando identidad del administrador y generando configuración definitiva (0 escrituras SQL)...");
    actualizarBotonesNavegacion();

    try {
      const resp = await fetch("api.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-CSRF-Token": estadoApp.csrfToken,
        },
        credentials: "same-origin",
        body: JSON.stringify({
          accion: "finalizar_instalacion",
          modo: "adopcion",
          admin_identificador: ident,
          admin_contrasena: pass,
        }),
      });
      const data = await resp.json();

      if (!resp.ok || !data.ok || data.estado !== "finalizada") {
        mostrarAlerta(
          resultadoAdopcion6,
          "error",
          `<strong>No se pudo formalizar la adopción:</strong> ${escaparHtml(data.mensaje || "Error desconocido.")}`
        );
        return;
      }

      mostrarPantallaFinalizada(data.mensaje);
    } catch {
      mostrarAlerta(resultadoAdopcion6, "error", "Error de red al formalizar la adopción.");
    } finally {
      estadoApp.ocupado = false;
      if (btnFinalizarAdopcion) {
        btnFinalizarAdopcion.disabled = false;
        btnFinalizarAdopcion.textContent = "Verificar y formalizar adopción";
      }
      actualizarBotonesNavegacion();
    }
  }

  // ---------------------------------------------------------------------------
  // Eventos e inicialización
  // ---------------------------------------------------------------------------

  btnAnterior.addEventListener("click", () => {
    if (estadoApp.etapaActual > 1) {
      irAEtapa(estadoApp.etapaActual - 1);
    }
  });

  btnSiguiente.addEventListener("click", () => {
    if (estadoApp.etapaActual === 4) {
      probarConexionBd();
      return;
    }
    if (estadoApp.etapaActual < 6) {
      irAEtapa(estadoApp.etapaActual + 1);
    }
  });

  listaEtapasItems.forEach((item) => {
    item.addEventListener("click", () => {
      const n = Number(item.dataset.etapa);
      if (n < estadoApp.etapaActual) {
        irAEtapa(n);
      }
    });
  });

  // Mitigación anti-autofill de Chromium: mantener vacíos usuario y contraseña hasta interacción explícita
  [inputBdUsuario, inputBdClave].forEach((campo) => {
    if (!campo) return;
    campo.value = "";
    const desbloquear = () => {
      if (campo.hasAttribute("readonly")) {
        campo.removeAttribute("readonly");
      }
    };
    campo.addEventListener("focus", desbloquear);
    campo.addEventListener("pointerdown", desbloquear);
  });

  btnReverificarReq.addEventListener("click", () => cargarRequisitos());
  formBd.addEventListener("submit", probarConexionBd);
  if (btnReanudarInstalacion) {
    btnReanudarInstalacion.addEventListener("click", () => ejecutarOperacionEtapa5("reanudar_instalacion"));
  }
  formConfigFinal.addEventListener("submit", validarFormularioEtapa6);
  if (formAdopcionFinal) {
    formAdopcionFinal.addEventListener("submit", finalizarAdopcionEtapa6);
  }

  // UX de Etapa 6: fortaleza de contraseña, coincidencia y mostrar/ocultar (solo tras interacción)
  function inicializarUxEtapa6() {
    const inputPass = document.getElementById("adm-pass");
    const inputPass2 = document.getElementById("adm-pass2");
    const boxFortaleza = document.getElementById("fortaleza-clave");
    const barraFortaleza = document.getElementById("fortaleza-barra-relleno");
    const textoFortaleza = document.getElementById("fortaleza-texto");
    const boxCoincidencia = document.getElementById("coincidencia-clave");

    document.querySelectorAll("[data-toggle-clave]").forEach((btn) => {
      btn.addEventListener("click", () => {
        const targetId = btn.getAttribute("data-toggle-clave");
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) return;
        const mostrar = input.type === "password";
        input.type = mostrar ? "text" : "password";
        btn.setAttribute("aria-pressed", mostrar ? "true" : "false");
      });
    });

    function actualizarCoincidencia() {
      if (!inputPass || !inputPass2 || !boxCoincidencia) return;
      const p1 = inputPass.value;
      const p2 = inputPass2.value;
      if (!p2) {
        boxCoincidencia.hidden = true;
        boxCoincidencia.textContent = "";
        boxCoincidencia.className = "coincidencia-clave";
        inputPass2.classList.remove("valido", "invalido");
        return;
      }
      boxCoincidencia.hidden = false;
      if (p1 === p2) {
        boxCoincidencia.textContent = "Las contraseñas coinciden.";
        boxCoincidencia.className = "coincidencia-clave ok";
        inputPass2.classList.remove("invalido");
        inputPass2.classList.add("valido");
      } else {
        boxCoincidencia.textContent = "Las contraseñas no coinciden.";
        boxCoincidencia.className = "coincidencia-clave error";
        inputPass2.classList.remove("valido");
        inputPass2.classList.add("invalido");
      }
    }

    if (inputPass && boxFortaleza && barraFortaleza && textoFortaleza) {
      inputPass.addEventListener("input", () => {
        const val = inputPass.value;
        if (!val) {
          boxFortaleza.hidden = true;
          actualizarCoincidencia();
          return;
        }
        let puntos = 0;
        if (val.length >= 10) puntos++;
        if (val.length >= 14) puntos++;
        if (/[a-z]/.test(val) && /[A-Z]/.test(val)) puntos++;
        if (/\d/.test(val)) puntos++;
        if (/[^a-zA-Z0-9]/.test(val)) puntos++;

        let pct = 25;
        let color = "#dc2626";
        let etiqueta = "Débil";
        if (val.length >= 10 && puntos >= 4) {
          pct = 100;
          color = "#16a34a";
          etiqueta = "Muy fuerte";
        } else if (val.length >= 10 && puntos >= 3) {
          pct = 75;
          color = "#0d52bf";
          etiqueta = "Fuerte";
        } else if (val.length >= 10 || puntos >= 2) {
          pct = 50;
          color = "#d97706";
          etiqueta = "Media";
        }

        boxFortaleza.hidden = false;
        barraFortaleza.style.width = `${pct}%`;
        barraFortaleza.style.backgroundColor = color;
        textoFortaleza.textContent = etiqueta;
        textoFortaleza.style.color = color;
        actualizarCoincidencia();
      });
    }

    if (inputPass2) {
      inputPass2.addEventListener("input", actualizarCoincidencia);
    }
  }

  inicializarUxEtapa6();
  irAEtapa(1);
  cargarEstadoInicial();
})();
