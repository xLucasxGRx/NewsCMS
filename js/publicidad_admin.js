/**
 * NewsCMS - Script administrativo del complemento Gestor de Publicidad 2.0
 */

let csrfTokenPublicidad = "";
let anunciosCachePublicidad = [];
let filtroEstadoPublicidad = "todos";
let anuncioPendienteEliminar = null;
let vistaPreviaImagenActual = "";

document.addEventListener("DOMContentLoaded", () => {
    iniciarPublicidadAdmin();
});

async function iniciarPublicidadAdmin() {
    try {
        const respuesta = await fetch("../php/comprobar_sesion.php", {
            credentials: "same-origin"
        });
        if (!respuesta.ok) {
            window.location.href = "../acceso.html";
            return;
        }

        const datos = await respuesta.json();
        if (!datos.autenticado || !datos.usuario) {
            window.location.href = "../acceso.html";
            return;
        }

        if (datos.usuario.rol !== "administrador") {
            window.location.href = "index.html";
            return;
        }

        const activosPub = new Set(Array.isArray(datos.complementos_activos) ? datos.complementos_activos : []);
        if (!activosPub.has("gestor_publicidad")) {
            window.location.href = "complementos.html";
            return;
        }

        csrfTokenPublicidad = datos.csrf_token || "";
        mostrarCabeceraPublicidad(datos.usuario);
        window.NewsCmsDrupalShell.aplicarShellPagina({
            modulosPermitidos: datos.modulos_permitidos || ["Dashboard"],
            permisos: datos.permisos || {},
            activoClave: "extend",
            subActivoHref: "publicidad.html",
            rutaMiga: [
                { texto: "Administración", href: "index.html" },
                { texto: "Extender", href: "complementos.html" },
                { texto: "Gestor de publicidad" }
            ],
            obtenerCsrf: () => csrfTokenPublicidad
        });

        inicializarFiltrosPublicidad();
        inicializarVistaPreviaEnVivo();
        inicializarFormularioPublicidad();
        inicializarModalEliminarPublicidad();

        document.getElementById("contenedor-admin").hidden = false;
        await cargarAnuncios();
    } catch {
        window.location.href = "../acceso.html";
    }
}

function mostrarCabeceraPublicidad(usuario) {
    const nombreEl = document.getElementById("nombre-usuario");
    const rolEl = document.getElementById("rol-usuario");
    const rolSide = document.getElementById("rol-sidebar");
    if (nombreEl) nombreEl.textContent = usuario.nombre || "";
    if (rolEl) rolEl.textContent = usuario.rol || "";
    if (rolSide) rolSide.textContent = usuario.rol || "";
}

async function peticionGetPublicidad(modo) {
    const opciones = { credentials: "same-origin" };
    try {
        return await fetch(`../php/publicidad.php?modo=${encodeURIComponent(modo)}`, opciones);
    } catch {
        return await fetch(`../php/complementos.php?canal=patrocinios&modo=${encodeURIComponent(modo)}`, opciones);
    }
}

async function enviarOperacionPublicidad(formData) {
    const opciones = {
        method: "POST",
        body: formData,
        credentials: "same-origin"
    };
    try {
        return await fetch("../php/publicidad.php", opciones);
    } catch {
        formData.set("canal", "patrocinios");
        return await fetch("../php/complementos.php?canal=patrocinios", opciones);
    }
}

function esUrlHttpValida(valor) {
    try {
        const parsed = new URL(valor);
        return (parsed.protocol === "http:" || parsed.protocol === "https:") && parsed.hostname !== "";
    } catch {
        return false;
    }
}

function formatearFechaLegible(valorSql) {
    if (!valorSql) return "Sin límite";
    const partes = String(valorSql).trim().split(" ");
    if (partes.length < 2) return valorSql;
    const [anio, mes, dia] = partes[0].split("-");
    const hora = partes[1].slice(0, 5);
    return `${dia}/${mes}/${anio} ${hora}`;
}

function convertirSqlADatetimeLocal(valorSql) {
    if (!valorSql) return "";
    const limpio = String(valorSql).trim().replace(" ", "T");
    return limpio.slice(0, 16);
}

function formatearNumero(n) {
    return Number(n || 0).toLocaleString("es-PE");
}

function inicializarFiltrosPublicidad() {
    const barra = document.getElementById("barra-filtros-publicidad");
    if (!barra || barra.dataset.iniciado === "1") return;
    barra.dataset.iniciado = "1";

    barra.addEventListener("click", (e) => {
        const btn = e.target.closest(".pub20-filtro-btn");
        if (!btn) return;
        filtroEstadoPublicidad = btn.dataset.filtro || "todos";
        barra.querySelectorAll(".pub20-filtro-btn").forEach((b) => {
            b.classList.toggle("activo", b === btn);
        });
        renderizarListadoAnuncios();
    });
}

function actualizarResumenKpi(resumen) {
    const r = resumen || {};
    const limite = Number(r.limite_publico || 3);
    const setText = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    };

    setText("kpi-total", formatearNumero(r.total || 0));
    setText("kpi-visibles", formatearNumero(r.visibles || 0));
    setText("kpi-en-portada", `${r.en_portada || 0} / ${limite} en portada`);
    setText("kpi-programados", formatearNumero(r.programados || 0));
    setText("kpi-inactivos", formatearNumero((r.inactivos || 0) + (r.finalizados || 0)));
    setText("kpi-finalizados", `${r.finalizados || 0} finalizados · ${r.inactivos || 0} ocultos`);
    setText("kpi-impresiones", formatearNumero(r.impresiones_totales || 0));
    setText("kpi-clics", formatearNumero(r.clics_totales || 0));
    setText("kpi-ctr", `CTR global: ${Number(r.ctr_global || 0).toFixed(2)}%`);

    setText("contador-activos-publicidad", `${r.en_portada || 0} / ${limite} en portada`);
    const total = Number(r.total || 0);
    setText("total-anuncios", `${total} ${total === 1 ? "anuncio" : "anuncios"}`);
}

async function cargarAnuncios() {
    const contenedor = document.getElementById("cuerpo-tabla-publicidad");
    if (contenedor) {
        contenedor.textContent = "";
        const p = document.createElement("p");
        p.className = "cargando-publicidad";
        p.textContent = "Cargando anuncios...";
        contenedor.appendChild(p);
    }

    try {
        const respuesta = await peticionGetPublicidad("admin_lista");
        let datos = null;
        try {
            datos = await respuesta.json();
        } catch {
            datos = null;
        }

        if (!respuesta.ok || !datos || datos.ok !== true || !Array.isArray(datos.anuncios)) {
            const detalle = (datos && datos.mensaje)
                ? datos.mensaje
                : `No se pudieron cargar los anuncios (HTTP ${respuesta.status}).`;
            mostrarErrorListadoPublicidad(detalle);
            return;
        }

        anunciosCachePublicidad = datos.anuncios;
        actualizarResumenKpi(datos.resumen);

        const ayudaImg = document.getElementById("ayuda-optimizacion-imagen");
        if (ayudaImg && datos.capacidades) {
            if (datos.capacidades.webp_disponible) {
                ayudaImg.textContent = "Las imágenes se redimensionan y convierten automáticamente a WebP.";
            } else {
                ayudaImg.textContent = "Opcional. Se conserva el formato validado (JPG, PNG o WEBP) porque GD/WebP no está habilitado en este servidor PHP.";
            }
        }

        const alerta = document.getElementById("mensaje-publicidad");
        if (alerta && alerta.classList.contains("alerta-admin-error")) {
            alerta.textContent = "";
            alerta.hidden = true;
        }

        renderizarListadoAnuncios();
    } catch {
        mostrarErrorListadoPublicidad("No se pudieron cargar los anuncios. Verifica la conexión con el servidor.");
    }
}

function mostrarErrorListadoPublicidad(detalle) {
    const contenedor = document.getElementById("cuerpo-tabla-publicidad");
    if (contenedor) {
        contenedor.textContent = "";
        const caja = document.createElement("div");
        caja.className = "estado-error-publicidad";

        const titulo = document.createElement("h3");
        titulo.textContent = "No se pudieron cargar los anuncios";

        const texto = document.createElement("p");
        texto.textContent = detalle;

        const btnReintentar = document.createElement("button");
        btnReintentar.type = "button";
        btnReintentar.className = "boton-secundario-admin";
        btnReintentar.textContent = "Reintentar";
        btnReintentar.addEventListener("click", cargarAnuncios);

        caja.appendChild(titulo);
        caja.appendChild(texto);
        caja.appendChild(btnReintentar);
        contenedor.appendChild(caja);
    }
    mostrarMensajePublicidad(detalle, true);
}

function renderizarListadoAnuncios() {
    const contenedor = document.getElementById("cuerpo-tabla-publicidad");
    if (!contenedor) return;

    contenedor.textContent = "";
    const filtrados = filtroEstadoPublicidad === "todos"
        ? anunciosCachePublicidad
        : anunciosCachePublicidad.filter((a) => a.estado_efectivo === filtroEstadoPublicidad);

    if (anunciosCachePublicidad.length === 0) {
        contenedor.appendChild(construirEstadoVacioPublicidad());
        return;
    }

    if (filtrados.length === 0) {
        const p = document.createElement("p");
        p.className = "cargando-publicidad";
        p.textContent = "No hay anuncios en este estado.";
        contenedor.appendChild(p);
        return;
    }

    filtrados.forEach((item) => {
        const idxGlobal = anunciosCachePublicidad.findIndex((a) => a.id === item.id);
        contenedor.appendChild(construirTarjetaAnuncio(item, idxGlobal, anunciosCachePublicidad.length));
    });
}

function construirEstadoVacioPublicidad() {
    const caja = document.createElement("div");
    caja.className = "estado-vacio-publicidad";

    const etiqueta = document.createElement("span");
    etiqueta.className = "etiqueta-vacio-publicidad";
    etiqueta.textContent = "Sin campañas registradas";

    const titulo = document.createElement("h3");
    titulo.className = "titulo-vacio-publicidad";
    titulo.textContent = "Todavía no hay anuncios registrados.";

    const texto = document.createElement("p");
    texto.className = "texto-vacio-publicidad";
    texto.textContent = "Crea tu primera campaña con vista previa en tiempo real, programación por fechas y seguimiento de impresiones y clics.";

    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "boton-primario-admin";
    boton.textContent = "+ Nuevo anuncio";
    boton.addEventListener("click", abrirNuevoAnuncio);

    caja.appendChild(etiqueta);
    caja.appendChild(titulo);
    caja.appendChild(texto);
    caja.appendChild(boton);
    return caja;
}

function asignarImagenConRespaldoAdmin(img, rutaImagen, idAnuncio, onFalloTotal) {
    const urlRespaldo = `../php/complementos.php?canal=patrocinios&modo=imagen&id=${encodeURIComponent(idAnuncio)}`;
    let intentoRespaldo = false;

    img.onerror = () => {
        if (!intentoRespaldo) {
            intentoRespaldo = true;
            img.src = urlRespaldo;
            return;
        }
        img.onerror = null;
        if (typeof onFalloTotal === "function") {
            onFalloTotal();
        }
    };

    img.src = `../${rutaImagen}`;
}

function etiquetaEstadoPublicidad(estado) {
    if (estado === "visible") return "Visible";
    if (estado === "programado") return "Programado";
    if (estado === "finalizado") return "Finalizado";
    return "Inactivo";
}

function construirTarjetaAnuncio(item, idxGlobal, totalGlobal) {
    const estado = item.estado_efectivo || (Number(item.visible) === 1 ? "visible" : "inactivo");
    const encuadre = ["cover", "contain", "center"].includes(item.encuadre) ? item.encuadre : "cover";
    const rutaImagen = typeof item.imagen === "string" ? item.imagen.trim() : "";
    const esVisibleFlag = Number(item.visible) === 1;

    const fila = document.createElement("article");
    fila.className = `pub20-item estado-${estado}`;

    // Miniatura
    const thumb = document.createElement("div");
    thumb.className = `pub20-thumb encuadre-${encuadre}`;

    if (rutaImagen !== "") {
        const img = document.createElement("img");
        img.alt = item.texto_alt || item.titulo || "Banner publicitario";
        img.loading = "lazy";
        asignarImagenConRespaldoAdmin(img, rutaImagen, item.id, () => {
            thumb.textContent = "";
            const span = document.createElement("span");
            span.className = "pub20-thumb-texto";
            span.textContent = "Imagen no disponible";
            thumb.appendChild(span);
        });
        thumb.appendChild(img);
    } else {
        const span = document.createElement("span");
        span.className = "pub20-thumb-texto";
        span.textContent = "Solo texto";
        thumb.appendChild(span);
    }

    if (item.en_portada) {
        const cinta = document.createElement("span");
        cinta.className = "pub20-badge-portada";
        cinta.textContent = "En portada";
        thumb.appendChild(cinta);
    }

    // Cuerpo informativo
    const cuerpo = document.createElement("div");
    cuerpo.className = "pub20-cuerpo";

    const cabecera = document.createElement("div");
    cabecera.className = "pub20-cabecera-fila";

    const titulo = document.createElement("h3");
    titulo.className = "pub20-titulo";
    titulo.textContent = item.titulo || "";

    const badge = document.createElement("span");
    badge.className = `pub20-badge pub20-badge--${estado}`;
    badge.textContent = etiquetaEstadoPublicidad(estado);

    const ordenChip = document.createElement("span");
    ordenChip.className = "pub20-orden-chip";
    ordenChip.textContent = `Orden #${item.orden}`;

    cabecera.appendChild(titulo);
    cabecera.appendChild(badge);
    cabecera.appendChild(ordenChip);
    cuerpo.appendChild(cabecera);

    if (item.descripcion) {
        const desc = document.createElement("p");
        desc.className = "pub20-desc";
        desc.textContent = item.descripcion;
        cuerpo.appendChild(desc);
    }

    const meta = document.createElement("div");
    meta.className = "pub20-meta-linea";

    const ctaInfo = document.createElement("span");
    ctaInfo.textContent = `Botón: "${item.texto_boton || "Visitar sitio"}"`;

    const enlace = document.createElement("a");
    enlace.href = item.enlace;
    enlace.target = "_blank";
    enlace.rel = "noopener noreferrer";
    enlace.className = "pub20-enlace";
    enlace.textContent = item.enlace;

    meta.appendChild(ctaInfo);
    meta.appendChild(enlace);
    cuerpo.appendChild(meta);

    const fechas = document.createElement("div");
    fechas.className = "pub20-fechas";

    const fInicio = document.createElement("span");
    fInicio.textContent = `Inicio: ${formatearFechaLegible(item.fecha_inicio)}`;

    const fFin = document.createElement("span");
    fFin.textContent = `Fin: ${formatearFechaLegible(item.fecha_fin)}`;

    fechas.appendChild(fInicio);
    fechas.appendChild(fFin);
    cuerpo.appendChild(fechas);

    // Métricas reales
    const metricas = document.createElement("div");
    metricas.className = "pub20-metricas";

    const mImp = document.createElement("span");
    mImp.className = "pub20-metrica";
    mImp.innerHTML = `Impresiones: <strong>${formatearNumero(item.impresiones)}</strong>`;

    const mClics = document.createElement("span");
    mClics.className = "pub20-metrica";
    mClics.innerHTML = `Clics: <strong>${formatearNumero(item.clics)}</strong>`;

    const mCtr = document.createElement("span");
    mCtr.className = "pub20-metrica pub20-metrica--ctr";
    mCtr.innerHTML = `CTR: <strong>${Number(item.ctr || 0).toFixed(2)}%</strong>`;

    metricas.appendChild(mImp);
    metricas.appendChild(mClics);
    metricas.appendChild(mCtr);
    cuerpo.appendChild(metricas);

    // Acciones y orden
    const acciones = document.createElement("div");
    acciones.className = "pub20-acciones";

    const ordenGrupo = document.createElement("div");
    ordenGrupo.className = "pub20-orden-botones";

    const btnArriba = document.createElement("button");
    btnArriba.type = "button";
    btnArriba.className = "pub20-btn-orden";
    btnArriba.title = "Subir orden";
    btnArriba.setAttribute("aria-label", "Subir orden");
    btnArriba.textContent = "↑";
    btnArriba.disabled = idxGlobal <= 0;
    btnArriba.addEventListener("click", () => reordenarAnuncio(item.id, "arriba", fila));

    const btnAbajo = document.createElement("button");
    btnAbajo.type = "button";
    btnAbajo.className = "pub20-btn-orden";
    btnAbajo.title = "Bajar orden";
    btnAbajo.setAttribute("aria-label", "Bajar orden");
    btnAbajo.textContent = "↓";
    btnAbajo.disabled = idxGlobal < 0 || idxGlobal >= totalGlobal - 1;
    btnAbajo.addEventListener("click", () => reordenarAnuncio(item.id, "abajo", fila));

    ordenGrupo.appendChild(btnArriba);
    ordenGrupo.appendChild(btnAbajo);

    const botonesAccion = document.createElement("div");
    botonesAccion.className = "pub20-acciones-botones";

    const btnEditar = document.createElement("button");
    btnEditar.type = "button";
    btnEditar.className = "pub20-btn pub20-btn--editar";
    btnEditar.textContent = "Editar";
    btnEditar.addEventListener("click", () => abrirEdicionAnuncio(item));

    const btnVis = document.createElement("button");
    btnVis.type = "button";
    btnVis.className = esVisibleFlag
        ? "pub20-btn pub20-btn--desactivar"
        : "pub20-btn pub20-btn--activar";
    btnVis.textContent = esVisibleFlag ? "Desactivar" : "Activar";
    btnVis.addEventListener("click", () => cambiarVisibilidadAnuncio(item.id, esVisibleFlag ? 0 : 1, fila));

    const btnElim = document.createElement("button");
    btnElim.type = "button";
    btnElim.className = "pub20-btn pub20-btn--eliminar";
    btnElim.textContent = "Eliminar";
    btnElim.addEventListener("click", () => abrirModalEliminar(item));

    botonesAccion.appendChild(btnEditar);
    botonesAccion.appendChild(btnVis);
    botonesAccion.appendChild(btnElim);

    acciones.appendChild(ordenGrupo);
    acciones.appendChild(botonesAccion);

    fila.appendChild(thumb);
    fila.appendChild(cuerpo);
    fila.appendChild(acciones);
    return fila;
}

function establecerEstadoBotonesFila(fila, deshabilitado) {
    if (!fila) return;
    fila.querySelectorAll("button").forEach((btn) => {
        btn.disabled = deshabilitado;
    });
}

/* ================= VISTA PREVIA EN TIEMPO REAL ================= */

function inicializarVistaPreviaEnVivo() {
    const camposTexto = [
        "anuncio-titulo",
        "anuncio-descripcion",
        "anuncio-texto-boton",
        "anuncio-enlace",
        "anuncio-texto-alt",
        "anuncio-encuadre"
    ];

    camposTexto.forEach((id) => {
        const el = document.getElementById(id);
        if (!el || el.dataset.previaVinculada === "1") return;
        el.dataset.previaVinculada = "1";
        el.addEventListener("input", actualizarVistaPreviaEnVivo);
        el.addEventListener("change", actualizarVistaPreviaEnVivo);
    });

    const inputImagen = document.getElementById("anuncio-imagen");
    const nombreArchivo = document.getElementById("nombre-archivo-anuncio");
    const btnQuitarImg = document.getElementById("btn-quitar-imagen-anuncio");

    if (inputImagen && inputImagen.dataset.previaVinculada !== "1") {
        inputImagen.dataset.previaVinculada = "1";
        inputImagen.addEventListener("change", () => {
            const archivo = inputImagen.files && inputImagen.files[0];
            if (!archivo) {
                return;
            }
            document.getElementById("anuncio-eliminar-imagen").value = "0";
            if (nombreArchivo) nombreArchivo.textContent = archivo.name;

            const lector = new FileReader();
            lector.onload = (e) => {
                vistaPreviaImagenActual = String(e.target.result || "");
                actualizarVistaPreviaEnVivo();
            };
            lector.readAsDataURL(archivo);
        });
    }

    if (btnQuitarImg && btnQuitarImg.dataset.previaVinculada !== "1") {
        btnQuitarImg.dataset.previaVinculada = "1";
        btnQuitarImg.addEventListener("click", () => {
            if (inputImagen) inputImagen.value = "";
            vistaPreviaImagenActual = "";
            document.getElementById("anuncio-eliminar-imagen").value = "1";
            if (nombreArchivo) nombreArchivo.textContent = "Sin imagen seleccionada";
            actualizarVistaPreviaEnVivo();
        });
    }

    const btnDesk = document.getElementById("btn-previa-escritorio");
    const btnMob = document.getElementById("btn-previa-movil");
    const stage = document.getElementById("previa-escenario");

    if (btnDesk && btnMob && stage && btnDesk.dataset.vinculado !== "1") {
        btnDesk.dataset.vinculado = "1";
        btnDesk.addEventListener("click", () => {
            btnDesk.classList.add("activo");
            btnMob.classList.remove("activo");
            stage.classList.remove("modo-movil");
        });
        btnMob.addEventListener("click", () => {
            btnMob.classList.add("activo");
            btnDesk.classList.remove("activo");
            stage.classList.add("modo-movil");
        });
    }
}

function actualizarVistaPreviaEnVivo() {
    const titulo = (document.getElementById("anuncio-titulo")?.value || "").trim();
    const desc = (document.getElementById("anuncio-descripcion")?.value || "").trim();
    const cta = (document.getElementById("anuncio-texto-boton")?.value || "").trim() || "Visitar sitio";
    const enlace = (document.getElementById("anuncio-enlace")?.value || "").trim();
    const alt = (document.getElementById("anuncio-texto-alt")?.value || "").trim();
    const encuadre = document.getElementById("anuncio-encuadre")?.value || "cover";

    const prevTitulo = document.getElementById("previa-titulo");
    const prevDesc = document.getElementById("previa-descripcion");
    const prevCta = document.getElementById("previa-cta");
    const prevUrl = document.getElementById("previa-url");
    const prevMarco = document.getElementById("previa-marco-img");
    const prevImg = document.getElementById("imagen-previa-anuncio");
    const prevCard = document.getElementById("previa-tarjeta");
    const btnQuitar = document.getElementById("btn-quitar-imagen-anuncio");

    if (prevTitulo) prevTitulo.textContent = titulo || "Título de tu anuncio";
    if (prevDesc) {
        prevDesc.textContent = desc;
        prevDesc.hidden = desc === "";
    }
    if (prevCta) prevCta.textContent = `${cta} ↗`;
    if (prevUrl) prevUrl.textContent = enlace || "https://ejemplo.com";

    if (prevMarco && prevImg && prevCard) {
        prevMarco.className = `pub20-preview-marco encuadre-${encuadre}`;
        if (vistaPreviaImagenActual !== "") {
            prevImg.src = vistaPreviaImagenActual;
            prevImg.alt = alt || titulo || "Vista previa del anuncio";
            prevMarco.hidden = false;
            prevCard.classList.remove("es-textual");
            if (btnQuitar) btnQuitar.hidden = false;
        } else {
            prevImg.src = "";
            prevMarco.hidden = true;
            prevCard.classList.add("es-textual");
            if (btnQuitar) btnQuitar.hidden = true;
        }
    }
}

/* ================= MODALES Y CRUD ================= */

function abrirModalPublicidad() {
    const modal = document.getElementById("panel-formulario-publicidad");
    ocultarMensajeModalPublicidad();
    if (modal) {
        modal.hidden = false;
        document.body.classList.add("modal-publicidad-abierto");
        const colForm = modal.querySelector(".pub20-form-columna");
        const layoutForm = modal.querySelector(".pub20-form-layout");
        if (colForm) colForm.scrollTop = 0;
        if (layoutForm) layoutForm.scrollTop = 0;
    }
    document.getElementById("anuncio-titulo")?.focus();
}

function cerrarModalPublicidad() {
    const modal = document.getElementById("panel-formulario-publicidad");
    ocultarMensajeModalPublicidad();
    if (modal) {
        modal.hidden = true;
    }
    document.body.classList.remove("modal-publicidad-abierto");
}

function abrirNuevoAnuncio() {
    const formulario = document.getElementById("formulario-publicidad");
    formulario?.reset();
    document.getElementById("anuncio-id").value = "0";
    document.getElementById("anuncio-eliminar-imagen").value = "0";
    document.getElementById("anuncio-texto-boton").value = "Visitar sitio";
    document.getElementById("anuncio-encuadre").value = "cover";
    document.getElementById("anuncio-orden").value = String(anunciosCachePublicidad.length + 1);
    document.getElementById("anuncio-visible").value = "1";

    vistaPreviaImagenActual = "";
    const nombreArchivo = document.getElementById("nombre-archivo-anuncio");
    if (nombreArchivo) nombreArchivo.textContent = "Ningún archivo seleccionado";
    document.getElementById("titulo-form-publicidad").textContent = "Nuevo anuncio";

    actualizarVistaPreviaEnVivo();
    abrirModalPublicidad();
}

function abrirEdicionAnuncio(item) {
    document.getElementById("anuncio-id").value = String(item.id);
    document.getElementById("anuncio-eliminar-imagen").value = "0";
    document.getElementById("anuncio-titulo").value = item.titulo || "";
    document.getElementById("anuncio-descripcion").value = item.descripcion || "";
    document.getElementById("anuncio-texto-boton").value = item.texto_boton || "Visitar sitio";
    document.getElementById("anuncio-encuadre").value = item.encuadre || "cover";
    document.getElementById("anuncio-enlace").value = item.enlace || "";
    document.getElementById("anuncio-texto-alt").value = item.texto_alt || "";
    document.getElementById("anuncio-fecha-inicio").value = convertirSqlADatetimeLocal(item.fecha_inicio);
    document.getElementById("anuncio-fecha-fin").value = convertirSqlADatetimeLocal(item.fecha_fin);
    document.getElementById("anuncio-orden").value = String(item.orden ?? 0);
    document.getElementById("anuncio-visible").value = String(Number(item.visible) === 1 ? 1 : 0);
    document.getElementById("anuncio-imagen").value = "";

    const nombreArchivo = document.getElementById("nombre-archivo-anuncio");
    const rutaImagen = typeof item.imagen === "string" ? item.imagen.trim() : "";

    if (rutaImagen !== "") {
        vistaPreviaImagenActual = `../${rutaImagen}`;
        if (nombreArchivo) nombreArchivo.textContent = "Imagen actual conservada (opcional reemplazar)";
    } else {
        vistaPreviaImagenActual = "";
        if (nombreArchivo) nombreArchivo.textContent = "Sin imagen (anuncio textual). Opcional subir una.";
    }

    document.getElementById("titulo-form-publicidad").textContent = "Editar anuncio";
    actualizarVistaPreviaEnVivo();
    abrirModalPublicidad();
}

function inicializarFormularioPublicidad() {
    const btnNuevo = document.getElementById("btn-nuevo-anuncio");
    const btnCancelar = document.getElementById("btn-cancelar-publicidad");
    const btnCerrar = document.getElementById("btn-cerrar-modal-publicidad");
    const modal = document.getElementById("panel-formulario-publicidad");
    const formulario = document.getElementById("formulario-publicidad");
    const btnGuardar = document.getElementById("btn-guardar-publicidad");

    if (formulario && formulario.dataset.iniciado === "1") return;
    if (formulario) formulario.dataset.iniciado = "1";

    btnNuevo?.addEventListener("click", abrirNuevoAnuncio);
    btnCancelar?.addEventListener("click", cerrarModalPublicidad);
    btnCerrar?.addEventListener("click", cerrarModalPublicidad);

    modal?.addEventListener("click", (e) => {
        if (e.target === modal) cerrarModalPublicidad();
    });

    if (!window.__newscmsKeydownPublicidad) {
        window.__newscmsKeydownPublicidad = true;
        document.addEventListener("keydown", (e) => {
            if (e.key !== "Escape") return;
            const modalElim = document.getElementById("modal-confirmar-eliminar-publicidad");
            if (modalElim && !modalElim.hidden) {
                cerrarModalEliminar();
                return;
            }
            const modalActual = document.getElementById("panel-formulario-publicidad");
            if (modalActual && !modalActual.hidden) {
                cerrarModalPublicidad();
            }
        });
    }

    formulario?.addEventListener("submit", async (e) => {
        e.preventDefault();
        const id = Number(document.getElementById("anuncio-id").value || 0);
        const titulo = document.getElementById("anuncio-titulo").value.trim();
        const enlace = document.getElementById("anuncio-enlace").value.trim();
        const fInicio = document.getElementById("anuncio-fecha-inicio").value.trim();
        const fFin = document.getElementById("anuncio-fecha-fin").value.trim();

        if (!titulo || !enlace) {
            mostrarMensajeModalPublicidad("El título y la URL de destino son obligatorios.");
            return;
        }

        if (!esUrlHttpValida(enlace)) {
            mostrarMensajeModalPublicidad("Ingresa una URL de destino válida (HTTP o HTTPS).");
            return;
        }

        if (fInicio !== "" && fFin !== "" && fFin < fInicio) {
            mostrarMensajeModalPublicidad("La fecha de finalización debe ser posterior o igual a la fecha de inicio.");
            return;
        }

        const form = new FormData(formulario);
        form.append("csrf_token", csrfTokenPublicidad);
        form.append("accion", id > 0 ? "editar" : "crear");

        if (btnGuardar) {
            btnGuardar.disabled = true;
            btnGuardar.textContent = "Guardando...";
        }

        try {
            const respuesta = await enviarOperacionPublicidad(form);
            const resultado = await respuesta.json();

            if (respuesta.ok && resultado.ok) {
                mostrarMensajePublicidad(resultado.mensaje || "Anuncio guardado.", false);
                cerrarModalPublicidad();
                await cargarAnuncios();
                return;
            }

            mostrarMensajeModalPublicidad(resultado.mensaje || "No se pudo guardar el anuncio.");
        } catch {
            mostrarMensajeModalPublicidad("Error de comunicación con el servidor.");
        } finally {
            if (btnGuardar) {
                btnGuardar.disabled = false;
                btnGuardar.textContent = "Guardar anuncio";
            }
        }
    });
}

async function cambiarVisibilidadAnuncio(id, visible, fila) {
    const form = new FormData();
    form.append("csrf_token", csrfTokenPublicidad);
    form.append("accion", "cambiar_visibilidad");
    form.append("id", String(id));
    form.append("visible", String(visible));

    establecerEstadoBotonesFila(fila, true);
    try {
        const respuesta = await enviarOperacionPublicidad(form);
        const resultado = await respuesta.json();
        if (respuesta.ok && resultado.ok) {
            mostrarMensajePublicidad(resultado.mensaje || "Visibilidad actualizada.", false);
            await cargarAnuncios();
        } else {
            mostrarMensajePublicidad(resultado.mensaje || "No se pudo actualizar el estado.", true);
        }
    } catch {
        mostrarMensajePublicidad("Error al actualizar el estado.", true);
    } finally {
        establecerEstadoBotonesFila(fila, false);
    }
}

async function reordenarAnuncio(id, direccion, fila) {
    const form = new FormData();
    form.append("csrf_token", csrfTokenPublicidad);
    form.append("accion", "reordenar");
    form.append("id", String(id));
    form.append("direccion", direccion);

    establecerEstadoBotonesFila(fila, true);
    try {
        const respuesta = await enviarOperacionPublicidad(form);
        const resultado = await respuesta.json();
        if (respuesta.ok && resultado.ok) {
            mostrarMensajePublicidad(resultado.mensaje || "Orden actualizado.", false);
            await cargarAnuncios();
        } else {
            mostrarMensajePublicidad(resultado.mensaje || "No se pudo cambiar el orden.", true);
        }
    } catch {
        mostrarMensajePublicidad("Error al actualizar el orden.", true);
    } finally {
        establecerEstadoBotonesFila(fila, false);
    }
}

function inicializarModalEliminarPublicidad() {
    const modal = document.getElementById("modal-confirmar-eliminar-publicidad");
    const btnCerrar = document.getElementById("btn-cerrar-confirmar-eliminar");
    const btnCancelar = document.getElementById("btn-cancelar-eliminar");
    const btnConfirmar = document.getElementById("btn-confirmar-eliminar");

    if (!modal || modal.dataset.iniciado === "1") return;
    modal.dataset.iniciado = "1";

    btnCerrar?.addEventListener("click", cerrarModalEliminar);
    btnCancelar?.addEventListener("click", cerrarModalEliminar);
    modal.addEventListener("click", (e) => {
        if (e.target === modal) cerrarModalEliminar();
    });

    btnConfirmar?.addEventListener("click", async () => {
        if (!anuncioPendienteEliminar) return;
        const id = anuncioPendienteEliminar.id;
        btnConfirmar.disabled = true;
        btnConfirmar.textContent = "Eliminando...";

        const form = new FormData();
        form.append("csrf_token", csrfTokenPublicidad);
        form.append("accion", "eliminar");
        form.append("id", String(id));

        try {
            const respuesta = await enviarOperacionPublicidad(form);
            const resultado = await respuesta.json();
            if (respuesta.ok && resultado.ok) {
                mostrarMensajePublicidad(resultado.mensaje || "Anuncio eliminado.", false);
                cerrarModalEliminar();
                await cargarAnuncios();
            } else {
                mostrarMensajePublicidad(resultado.mensaje || "No se pudo eliminar el anuncio.", true);
                cerrarModalEliminar();
            }
        } catch {
            mostrarMensajePublicidad("Error al eliminar el anuncio.", true);
            cerrarModalEliminar();
        } finally {
            btnConfirmar.disabled = false;
            btnConfirmar.textContent = "Eliminar anuncio";
        }
    });
}

function abrirModalEliminar(item) {
    anuncioPendienteEliminar = item;
    const texto = document.getElementById("texto-confirmar-eliminar");
    if (texto) {
        texto.textContent = `¿Deseas eliminar permanentemente el anuncio "${item.titulo}"? También se limpiará su imagen asociada si no la utiliza otro anuncio.`;
    }
    const modal = document.getElementById("modal-confirmar-eliminar-publicidad");
    if (modal) modal.hidden = false;
}

function cerrarModalEliminar() {
    anuncioPendienteEliminar = null;
    const modal = document.getElementById("modal-confirmar-eliminar-publicidad");
    if (modal) modal.hidden = true;
}

function mostrarMensajePublicidad(texto, esError) {
    const alerta = document.getElementById("mensaje-publicidad");
    if (!alerta) return;
    alerta.textContent = texto;
    alerta.className = esError ? "alerta-admin alerta-admin-error" : "alerta-admin alerta-admin-exito";
    alerta.hidden = false;
}

function mostrarMensajeModalPublicidad(texto) {
    const alerta = document.getElementById("mensaje-modal-publicidad");
    if (!alerta) {
        mostrarMensajePublicidad(texto, true);
        return;
    }
    alerta.textContent = texto;
    alerta.className = "alerta-admin alerta-admin-error alerta-modal-publicidad";
    alerta.hidden = false;
}

function ocultarMensajeModalPublicidad() {
    const alerta = document.getElementById("mensaje-modal-publicidad");
    if (alerta) {
        alerta.textContent = "";
        alerta.hidden = true;
    }
}

window.NewsCmsAdminModulos = window.NewsCmsAdminModulos || {};
window.NewsCmsAdminModulos["publicidad.html"] = { init: iniciarPublicidadAdmin };
