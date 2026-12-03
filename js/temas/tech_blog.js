/**
 * NewsCMS — Plantilla estructural del tema TECH BLOG (Portal Tecnológico Moderno)
 * Agrega barra de etiquetas temáticas reales, cálculo de tiempo estimado de lectura
 * y Tabla de Contenidos (TOC) automática en detalle de artículo.
 */

(function iniciarPlantillaTechBlog() {
    function ejecutar() {
        inyectarBarraEtiquetasTematicas();
        if (document.getElementById("contenedor-noticia-principal")) {
            inyectarModuloInnovacionYLectura();
        }
        if (window.location.pathname.endsWith("/noticia.html")) {
            observarYConstruirTocArticulo();
        }
    }

    function calcularMinutosLectura(texto) {
        const palabras = String(texto || "").trim().split(/\s+/).filter(Boolean).length;
        return Math.max(1, Math.ceil(palabras / 200));
    }

    async function inyectarBarraEtiquetasTematicas() {
        const nav = document.querySelector(".navegacion");
        if (!nav || document.getElementById("tb-barra-etiquetas")) return;

        try {
            const resp = await fetch("php/catalogos.php", { cache: "no-store" });
            if (!resp.ok) return;
            const datos = await resp.json();
            const etiquetas = Array.isArray(datos.etiquetas) ? datos.etiquetas.slice(0, 10) : [];
            if (etiquetas.length === 0) return;

            const barra = document.createElement("div");
            barra.id = "tb-barra-etiquetas";
            barra.className = "tb-barra-etiquetas";
            barra.setAttribute("aria-label", "Etiquetas temáticas");

            const inner = document.createElement("div");
            inner.className = "contenedor tb-etiquetas-inner";

            const label = document.createElement("span");
            label.className = "tb-etiquetas-label";
            label.textContent = "TEMAS //";
            inner.appendChild(label);

            etiquetas.forEach((et) => {
                const a = document.createElement("a");
                a.href = `noticias.html?etiqueta=${encodeURIComponent(et.identificador || et.nombre)}`;
                a.className = "tb-chip-etiqueta";
                a.textContent = `#${et.nombre}`;
                inner.appendChild(a);
            });

            barra.appendChild(inner);
            nav.insertAdjacentElement("afterend", barra);
        } catch {
            // Sin barra de etiquetas si falla la consulta
        }
    }

    async function inyectarModuloInnovacionYLectura() {
        const main = document.querySelector("main.portada-editorial");
        const rejilla = document.querySelector(".rejilla-editorial-portada");
        if (!main || !rejilla || document.getElementById("tb-modular-grid")) return;

        try {
            const resp = await fetch("php/noticias.php?modo=publico", { cache: "no-store" });
            if (!resp.ok) return;
            const datos = await resp.json();
            const mapa = new Map();
            [datos.principal, ...(datos.destacadas || []), ...(datos.ultimas || [])]
                .filter(Boolean)
                .forEach((n) => { if (!mapa.has(n.id)) mapa.set(n.id, n); });
            const noticias = Array.from(mapa.values());
            if (noticias.length === 0) return;

            const seccion = document.createElement("section");
            seccion.id = "tb-modular-grid";
            seccion.className = "tb-modular-section";
            seccion.setAttribute("aria-label", "Radar tecnológico y lecturas rápidas");

            const cab = document.createElement("div");
            cab.className = "tb-section-header";
            const badge = document.createElement("span");
            badge.className = "tb-mono-badge";
            badge.textContent = "FEED TÉCNICO · LECTURA RÁPIDA";
            const h2 = document.createElement("h2");
            h2.textContent = "Últimas publicaciones y análisis";
            cab.appendChild(badge);
            cab.appendChild(h2);

            const grid = document.createElement("div");
            grid.className = "tb-cards-grid";

            noticias.slice(0, 4).forEach((n) => {
                const card = document.createElement("article");
                card.className = "tb-tech-card";

                const top = document.createElement("div");
                top.className = "tb-card-top";
                const cat = document.createElement("span");
                cat.className = "tb-card-cat";
                cat.textContent = n.categoria || "Tecnología";
                const mins = calcularMinutosLectura(`${n.titulo || ""} ${n.resumen || ""}`);
                const tiempo = document.createElement("span");
                tiempo.className = "tb-reading-time";
                tiempo.textContent = `${mins} min de lectura`;
                top.appendChild(cat);
                top.appendChild(tiempo);

                const h3 = document.createElement("h3");
                const a = document.createElement("a");
                a.href = `noticia.html?id=${encodeURIComponent(n.id)}`;
                a.textContent = n.titulo;
                h3.appendChild(a);

                const res = document.createElement("p");
                res.className = "tb-card-resumen";
                res.textContent = n.resumen || "";

                const foot = document.createElement("div");
                foot.className = "tb-card-autor";
                const avatar = document.createElement("span");
                avatar.className = "tb-autor-avatar";
                avatar.textContent = (n.autor || "N").trim().charAt(0).toUpperCase();
                const info = document.createElement("span");
                const fecha = n.fecha_publicacion ? String(n.fecha_publicacion).slice(0, 10) : "";
                info.textContent = `${n.autor || "Redacción"}${fecha ? " · " + fecha : ""}`;
                foot.appendChild(avatar);
                foot.appendChild(info);

                card.appendChild(top);
                card.appendChild(h3);
                if (n.resumen) card.appendChild(res);
                card.appendChild(foot);
                grid.appendChild(card);
            });

            seccion.appendChild(cab);
            seccion.appendChild(grid);
            main.insertBefore(seccion, rejilla);
        } catch {
            // Mantener portada base
        }
    }

    function observarYConstruirTocArticulo() {
        const intentar = () => {
            const cuerpo = document.querySelector(".cuerpo-noticia");
            const articulo = document.querySelector("article.detalle-noticia, article.articulo-detalle, main article");
            if (!cuerpo || !articulo || document.getElementById("tb-toc-panel")) return false;
            if ((cuerpo.textContent || "").trim().length < 20) return false;

            const minutos = calcularMinutosLectura(cuerpo.textContent);
            const metaTiempo = document.createElement("div");
            metaTiempo.className = "tb-articulo-reading-pill";
            metaTiempo.textContent = `Tiempo estimado de lectura: ${minutos} min`;
            cuerpo.insertAdjacentElement("beforebegin", metaTiempo);

            const encabezados = Array.from(cuerpo.querySelectorAll("h2, h3"));
            const toc = document.createElement("aside");
            toc.id = "tb-toc-panel";
            toc.className = "tb-toc-panel";
            toc.setAttribute("aria-label", "Tabla de contenidos");

            const tit = document.createElement("strong");
            tit.className = "tb-toc-titulo";
            tit.textContent = "TABLA DE CONTENIDOS";
            toc.appendChild(tit);

            const ul = document.createElement("ul");
            ul.className = "tb-toc-lista";

            if (encabezados.length > 0) {
                encabezados.forEach((h, idx) => {
                    if (!h.id) h.id = `tb-sec-${idx + 1}`;
                    const li = document.createElement("li");
                    const a = document.createElement("a");
                    a.href = `#${h.id}`;
                    a.textContent = h.textContent.trim();
                    li.appendChild(a);
                    ul.appendChild(li);
                });
            } else {
                const li = document.createElement("li");
                const a = document.createElement("a");
                a.href = "#top";
                a.textContent = "Lectura principal";
                li.appendChild(a);
                ul.appendChild(li);
            }

            toc.appendChild(ul);
            cuerpo.insertAdjacentElement("beforebegin", toc);
            return true;
        };

        if (!intentar()) {
            const obs = new MutationObserver(() => {
                if (intentar()) obs.disconnect();
            });
            obs.observe(document.body, { childList: true, subtree: true });
            setTimeout(() => obs.disconnect(), 5000);
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", ejecutar, { once: true });
    } else {
        ejecutar();
    }
})();
