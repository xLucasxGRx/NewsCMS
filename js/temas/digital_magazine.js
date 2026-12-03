/**
 * NewsCMS — Plantilla estructural del tema DIGITAL MAGAZINE (Revista Digital Contemporánea)
 * Construye Hero fotográfico full-bleed, distribución asimétrica y galería fotográfica real
 * reutilizando únicamente las noticias e imágenes existentes del CMS.
 */

(function iniciarPlantillaDigitalMagazine() {
    function ejecutar() {
        if (document.getElementById("contenedor-noticia-principal")) {
            construirPortadaRevista();
        }
    }

    async function construirPortadaRevista() {
        const main = document.querySelector("main.portada-editorial");
        const rejilla = document.querySelector(".rejilla-editorial-portada");
        if (!main || !rejilla || document.getElementById("dm-hero-visual")) return;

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

            const principal = datos.principal || noticias[0];

            // 1. Hero Fotográfico Full-Bleed en la parte superior de la portada
            const hero = document.createElement("section");
            hero.id = "dm-hero-visual";
            hero.className = "dm-hero-visual";
            hero.setAttribute("aria-label", "Portada de la revista");

            if (principal.imagen) {
                const img = document.createElement("img");
                img.src = principal.imagen;
                img.alt = principal.titulo;
                img.className = "dm-hero-bg";
                hero.appendChild(img);
            }

            const overlay = document.createElement("div");
            overlay.className = "dm-hero-overlay";

            const meta = document.createElement("div");
            meta.className = "dm-hero-meta";
            const pill = document.createElement("span");
            pill.className = "dm-hero-pill";
            pill.textContent = principal.categoria || "Portada";
            const fecha = document.createElement("span");
            fecha.className = "dm-hero-fecha";
            fecha.textContent = principal.fecha_publicacion ? String(principal.fecha_publicacion).slice(0, 10) : "";
            meta.appendChild(pill);
            if (fecha.textContent) meta.appendChild(fecha);

            const h1 = document.createElement("h2");
            h1.className = "dm-hero-titulo";
            const enlaceTitulo = document.createElement("a");
            enlaceTitulo.href = `noticia.html?id=${encodeURIComponent(principal.id)}`;
            enlaceTitulo.textContent = principal.titulo;
            h1.appendChild(enlaceTitulo);

            const bajada = document.createElement("p");
            bajada.className = "dm-hero-resumen";
            bajada.textContent = principal.resumen || "";

            const cta = document.createElement("a");
            cta.href = `noticia.html?id=${encodeURIComponent(principal.id)}`;
            cta.className = "dm-hero-cta";
            cta.textContent = "Leer reportaje →";

            overlay.appendChild(meta);
            overlay.appendChild(h1);
            if (principal.resumen) overlay.appendChild(bajada);
            overlay.appendChild(cta);
            hero.appendChild(overlay);

            main.insertBefore(hero, rejilla);
            document.body.classList.add("dm-hero-activo");

            // 2. Galería fotográfica real ("En imágenes") con las fotos publicadas del CMS
            const conFotos = noticias.filter((n) => n.imagen).slice(0, 4);
            if (conFotos.length > 0 && !document.getElementById("dm-galeria-fotos")) {
                const galeria = document.createElement("section");
                galeria.id = "dm-galeria-fotos";
                galeria.className = "dm-galeria-section";
                galeria.setAttribute("aria-label", "Galería fotográfica editorial");

                const cab = document.createElement("div");
                cab.className = "dm-galeria-header";
                const kicker = document.createElement("span");
                kicker.className = "dm-kicker";
                kicker.textContent = "GALERÍA EDITORIAL";
                const h2Gal = document.createElement("h2");
                h2Gal.textContent = "En imágenes";
                cab.appendChild(kicker);
                cab.appendChild(h2Gal);

                const mosaico = document.createElement("div");
                mosaico.className = "dm-galeria-mosaico";

                conFotos.forEach((item, idx) => {
                    const card = document.createElement("a");
                    card.href = `noticia.html?id=${encodeURIComponent(item.id)}`;
                    card.className = idx === 0 ? "dm-foto-card dm-foto-destacada" : "dm-foto-card";

                    const foto = document.createElement("img");
                    foto.src = item.imagen;
                    foto.alt = item.titulo;
                    foto.loading = "lazy";

                    const cap = document.createElement("div");
                    cap.className = "dm-foto-caption";
                    const catSpan = document.createElement("span");
                    catSpan.textContent = item.categoria || "Actualidad";
                    const titSpan = document.createElement("strong");
                    titSpan.textContent = item.titulo;
                    cap.appendChild(catSpan);
                    cap.appendChild(titSpan);

                    card.appendChild(foto);
                    card.appendChild(cap);
                    mosaico.appendChild(card);
                });

                galeria.appendChild(cab);
                galeria.appendChild(mosaico);
                main.appendChild(galeria);
            }
        } catch {
            // Mantener portada base si falla la consulta
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", ejecutar, { once: true });
    } else {
        ejecutar();
    }
})();
