/**
 * NewsCMS — Plantilla estructural del tema SPORTS NEWS (Periódico Deportivo Profesional)
 * Construye franja deportiva de titulares, hero dividido de alto impacto, espacio limpio
 * de agenda/resultados (sin inventar marcadores ni equipos) y galería deportiva real.
 */

(function iniciarPlantillaSportsNews() {
    function ejecutar() {
        if (document.getElementById("contenedor-noticia-principal")) {
            construirPortadaDeportiva();
        }
    }

    async function construirPortadaDeportiva() {
        const main = document.querySelector("main.portada-editorial");
        const rejilla = document.querySelector(".rejilla-editorial-portada");
        if (!main || !rejilla || document.getElementById("sn-hero-deportivo")) return;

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

            // Priorizar una noticia real de Deportes si existe, sino la principal real
            const principal = noticias.find((n) => String(n.categoria || "").toLowerCase().includes("deport"))
                || datos.principal
                || noticias[0];

            // 1. Franja superior de titulares deportivos en vivo
            const franja = document.createElement("div");
            franja.id = "sn-ticker-deportivo";
            franja.className = "sn-ticker-deportivo";
            const badgeLive = document.createElement("span");
            badgeLive.className = "sn-live-badge";
            badgeLive.textContent = "ÚLTIMA HORA";
            const listaTicker = document.createElement("div");
            listaTicker.className = "sn-ticker-items";

            noticias.slice(0, 3).forEach((item) => {
                const a = document.createElement("a");
                a.href = `noticia.html?id=${encodeURIComponent(item.id)}`;
                a.textContent = `${item.categoria ? "[" + item.categoria.toUpperCase() + "] " : ""}${item.titulo}`;
                listaTicker.appendChild(a);
            });
            franja.appendChild(badgeLive);
            franja.appendChild(listaTicker);
            main.insertBefore(franja, rejilla);

            // 2. Hero deportivo dividido (imagen izquierda + bloque alto contraste derecha)
            const hero = document.createElement("section");
            hero.id = "sn-hero-deportivo";
            hero.className = "sn-hero-deportivo";
            hero.setAttribute("aria-label", "Titular deportivo principal");

            const media = document.createElement("div");
            media.className = "sn-hero-media";
            if (principal.imagen) {
                const img = document.createElement("img");
                img.src = principal.imagen;
                img.alt = principal.titulo;
                media.appendChild(img);
            }

            const panel = document.createElement("div");
            panel.className = "sn-hero-panel";
            const catBadge = document.createElement("span");
            catBadge.className = "sn-cat-badge";
            catBadge.textContent = (principal.categoria || "DEPORTES").toUpperCase();

            const h2 = document.createElement("h2");
            const aTit = document.createElement("a");
            aTit.href = `noticia.html?id=${encodeURIComponent(principal.id)}`;
            aTit.textContent = principal.titulo;
            h2.appendChild(aTit);

            const bajada = document.createElement("p");
            bajada.className = "sn-hero-bajada";
            bajada.textContent = principal.resumen || "";

            const meta = document.createElement("div");
            meta.className = "sn-hero-meta";
            const fecha = principal.fecha_publicacion ? String(principal.fecha_publicacion).slice(0, 10) : "";
            meta.textContent = `${principal.autor || "Redacción"}${fecha ? " · " + fecha : ""}`;

            const cta = document.createElement("a");
            cta.href = `noticia.html?id=${encodeURIComponent(principal.id)}`;
            cta.className = "sn-hero-btn";
            cta.textContent = "VER CRÓNICA COMPLETA →";

            panel.appendChild(catBadge);
            panel.appendChild(h2);
            if (principal.resumen) panel.appendChild(bajada);
            panel.appendChild(meta);
            panel.appendChild(cta);

            hero.appendChild(media);
            hero.appendChild(panel);
            main.insertBefore(hero, rejilla);
            document.body.classList.add("sn-hero-activo");

            // 3. Espacio estructurado de Marcador / Agenda (sin inventar partidos ni resultados)
            const marcador = document.createElement("section");
            marcador.id = "sn-panel-marcador";
            marcador.className = "sn-panel-marcador";
            marcador.setAttribute("aria-label", "Resultados y agenda deportiva");

            const mHead = document.createElement("div");
            mHead.className = "sn-marcador-head";
            const mTit = document.createElement("strong");
            mTit.textContent = "MARCADOR Y AGENDA DEPORTIVA";
            const mLink = document.createElement("a");
            mLink.href = "noticias.html?categoria=deportes";
            mLink.textContent = "Ver sección Deportes →";
            mHead.appendChild(mTit);
            mHead.appendChild(mLink);

            const mBody = document.createElement("p");
            mBody.className = "sn-marcador-estado";
            mBody.textContent = "No hay resultados ni partidos estructurados registrados en este momento. Consulta las crónicas, análisis y coberturas deportivas publicadas.";

            marcador.appendChild(mHead);
            marcador.appendChild(mBody);
            main.insertBefore(marcador, rejilla);
        } catch {
            // Mantener portada base
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", ejecutar, { once: true });
    } else {
        ejecutar();
    }
})();
