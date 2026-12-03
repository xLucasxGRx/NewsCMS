/**
 * NewsCMS - Cargador dinámico del tema editorial activo y modo Vista Previa en el portal público.
 */

(function iniciarCargadorTemas() {
    const VERSION_TEMAS = "20261203c";
    const params = new URLSearchParams(window.location.search);
    const temaPreview = (params.get("tema_preview") || "").trim();
    const esPreview = /^[a-z][a-z0-9_]{1,50}$/.test(temaPreview);

    const endpoint = esPreview
        ? `php/temas.php?modo=preview&tema=${encodeURIComponent(temaPreview)}`
        : "php/temas.php?modo=activo";

    function aplicarClasesTema(identificador) {
        document.documentElement.dataset.temaActivo = identificador;
        const asignarBody = () => {
            if (!document.body) return;
            document.body.dataset.temaActivo = identificador;
            document.body.classList.add(`tema-${identificador}`);
        };
        if (document.body) {
            asignarBody();
        } else {
            document.addEventListener("DOMContentLoaded", asignarBody, { once: true });
        }
    }

    function mostrarBarraPreview(nombreTema, identificador) {
        const montar = () => {
            if (document.getElementById("barra-preview-tema")) return;
            const barra = document.createElement("div");
            barra.id = "barra-preview-tema";
            barra.setAttribute("role", "status");
            barra.style.cssText = [
                "position:sticky", "top:0", "z-index:9999",
                "background:#0f172a", "color:#f8fafc",
                "padding:0.55rem 1rem", "font-family:system-ui,-apple-system,sans-serif",
                "font-size:0.84rem", "display:flex", "align-items:center",
                "justify-content:space-between", "gap:0.75rem", "flex-wrap:wrap",
                "border-bottom:2px solid #38bdf8"
            ].join(";");

            const texto = document.createElement("span");
            const strong = document.createElement("strong");
            strong.textContent = `Vista previa: ${nombreTema || identificador}`;
            texto.appendChild(strong);
            texto.appendChild(document.createTextNode(" — El tema activo del portal no ha sido modificado."));

            const btnCerrar = document.createElement("a");
            const urlLimpia = new URL(window.location.href);
            urlLimpia.searchParams.delete("tema_preview");
            btnCerrar.href = urlLimpia.toString();
            btnCerrar.textContent = "Cerrar vista previa";
            btnCerrar.style.cssText = [
                "color:#ffffff", "background:#0284c7", "padding:0.3rem 0.75rem",
                "border-radius:6px", "text-decoration:none", "font-weight:600", "font-size:0.8rem"
            ].join(";");

            barra.appendChild(texto);
            barra.appendChild(btnCerrar);
            document.body.insertBefore(barra, document.body.firstChild);

            // Propagar tema_preview en enlaces internos del portal durante la vista previa
            document.addEventListener("click", (ev) => {
                const a = ev.target && ev.target.closest ? ev.target.closest("a[href]") : null;
                if (!a || a.id === "cerrar-preview" || a.closest("#barra-preview-tema")) return;
                const href = a.getAttribute("href") || "";
                if (!href || href.startsWith("#") || href.startsWith("http") || href.startsWith("php/")) return;
                try {
                    const destino = new URL(a.href, window.location.href);
                    if (destino.origin === window.location.origin && /\.(html)$/i.test(destino.pathname)) {
                        destino.searchParams.set("tema_preview", identificador);
                        a.href = destino.toString();
                    }
                } catch {
                    // Ignorar URLs no estándar
                }
            }, true);
        };

        if (document.body) {
            montar();
        } else {
            document.addEventListener("DOMContentLoaded", montar, { once: true });
        }
    }

    fetch(endpoint, { cache: "no-store" })
        .then((respuesta) => (respuesta.ok ? respuesta.json() : null))
        .then((datos) => {
            const enlacePrevio = document.getElementById("tema-activo-css");

            if (!datos || !datos.ok || !datos.activo || !datos.ruta_css) {
                if (enlacePrevio) {
                    enlacePrevio.remove();
                }
                return;
            }

            if (!/^temas\/[a-z][a-z0-9_]{1,50}\/[a-zA-Z0-9._-]+\.css$/.test(datos.ruta_css)) {
                return;
            }

            aplicarClasesTema(datos.identificador);

            const hrefCss = `${datos.ruta_css}?v=${VERSION_TEMAS}`;
            if (enlacePrevio) {
                enlacePrevio.href = hrefCss;
            } else {
                const enlace = document.createElement("link");
                enlace.id = "tema-activo-css";
                enlace.rel = "stylesheet";
                enlace.href = hrefCss;
                document.head.appendChild(enlace);
            }

            if (datos.ruta_plantilla && /^js\/temas\/[a-z][a-z0-9_]{1,50}\.js$/.test(datos.ruta_plantilla)) {
                const script = document.createElement("script");
                script.id = "tema-activo-plantilla";
                script.src = `${datos.ruta_plantilla}?v=${VERSION_TEMAS}`;
                script.defer = true;
                document.head.appendChild(script);
            }

            if (datos.preview) {
                mostrarBarraPreview(datos.nombre, datos.identificador);
            }
        })
        .catch(() => {
            // Si falla la consulta, se mantiene css/estilos.css original
        });
})();
