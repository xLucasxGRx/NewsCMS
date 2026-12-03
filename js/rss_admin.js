/**
 * NewsCMS — Controlador administrativo del Canal RSS (admin/rss.html)
 * Consume y valida en vivo ../php/rss.php dentro del shell administrativo Drupal único.
 */

let csrfTokenRss = "";

document.addEventListener("DOMContentLoaded", () => {
    iniciarRssAdmin();
});

async function iniciarRssAdmin() {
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

        csrfTokenRss = datos.csrf_token || "";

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
            modulosPermitidos: datos.modulos_permitidos || ["Dashboard"],
            permisos: datos.permisos || {},
            activoClave: "rss",
            rutaMiga: [
                { texto: "Administración", href: "index.html" },
                { texto: "Canal RSS" }
            ],
            obtenerCsrf: () => csrfTokenRss
        });

        const urlAbsoluta = new URL("../php/rss.php", window.location.href).href;
        const inputUrl = document.getElementById("url-feed-rss");
        if (inputUrl) {
            inputUrl.value = urlAbsoluta;
        }

        document.getElementById("btn-copiar-rss")?.addEventListener("click", async () => {
            try {
                await navigator.clipboard.writeText(urlAbsoluta);
                mostrarAvisoRss("Dirección del canal RSS copiada al portapapeles.", "alerta-exito");
            } catch {
                if (inputUrl) {
                    inputUrl.select();
                }
                mostrarAvisoRss("Selecciona y copia la dirección del campo superior.", "alerta-exito");
            }
        });

        document.getElementById("btn-recargar-rss")?.addEventListener("click", () => {
            cargarCanalRss();
        });

        await cargarCanalRss();
    } catch {
        window.location.href = "../acceso.html";
    }
}

function mostrarAvisoRss(texto, clase) {
    const el = document.getElementById("mensaje-rss-admin");
    if (!el) return;
    el.textContent = texto;
    el.className = `alerta-admin ${clase}`;
    el.hidden = false;
}

async function cargarCanalRss() {
    const cuerpo = document.getElementById("cuerpo-tabla-rss");
    const totalEl = document.getElementById("total-items-rss");
    const metaAct = document.getElementById("meta-rss-actualizacion");
    const tituloCanal = document.getElementById("rss-titulo-canal");
    const idiomaCanal = document.getElementById("rss-idioma-canal");
    const aviso = document.getElementById("mensaje-rss-admin");

    if (aviso) aviso.hidden = true;

    try {
        const respuesta = await fetch("../php/rss.php", {
            credentials: "same-origin",
            cache: "no-store"
        });
        if (!respuesta.ok) {
            mostrarAvisoRss("No se pudo obtener el canal RSS del servidor.", "alerta-error");
            return;
        }

        const xmlTexto = await respuesta.text();
        const parser = new DOMParser();
        const xmlDoc = parser.parseFromString(xmlTexto, "application/xml");

        if (xmlDoc.querySelector("parsererror")) {
            mostrarAvisoRss("El canal RSS devolvió un XML con errores de formato.", "alerta-error");
            return;
        }

        const channel = xmlDoc.querySelector("channel");
        const titulo = channel?.querySelector(":scope > title")?.textContent?.trim() || "NewsCMS";
        const idioma = channel?.querySelector(":scope > language")?.textContent?.trim() || "es-PE";
        const lastBuild = channel?.querySelector(":scope > lastBuildDate")?.textContent?.trim() || "";

        if (tituloCanal) tituloCanal.textContent = titulo;
        if (idiomaCanal) idiomaCanal.textContent = `Idioma: ${idioma}`;
        if (metaAct) metaAct.textContent = lastBuild ? `Última generación: ${lastBuild}` : "Canal RSS 2.0 activo";

        const items = Array.from(xmlDoc.querySelectorAll("channel > item"));
        if (totalEl) {
            totalEl.textContent = items.length === 1 ? "1 entrada" : `${items.length} entradas`;
        }

        if (!cuerpo) return;
        cuerpo.textContent = "";

        if (items.length === 0) {
            const tr = document.createElement("tr");
            const td = document.createElement("td");
            td.colSpan = 4;
            td.className = "celda-vacia";
            td.textContent = "Todavía no hay noticias publicadas en el canal RSS.";
            tr.appendChild(td);
            cuerpo.appendChild(tr);
            return;
        }

        items.forEach((item) => {
            const tr = document.createElement("tr");

            const tituloItem = item.querySelector("title")?.textContent?.trim() || "Sin título";
            const descItem = item.querySelector("description")?.textContent?.trim() || "";
            const catItem = item.querySelector("category")?.textContent?.trim() || "General";
            const pubDate = item.querySelector("pubDate")?.textContent?.trim() || "—";
            const linkItem = item.querySelector("link")?.textContent?.trim() || "../index.html";

            const tdTitulo = document.createElement("td");
            const strong = document.createElement("strong");
            strong.textContent = tituloItem;
            tdTitulo.appendChild(strong);
            if (descItem && descItem !== tituloItem) {
                const p = document.createElement("p");
                p.className = "texto-secundario-tabla";
                p.textContent = descItem.length > 130 ? `${descItem.slice(0, 127)}...` : descItem;
                tdTitulo.appendChild(p);
            }

            const tdCat = document.createElement("td");
            const badge = document.createElement("span");
            badge.className = "etiqueta-categoria-tabla";
            badge.textContent = catItem;
            tdCat.appendChild(badge);

            const tdFecha = document.createElement("td");
            tdFecha.textContent = pubDate;

            const tdAcc = document.createElement("td");
            const a = document.createElement("a");
            a.href = linkItem;
            a.target = "_blank";
            a.rel = "noopener noreferrer";
            a.className = "boton-accion-tabla";
            a.textContent = "Abrir noticia ↗";
            tdAcc.appendChild(a);

            tr.appendChild(tdTitulo);
            tr.appendChild(tdCat);
            tr.appendChild(tdFecha);
            tr.appendChild(tdAcc);
            cuerpo.appendChild(tr);
        });
    } catch {
        mostrarAvisoRss("Error de red al consultar el canal RSS.", "alerta-error");
    }
}

window.NewsCmsAdminModulos = window.NewsCmsAdminModulos || {};
window.NewsCmsAdminModulos["rss.html"] = { init: iniciarRssAdmin };
