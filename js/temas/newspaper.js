/**
 * NewsCMS — Plantilla estructural del tema NEWSPAPER (Periódico Digital Tradicional)
 * Construye masthead editorial de diario, banda de edición, sección de Opinión y lectura periodística
 * reutilizando únicamente datos reales del CMS.
 */

(function iniciarPlantillaNewspaper() {
    function ejecutar() {
        construirMastheadPeriodico();
        if (document.getElementById("contenedor-noticia-principal")) {
            inyectarSeccionOpinionReal();
        }
        if (document.getElementById("contenido-detalle-noticia") || window.location.pathname.endsWith("/noticia.html")) {
            enriquecerArticuloPeriodico();
        }
    }

    function construirMastheadPeriodico() {
        const cabecera = document.querySelector(".encabezado");
        if (!cabecera || cabecera.dataset.npMounted === "1") return;
        cabecera.dataset.npMounted = "1";

        const barraSuperior = document.querySelector(".barra-superior-contenido");
        if (barraSuperior) {
            const edicion = document.createElement("span");
            edicion.className = "np-edicion-label";
            edicion.textContent = "EDICIÓN DIGITAL · PERÚ";
            barraSuperior.insertBefore(edicion, barraSuperior.firstChild);

            const accesos = document.createElement("span");
            accesos.className = "np-edicion-accesos";
            const aArch = document.createElement("a");
            aArch.href = "archivo.html";
            aArch.textContent = "Hemeroteca";
            const sep = document.createTextNode(" · ");
            const aRss = document.createElement("a");
            aRss.href = "php/rss.php";
            aRss.textContent = "Edición RSS";
            accesos.appendChild(aArch);
            accesos.appendChild(sep);
            accesos.appendChild(aRss);
            barraSuperior.appendChild(accesos);
        }
    }

    async function inyectarSeccionOpinionReal() {
        const colPrincipal = document.querySelector(".columna-editorial-portada");
        const bloqueSecciones = document.getElementById("secciones");
        if (!colPrincipal || !bloqueSecciones || document.getElementById("np-bloque-opinion")) return;

        try {
            const resp = await fetch("php/noticias.php?modo=publico", { cache: "no-store" });
            if (!resp.ok) return;
            const datos = await resp.json();
            const mapa = new Map();
            [datos.principal, ...(datos.destacadas || []), ...(datos.ultimas || [])]
                .filter(Boolean)
                .forEach((n) => { if (!mapa.has(n.id)) mapa.set(n.id, n); });
            const lista = Array.from(mapa.values());
            if (lista.length === 0) return;

            const seleccion = lista.slice(0, 3);
            const seccion = document.createElement("section");
            seccion.id = "np-bloque-opinion";
            seccion.className = "np-bloque-opinion";
            seccion.setAttribute("aria-label", "Opinión y Análisis Editorial");

            const cab = document.createElement("div");
            cab.className = "np-cabecera-opinion";
            const kicker = document.createElement("span");
            kicker.className = "np-kicker";
            kicker.textContent = "OPINIÓN Y ANÁLISIS";
            const h2 = document.createElement("h2");
            h2.textContent = "Voces y crónicas de la redacción";
            cab.appendChild(kicker);
            cab.appendChild(h2);

            const grid = document.createElement("div");
            grid.className = "np-grid-opinion";

            seleccion.forEach((n) => {
                const art = document.createElement("article");
                art.className = "np-columna-opinion";

                const comilla = document.createElement("span");
                comilla.className = "np-comilla";
                comilla.setAttribute("aria-hidden", "true");
                comilla.textContent = "“";

                const h3 = document.createElement("h3");
                const a = document.createElement("a");
                a.href = `noticia.html?id=${encodeURIComponent(n.id)}`;
                a.textContent = n.titulo;
                h3.appendChild(a);

                const firma = document.createElement("p");
                firma.className = "np-firma-autor";
                const fecha = n.fecha_publicacion ? String(n.fecha_publicacion).slice(0, 10) : "";
                firma.textContent = `Por ${n.autor || "Redacción"}${fecha ? " · " + fecha : ""}`;

                art.appendChild(comilla);
                art.appendChild(h3);
                art.appendChild(firma);
                grid.appendChild(art);
            });

            seccion.appendChild(cab);
            seccion.appendChild(grid);
            colPrincipal.insertBefore(seccion, bloqueSecciones);
        } catch {
            // Sin datos adicionales
        }
    }

    function enriquecerArticuloPeriodico() {
        document.body.classList.add("np-vista-articulo");
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", ejecutar, { once: true });
    } else {
        ejecutar();
    }
})();
