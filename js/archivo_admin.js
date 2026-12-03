/**
 * NewsCMS — Controlador administrativo del Archivo histórico por fecha (admin/archivo.html)
 * Reutiliza ../php/catalogos.php y ../php/noticias.php?modo=archivo dentro del shell Drupal único.
 */

let csrfTokenArchivo = "";
let paginaActualArchivoAdmin = 1;
let permisosArchivoAdmin = {};

document.addEventListener("DOMContentLoaded", () => {
    iniciarArchivoAdmin();
});

async function iniciarArchivoAdmin() {
    try {
        const respuesta = await fetch("../php/comprobar_sesion.php", {
            credentials: "same-origin"
        });
        if (!respuesta.ok) {
            window.location.href = "../acceso.html";
            return;
        }

        const datos = await respuesta.json();
        if (!datos.autenticado) {
            window.location.href = "../acceso.html";
            return;
        }

        const modulos = datos.modulos_permitidos || [];
        if (!modulos.includes("Noticias")) {
            window.location.href = "index.html";
            return;
        }

        csrfTokenArchivo = datos.csrf_token || "";
        permisosArchivoAdmin = datos.permisos || {};

        const contenedor = document.getElementById("contenedor-admin");
        if (contenedor) {
            contenedor.hidden = false;
        }

        const nombreEl = document.getElementById("nombre-usuario");
        const rolEl = document.getElementById("rol-usuario");
        const rolSidebar = document.getElementById("rol-sidebar");
        if (nombreEl) nombreEl.textContent = datos.usuario.nombre;
        if (rolEl) rolEl.textContent = datos.usuario.rol;
        if (rolSidebar) rolSidebar.textContent = datos.usuario.rol;

        window.NewsCmsDrupalShell.aplicarShellPagina({
            modulosPermitidos: modulos,
            permisos: permisosArchivoAdmin,
            activoClave: "content",
            subActivoHref: "archivo.html",
            rutaMiga: [
                { texto: "Administración", href: "index.html" },
                { texto: "Contenido", href: "noticias.html" },
                { texto: "Archivo histórico" }
            ],
            obtenerCsrf: () => csrfTokenArchivo
        });

        await cargarCategoriasArchivoAdmin();
        inicializarEventosArchivoAdmin();
        await consultarArchivoAdmin();
    } catch {
        window.location.href = "../acceso.html";
    }
}

async function cargarCategoriasArchivoAdmin() {
    const select = document.getElementById("filtro-categoria-admin");
    if (!select) {
        return;
    }

    try {
        const respuesta = await fetch("../php/catalogos.php", { credentials: "same-origin" });
        const datos = await respuesta.json();
        if (!respuesta.ok || !datos.ok) {
            return;
        }
        (datos.categorias || []).forEach((cat) => {
            const opt = document.createElement("option");
            opt.value = cat.identificador;
            opt.textContent = cat.nombre;
            select.appendChild(opt);
        });
    } catch {
        // Sin categorías adicionales
    }
}

function inicializarEventosArchivoAdmin() {
    const formulario = document.getElementById("formulario-archivo-admin");
    const btnLimpiar = document.getElementById("btn-limpiar-archivo-admin");

    formulario?.addEventListener("submit", (e) => {
        e.preventDefault();
        paginaActualArchivoAdmin = 1;
        consultarArchivoAdmin();
    });

    btnLimpiar?.addEventListener("click", () => {
        const anio = document.getElementById("filtro-anio-admin");
        const mes = document.getElementById("filtro-mes-admin");
        const cat = document.getElementById("filtro-categoria-admin");
        if (anio) anio.value = "";
        if (mes) mes.value = "";
        if (cat) cat.value = "";
        paginaActualArchivoAdmin = 1;
        consultarArchivoAdmin();
    });
}

async function consultarArchivoAdmin() {
    const cuerpo = document.getElementById("cuerpo-tabla-archivo-admin");
    const contador = document.getElementById("total-archivo-admin");
    const mensaje = document.getElementById("mensaje-archivo-admin");

    if (mensaje) {
        mensaje.hidden = true;
    }

    const anio = document.getElementById("filtro-anio-admin")?.value || "";
    const mes = document.getElementById("filtro-mes-admin")?.value || "";
    const categoria = document.getElementById("filtro-categoria-admin")?.value || "";

    const params = new URLSearchParams({
        modo: "archivo",
        pagina: String(paginaActualArchivoAdmin)
    });
    if (anio) params.set("anio", anio);
    if (mes) params.set("mes", mes);
    if (categoria) params.set("categoria", categoria);

    try {
        const respuesta = await fetch(`../php/noticias.php?${params.toString()}`, {
            credentials: "same-origin"
        });
        const datos = await respuesta.json();

        if (!respuesta.ok || !datos.ok) {
            mostrarErrorArchivoAdmin("No se pudo consultar el archivo histórico.");
            return;
        }

        poblarAniosArchivoAdmin(datos.anios_disponibles || [], anio);

        const noticias = datos.noticias || [];
        const total = Number(datos.total || 0);
        const totalPaginas = Number(datos.total_paginas || 0);
        paginaActualArchivoAdmin = Number(datos.pagina || 1);

        if (contador) {
            contador.textContent = total === 1 ? "1 noticia" : `${total} noticias`;
        }

        renderizarTablaArchivoAdmin(cuerpo, noticias);
        renderizarPaginacionArchivoAdmin(totalPaginas, paginaActualArchivoAdmin);
    } catch {
        mostrarErrorArchivoAdmin("No se pudo conectar con el servidor para cargar el archivo.");
    }
}

function mostrarErrorArchivoAdmin(texto) {
    const mensaje = document.getElementById("mensaje-archivo-admin");
    if (mensaje) {
        mensaje.textContent = texto;
        mensaje.className = "alerta-admin alerta-error";
        mensaje.hidden = false;
    }
}

function poblarAniosArchivoAdmin(anios, anioSeleccionado) {
    const select = document.getElementById("filtro-anio-admin");
    if (!select) {
        return;
    }

    select.textContent = "";
    const optTodos = document.createElement("option");
    optTodos.value = "";
    optTodos.textContent = "Todos los años";
    select.appendChild(optTodos);

    anios.forEach((anio) => {
        const opt = document.createElement("option");
        opt.value = String(anio);
        opt.textContent = String(anio);
        select.appendChild(opt);
    });

    if (anioSeleccionado) {
        select.value = anioSeleccionado;
    }
}

function renderizarTablaArchivoAdmin(cuerpo, noticias) {
    if (!cuerpo) {
        return;
    }
    cuerpo.textContent = "";

    if (noticias.length === 0) {
        const tr = document.createElement("tr");
        const td = document.createElement("td");
        td.colSpan = 5;
        td.className = "celda-vacia";
        td.textContent = "No se encontraron noticias publicadas con los filtros seleccionados.";
        tr.appendChild(td);
        cuerpo.appendChild(tr);
        return;
    }

    const puedeEditar = Boolean(permisosArchivoAdmin.editar_todas_noticias || permisosArchivoAdmin.editar_noticias_propias);

    noticias.forEach((n) => {
        const tr = document.createElement("tr");

        const tdTitulo = document.createElement("td");
        const strong = document.createElement("strong");
        strong.textContent = n.titulo || "Sin título";
        tdTitulo.appendChild(strong);
        if (n.resumen) {
            const p = document.createElement("p");
            p.className = "texto-secundario-tabla";
            p.textContent = n.resumen.length > 120 ? `${n.resumen.slice(0, 117)}...` : n.resumen;
            tdTitulo.appendChild(p);
        }

        const tdCat = document.createElement("td");
        const badgeCat = document.createElement("span");
        badgeCat.className = "etiqueta-categoria-tabla";
        badgeCat.textContent = n.categoria || "Sin categoría";
        tdCat.appendChild(badgeCat);

        const tdAutor = document.createElement("td");
        tdAutor.textContent = n.autor || "Redacción";

        const tdFecha = document.createElement("td");
        tdFecha.textContent = n.fecha_publicacion ? String(n.fecha_publicacion).slice(0, 10) : "—";

        const tdAcciones = document.createElement("td");
        tdAcciones.className = "celda-acciones-noticias";

        const verLink = document.createElement("a");
        verLink.href = `../noticia.html?id=${encodeURIComponent(n.id)}`;
        verLink.target = "_blank";
        verLink.rel = "noopener noreferrer";
        verLink.className = "boton-accion-tabla";
        verLink.textContent = "Ver ↗";
        tdAcciones.appendChild(verLink);

        if (puedeEditar) {
            const editLink = document.createElement("a");
            editLink.href = `editar_noticia.html?id=${encodeURIComponent(n.id)}`;
            editLink.className = "boton-accion-tabla";
            editLink.textContent = "Editar";
            tdAcciones.appendChild(editLink);
        }

        tr.appendChild(tdTitulo);
        tr.appendChild(tdCat);
        tr.appendChild(tdAutor);
        tr.appendChild(tdFecha);
        tr.appendChild(tdAcciones);
        cuerpo.appendChild(tr);
    });
}

function renderizarPaginacionArchivoAdmin(totalPaginas, paginaActual) {
    const nav = document.getElementById("paginacion-archivo-admin");
    if (!nav) {
        return;
    }

    nav.textContent = "";
    if (totalPaginas <= 1) {
        nav.hidden = true;
        return;
    }

    nav.hidden = false;

    const btnPrev = document.createElement("button");
    btnPrev.type = "button";
    btnPrev.className = "boton-secundario-admin";
    btnPrev.textContent = "← Anterior";
    btnPrev.disabled = paginaActual <= 1;
    btnPrev.addEventListener("click", () => {
        paginaActualArchivoAdmin = Math.max(1, paginaActual - 1);
        consultarArchivoAdmin();
    });

    const indicador = document.createElement("span");
    indicador.className = "etiqueta-tabla";
    indicador.textContent = `Página ${paginaActual} de ${totalPaginas}`;

    const btnNext = document.createElement("button");
    btnNext.type = "button";
    btnNext.className = "boton-secundario-admin";
    btnNext.textContent = "Siguiente →";
    btnNext.disabled = paginaActual >= totalPaginas;
    btnNext.addEventListener("click", () => {
        paginaActualArchivoAdmin = Math.min(totalPaginas, paginaActual + 1);
        consultarArchivoAdmin();
    });

    nav.appendChild(btnPrev);
    nav.appendChild(indicador);
    nav.appendChild(btnNext);
}

window.NewsCmsAdminModulos = window.NewsCmsAdminModulos || {};
window.NewsCmsAdminModulos["archivo.html"] = { init: iniciarArchivoAdmin };
