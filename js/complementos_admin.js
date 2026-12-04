/**
 * NewsCMS - Script de administración de complementos ZIP (admin/complementos.html)
 */

let csrfTokenComplementos = "";
let permisosComplementos = {};

document.addEventListener("DOMContentLoaded", () => {
    iniciarComplementosAdmin();
});

async function iniciarComplementosAdmin() {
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

        csrfTokenComplementos = datos.csrf_token || "";
        permisosComplementos = datos.permisos || {};
        mostrarCabeceraComplementos(datos.usuario);
        window.NewsCmsDrupalShell.aplicarShellPagina({
            modulosPermitidos: datos.modulos_permitidos || ["Dashboard"],
            permisos: permisosComplementos,
            complementosActivos: Array.isArray(datos.complementos_activos) ? datos.complementos_activos : undefined,
            activoClave: "extend",
            subActivoHref: "complementos.html",
            rutaMiga: [
                { texto: "Administración", href: "index.html" },
                { texto: "Extender" }
            ],
            obtenerCsrf: () => csrfTokenComplementos
        });
        inicializarFormularioZip();

        document.getElementById("contenedor-admin").hidden = false;
        await cargarComplementosInstalados();
    } catch {
        window.location.href = "../acceso.html";
    }
}

function mostrarCabeceraComplementos(usuario) {
    document.getElementById("nombre-usuario").textContent = usuario.nombre || "";
    document.getElementById("rol-usuario").textContent = usuario.rol || "";
    document.getElementById("rol-sidebar").textContent = usuario.rol || "";
}

async function cargarComplementosInstalados() {
    const contenedor = document.getElementById("cuerpo-tabla-complementos");
    const totalEl = document.getElementById("total-complementos");

    try {
        const respuesta = await fetch("../php/complementos.php?modo=admin_lista", {
            credentials: "same-origin"
        });
        if (!respuesta.ok) {
            mostrarMensajeComplemento("No se pudo cargar la lista de complementos.", true);
            return;
        }

        const datos = await respuesta.json();
        const lista = datos.complementos || [];

        if (totalEl) {
            totalEl.textContent = lista.length === 1 ? "1 instalado" : `${lista.length} instalados`;
        }

        contenedor.textContent = "";
        if (lista.length === 0) {
            renderizarEstadoVacioComplementos(contenedor);
            return;
        }

        const rutasConfig = {
            feed_redes_sociales: "redes_sociales.html",
            gestor_publicidad: "publicidad.html",
            newsletter: "newsletter.html",
            comentarios_sociales: "comentarios.html"
        };

        const etiquetasZona = {
            portada_superior: "Portada superior",
            portada_inferior: "Portada inferior",
            detalle_noticia: "Detalle de noticia"
        };

        lista.forEach((item) => {
            const estaActivo = Number(item.activo) === 1;

            const tarjeta = document.createElement("article");
            tarjeta.className = estaActivo
                ? "tarjeta-extension extension-activa"
                : "tarjeta-extension extension-inactiva";

            const cabecera = document.createElement("div");
            cabecera.className = "cabecera-extension";

            const identidad = document.createElement("div");
            identidad.className = "identidad-extension";

            const icono = document.createElement("span");
            icono.className = "icono-extension";
            icono.appendChild(crearIconoComplementoSvg(item.identificador));

            const titulos = document.createElement("div");
            titulos.className = "titulos-extension";

            const nombre = document.createElement("h3");
            nombre.className = "nombre-extension";
            nombre.textContent = item.nombre;

            const meta = document.createElement("div");
            meta.className = "meta-extension";

            const version = document.createElement("span");
            version.className = "version-extension";
            version.textContent = `v${item.version}`;
            meta.appendChild(version);

            if (item.zona) {
                const zona = document.createElement("span");
                zona.className = "zona-extension";
                zona.textContent = etiquetasZona[item.zona] || item.zona;
                meta.appendChild(zona);
            }

            titulos.appendChild(nombre);
            titulos.appendChild(meta);
            identidad.appendChild(icono);
            identidad.appendChild(titulos);

            const badge = document.createElement("span");
            badge.className = estaActivo
                ? "estado-extension estado-ext-activo"
                : "estado-extension estado-ext-inactivo";
            badge.textContent = estaActivo ? "Activo" : "Inactivo";

            cabecera.appendChild(identidad);
            cabecera.appendChild(badge);

            const desc = document.createElement("p");
            desc.className = "descripcion-extension";
            desc.textContent = item.descripcion || "Sin descripción disponible.";

            const pie = document.createElement("div");
            pie.className = "pie-extension";

            const acciones = document.createElement("div");
            acciones.className = "acciones-extension";

            const rutaConfig = rutasConfig[item.identificador];
            const puedeConfigurar = permisosComplementos.configurar_complementos !== false;

            if (item.identificador === "ticker_ultima_hora") {
                const btnAyuda = document.createElement("button");
                btnAyuda.type = "button";
                btnAyuda.className = "enlace-accion enlace-ver boton-extension boton-config-extension";
                btnAyuda.appendChild(crearIconoComplementoAccion("config"));
                const lblAyuda = document.createElement("span");
                lblAyuda.textContent = "Cómo funciona";
                btnAyuda.appendChild(lblAyuda);
                btnAyuda.addEventListener("click", () => mostrarModalComoFuncionaTicker());
                acciones.appendChild(btnAyuda);
            } else if (rutaConfig && puedeConfigurar) {
                const enlaceConfig = document.createElement("a");
                enlaceConfig.href = rutaConfig;
                enlaceConfig.className = "enlace-accion enlace-ver boton-extension boton-config-extension";
                enlaceConfig.appendChild(crearIconoComplementoAccion("config"));
                const lblConfig = document.createElement("span");
                lblConfig.textContent = "Configurar";
                enlaceConfig.appendChild(lblConfig);
                acciones.appendChild(enlaceConfig);
            } else if (puedeConfigurar) {
                const btnConfigPers = document.createElement("button");
                btnConfigPers.type = "button";
                btnConfigPers.className = "enlace-accion enlace-ver boton-extension boton-config-extension";
                btnConfigPers.appendChild(crearIconoComplementoAccion("config"));
                const lblConfig = document.createElement("span");
                lblConfig.textContent = "Configurar";
                btnConfigPers.appendChild(lblConfig);
                btnConfigPers.addEventListener("click", () => configurarComplementoPersonalizado(item));
                acciones.appendChild(btnConfigPers);
            }

            const botonEstado = document.createElement("button");
            botonEstado.type = "button";
            botonEstado.className = estaActivo
                ? "enlace-accion boton-extension boton-desactivar-extension"
                : "enlace-accion boton-extension boton-activar-extension";
            botonEstado.appendChild(crearIconoComplementoAccion(estaActivo ? "desactivar" : "activar"));
            const lblEstado = document.createElement("span");
            lblEstado.textContent = estaActivo ? "Desactivar" : "Activar";
            botonEstado.appendChild(lblEstado);
            botonEstado.addEventListener("click", () => {
                cambiarEstado(item.id, estaActivo ? "desactivar" : "activar");
            });

            acciones.appendChild(botonEstado);

            const botonEliminar = document.createElement("button");
            botonEliminar.type = "button";
            botonEliminar.className = "enlace-accion boton-extension boton-eliminar-extension";
            botonEliminar.style.cssText = "color:#b91c1c;border:1px solid #fecaca;background:#fef2f2;";
            botonEliminar.textContent = "Eliminar";
            botonEliminar.addEventListener("click", () => eliminarComplemento(item));
            acciones.appendChild(botonEliminar);

            pie.appendChild(acciones);

            tarjeta.appendChild(cabecera);
            tarjeta.appendChild(desc);
            tarjeta.appendChild(pie);
            contenedor.appendChild(tarjeta);
        });
    } catch {
        mostrarMensajeComplemento("No se pudo cargar la lista de complementos.", true);
    }
}

function inicializarFormularioZip() {
    const formulario = document.getElementById("formulario-instalar-zip");
    const boton = document.getElementById("btn-instalar-zip");

    formulario?.addEventListener("submit", async (e) => {
        e.preventDefault();
        const input = document.getElementById("archivo-zip");
        const archivo = input.files && input.files[0];

        if (!archivo) {
            mostrarMensajeComplemento("Selecciona un archivo ZIP para instalar.", true);
            return;
        }

        boton.disabled = true;
        boton.textContent = "Instalando...";

        const form = new FormData();
        form.append("csrf_token", csrfTokenComplementos);
        form.append("accion", "instalar");
        form.append("archivo_zip", archivo);

        try {
            const respuesta = await fetch("../php/complementos.php", {
                method: "POST",
                body: form,
                credentials: "same-origin"
            });
            const resultado = await respuesta.json();

            if (respuesta.ok && resultado.ok) {
                mostrarMensajeComplemento(resultado.mensaje || "Complemento instalado.", false);
                formulario.reset();
                await cargarComplementosInstalados();
                window.NewsCmsDrupalShell?.sincronizarComplementosSidebar?.(true);
                return;
            }

            mostrarMensajeComplemento(resultado.mensaje || "No se pudo instalar el complemento.", true);
        } catch {
            mostrarMensajeComplemento("Error de comunicación con el servidor.", true);
        } finally {
            boton.disabled = false;
            boton.textContent = "Instalar complemento";
        }
    });
}

async function cambiarEstado(id, accion) {
    const form = new FormData();
    form.append("csrf_token", csrfTokenComplementos);
    form.append("accion", accion);
    form.append("id", String(id));

    try {
        const respuesta = await fetch("../php/complementos.php", {
            method: "POST",
            body: form,
            credentials: "same-origin"
        });
        const resultado = await respuesta.json();

        if (respuesta.ok && resultado.ok) {
            mostrarMensajeComplemento(resultado.mensaje || "Estado actualizado.", false);
            await cargarComplementosInstalados();
            window.NewsCmsDrupalShell?.sincronizarComplementosSidebar?.(true);
            return;
        }

        mostrarMensajeComplemento(resultado.mensaje || "No se pudo actualizar el estado.", true);
    } catch {
        mostrarMensajeComplemento("Error de comunicación con el servidor.", true);
    }
}

function mostrarMensajeComplemento(texto, esError) {
    const alerta = document.getElementById("mensaje-complementos");
    if (!alerta) {
        return;
    }
    alerta.textContent = texto;
    alerta.className = esError ? "alerta-admin alerta-admin-error" : "alerta-admin alerta-admin-exito";
    alerta.hidden = false;
}

function renderizarEstadoVacioComplementos(contenedor) {
    const caja = document.createElement("div");
    caja.className = "estado-vacio-complementos";

    const titulo = document.createElement("strong");
    titulo.className = "titulo-estado-vacio";
    titulo.textContent = "Aún no hay complementos instalados.";

    const nota = document.createElement("p");
    nota.className = "descripcion-estado-vacio";
    nota.textContent = "Utiliza el cargador superior para instalar un complemento oficial desde su paquete ZIP.";

    caja.appendChild(titulo);
    caja.appendChild(nota);
    contenedor.appendChild(caja);
}

function crearIconoComplementoSvg(identificador) {
    const ns = "http://www.w3.org/2000/svg";
    const svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("fill", "none");
    svg.setAttribute("stroke", "currentColor");
    svg.setAttribute("stroke-width", "1.9");
    svg.setAttribute("stroke-linecap", "round");
    svg.setAttribute("stroke-linejoin", "round");
    svg.setAttribute("aria-hidden", "true");

    const agregar = (tag, attrs) => {
        const el = document.createElementNS(ns, tag);
        Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
        svg.appendChild(el);
    };

    if (identificador === "ticker_ultima_hora") {
        agregar("polygon", { points: "13 2 3 14 12 14 11 22 21 10 12 10 13 2" });
    } else if (identificador === "nube_etiquetas") {
        agregar("path", { d: "M12 2H2v10l9.29 9.29a1 1 0 0 0 1.41 0l6.59-6.59a1 1 0 0 0 0-1.41Z" });
        agregar("circle", { cx: "7", cy: "7", r: "1.5" });
    } else if (identificador === "feed_redes_sociales") {
        agregar("circle", { cx: "18", cy: "5", r: "3" });
        agregar("circle", { cx: "6", cy: "12", r: "3" });
        agregar("circle", { cx: "18", cy: "19", r: "3" });
        agregar("path", { d: "m8.59 13.51 6.83 3.98" });
        agregar("path", { d: "m15.41 6.51-6.82 3.98" });
    } else if (identificador === "gestor_publicidad") {
        agregar("path", { d: "m3 11 18-5v12L3 14v-3Z" });
        agregar("path", { d: "M11.6 16.8a3 3 0 1 1-5.8-1.6" });
    } else if (identificador === "newsletter") {
        agregar("rect", { x: "3", y: "5", width: "18", height: "14", rx: "2" });
        agregar("path", { d: "m3 7 9 6 9-6" });
    } else if (identificador === "comentarios_sociales") {
        agregar("path", { d: "M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" });
    } else {
        agregar("path", { d: "M12 2v4" });
        agregar("path", { d: "m6.8 6.8 2.8 2.8" });
        agregar("path", { d: "M20 12h-4" });
        agregar("rect", { x: "6", y: "6", width: "12", height: "12", rx: "3" });
    }

    return svg;
}

function crearIconoComplementoAccion(tipo) {
    const ns = "http://www.w3.org/2000/svg";
    const svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("fill", "none");
    svg.setAttribute("stroke", "currentColor");
    svg.setAttribute("stroke-width", "2");
    svg.setAttribute("stroke-linecap", "round");
    svg.setAttribute("stroke-linejoin", "round");
    svg.setAttribute("class", "icono-accion-tabla");
    svg.setAttribute("aria-hidden", "true");

    const agregar = (tag, attrs) => {
        const el = document.createElementNS(ns, tag);
        Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
        svg.appendChild(el);
    };

    if (tipo === "config") {
        agregar("circle", { cx: "12", cy: "12", r: "3" });
        agregar("path", { d: "M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.09a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.09a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z" });
    } else if (tipo === "activar") {
        agregar("circle", { cx: "12", cy: "12", r: "9" });
        agregar("path", { d: "m8.5 12.5 2.5 2.5 4.5-5" });
    } else if (tipo === "desactivar") {
        agregar("circle", { cx: "12", cy: "12", r: "9" });
        agregar("path", { d: "m4.9 4.9 14.2 14.2" });
    }

    return svg;
}

async function eliminarComplemento(item) {
    if (Number(item.activo) === 1) {
        mostrarMensajeComplemento("Desactiva el complemento antes de eliminarlo.", true);
        return;
    }

    const confirmado = window.confirm(
        `¿Seguro que deseas eliminar permanentemente el complemento «${item.nombre}»? Se eliminarán únicamente sus archivos y su registro; las noticias, usuarios y datos del núcleo permanecerán intactos.`
    );
    if (!confirmado) {
        return;
    }

    const form = new FormData();
    form.append("csrf_token", csrfTokenComplementos);
    form.append("accion", "eliminar");
    form.append("id", String(item.id));

    try {
        const respuesta = await fetch("../php/complementos.php", {
            method: "POST",
            body: form,
            credentials: "same-origin"
        });
        const resultado = await respuesta.json();

        if (respuesta.ok && resultado.ok) {
            mostrarMensajeComplemento(resultado.mensaje || "Complemento eliminado.", false);
            await cargarComplementosInstalados();
            window.NewsCmsDrupalShell?.sincronizarComplementosSidebar?.(true);
            return;
        }
        mostrarMensajeComplemento(resultado.mensaje || "No se pudo eliminar el complemento.", true);
    } catch {
        mostrarMensajeComplemento("Error de conexión al eliminar el complemento.", true);
    }
}

function mostrarModalComoFuncionaTicker() {
    const existente = document.getElementById("modal-como-funciona-ticker");
    if (existente) {
        existente.remove();
    }

    const overlay = document.createElement("div");
    overlay.id = "modal-como-funciona-ticker";
    overlay.setAttribute("role", "dialog");
    overlay.setAttribute("aria-modal", "true");
    overlay.setAttribute("aria-labelledby", "titulo-modal-ticker-ayuda");
    overlay.style.cssText = [
        "position:fixed", "inset:0", "z-index:1200",
        "background:rgba(15,23,42,0.48)", "display:grid",
        "place-items:center", "padding:1rem"
    ].join(";");

    const caja = document.createElement("div");
    caja.style.cssText = [
        "width:100%", "max-width:460px", "background:#ffffff",
        "border:1px solid #d5dde7", "border-radius:10px",
        "box-shadow:0 16px 36px rgba(15,23,42,0.16)", "padding:1.5rem",
        "color:#1f2937", "font-family:inherit"
    ].join(";");

    const titulo = document.createElement("h3");
    titulo.id = "titulo-modal-ticker-ayuda";
    titulo.textContent = "¿Cómo funciona Ticker de Última Hora?";
    titulo.style.cssText = "margin:0 0 0.85rem;font-size:1.1rem;font-weight:700;color:#111827;";

    const lista = document.createElement("ol");
    lista.style.cssText = "margin:0 0 1rem;padding-left:1.3rem;display:flex;flex-direction:column;gap:0.45rem;font-size:0.93rem;color:#374151;line-height:1.45;";
    [
        "Accede a Noticias.",
        "Crea o edita una noticia.",
        "Activa la opción «Marcar como última hora».",
        "Publica la noticia."
    ].forEach((paso) => {
        const li = document.createElement("li");
        li.textContent = paso;
        lista.appendChild(li);
    });

    const nota = document.createElement("p");
    nota.textContent = "Automáticamente aparecerá en el cintillo de última hora del portal.";
    nota.style.cssText = "margin:0 0 1.25rem;font-size:0.9rem;color:#4b5563;line-height:1.5;";

    const pie = document.createElement("div");
    pie.style.cssText = "display:flex;justify-content:flex-end;gap:0.6rem;";

    const btnCerrar = document.createElement("button");
    btnCerrar.type = "button";
    btnCerrar.className = "boton-primario-admin";
    btnCerrar.textContent = "Entendido";

    const cerrar = () => {
        document.removeEventListener("keydown", alPresionarEscape);
        overlay.remove();
    };
    const alPresionarEscape = (ev) => {
        if (ev.key === "Escape") {
            cerrar();
        }
    };

    btnCerrar.addEventListener("click", cerrar);
    overlay.addEventListener("click", (ev) => {
        if (ev.target === overlay) {
            cerrar();
        }
    });
    document.addEventListener("keydown", alPresionarEscape);

    pie.appendChild(btnCerrar);
    caja.appendChild(titulo);
    caja.appendChild(lista);
    caja.appendChild(nota);
    caja.appendChild(pie);
    overlay.appendChild(caja);
    document.body.appendChild(overlay);
    btnCerrar.focus();
}

async function configurarComplementoPersonalizado(item) {
    let actual = { titulo: "Aviso institucional", mensaje: "" };
    try {
        const r = await fetch(`../php/complementos.php?modo=config_publica&identificador=${encodeURIComponent(item.identificador)}`, {
            credentials: "same-origin",
            cache: "no-store"
        });
        const d = await r.json();
        if (d && d.ok && d.config) {
            actual = {
                titulo: d.config.titulo || actual.titulo,
                mensaje: d.config.mensaje || ""
            };
        }
    } catch {
        // Usar valores por defecto
    }

    const nuevoTitulo = window.prompt(`Título del aviso para «${item.nombre}»:`, actual.titulo);
    if (nuevoTitulo === null) return;
    const nuevoMensaje = window.prompt(
        `Mensaje informativo para mostrar en la portada (${item.nombre}):`,
        actual.mensaje || "Comunicado oficial de NewsCMS: consulta las últimas novedades institucionales."
    );
    if (nuevoMensaje === null) return;

    const form = new FormData();
    form.append("csrf_token", csrfTokenComplementos);
    form.append("accion", "guardar_config");
    form.append("identificador", item.identificador);
    form.append("titulo", nuevoTitulo.trim());
    form.append("mensaje", nuevoMensaje.trim());

    try {
        const respuesta = await fetch("../php/complementos.php", {
            method: "POST",
            body: form,
            credentials: "same-origin"
        });
        const resultado = await respuesta.json();
        if (respuesta.ok && resultado.ok) {
            mostrarMensajeComplemento(resultado.mensaje || "Configuración guardada.", false);
        } else {
            mostrarMensajeComplemento(resultado.mensaje || "No se pudo guardar la configuración.", true);
        }
    } catch {
        mostrarMensajeComplemento("Error de conexión al guardar la configuración.", true);
    }
}

window.NewsCmsAdminModulos = window.NewsCmsAdminModulos || {};
window.NewsCmsAdminModulos["complementos.html"] = { init: iniciarComplementosAdmin };
