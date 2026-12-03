/**
 * NewsCMS — Controlador de navegación dinámica administrativa (PJAX / Fetch + History API)
 * Actualiza únicamente <main> sin recargar el documento ni reconstruir sidebar o cabecera.
 */

(function (global) {
    const VISTAS_DINAMICAS = new Set([
        "index.html",
        "noticias.html",
        "editar_noticia.html",
        "archivo.html",
        "revision.html",
        "categorias.html",
        "etiquetas.html",
        "temas.html",
        "complementos.html",
        "redes_sociales.html",
        "comentarios.html",
        "newsletter.html",
        "publicidad.html",
        "configuracion.html",
        "usuarios.html",
        "rss.html"
    ]);

    global.NewsCmsAdminModulos = global.NewsCmsAdminModulos || {};

    const scriptsCargados = new Set();
    let vistaActual = obtenerVistaDesdeUrl(window.location.href);
    let abortadorNavegacion = null;
    let barraProgreso = null;

    function normalizarRutaScript(src) {
        try {
            const u = new URL(src, window.location.href);
            return u.pathname.toLowerCase();
        } catch {
            return String(src || "").split("?")[0].toLowerCase();
        }
    }

    function registrarScriptsIniciales() {
        document.querySelectorAll("script[src]").forEach((s) => {
            scriptsCargados.add(normalizarRutaScript(s.getAttribute("src")));
        });
    }

    function obtenerVistaDesdeUrl(urlStr) {
        try {
            const u = new URL(urlStr, window.location.href);
            if (u.origin !== window.location.origin) {
                return null;
            }
            const partes = u.pathname.split("/").filter(Boolean);
            if (partes.length < 2) {
                return null;
            }
            const carpeta = partes[partes.length - 2].toLowerCase();
            const archivo = partes[partes.length - 1].toLowerCase();
            if (carpeta !== "admin" || !VISTAS_DINAMICAS.has(archivo)) {
                return null;
            }
            return archivo;
        } catch {
            return null;
        }
    }

    function asegurarBarraProgreso() {
        if (barraProgreso && document.body.contains(barraProgreso)) {
            return barraProgreso;
        }
        barraProgreso = document.createElement("div");
        barraProgreso.id = "drupal-pjax-bar";
        barraProgreso.className = "drupal-pjax-bar";
        barraProgreso.setAttribute("aria-hidden", "true");
        document.body.appendChild(barraProgreso);
        return barraProgreso;
    }

    function mostrarCarga() {
        const bar = asegurarBarraProgreso();
        bar.classList.remove("completado");
        bar.classList.add("activo");
        const main = document.querySelector(".area-principal > main");
        if (main) {
            main.setAttribute("aria-busy", "true");
        }
    }

    function ocultarCarga() {
        const bar = asegurarBarraProgreso();
        bar.classList.remove("activo");
        bar.classList.add("completado");
        const main = document.querySelector(".area-principal > main");
        if (main) {
            main.removeAttribute("aria-busy");
        }
    }

    function cargarScriptSiFalta(src) {
        const clave = normalizarRutaScript(src);
        if (scriptsCargados.has(clave)) {
            return Promise.resolve();
        }
        return new Promise((resolve, reject) => {
            const script = document.createElement("script");
            script.src = src;
            script.async = false;
            script.onload = () => {
                scriptsCargados.add(clave);
                resolve();
            };
            script.onerror = () => reject(new Error(`No se pudo cargar el script ${src}`));
            document.body.appendChild(script);
        });
    }

    function cerrarDrawerMovilSiAbierto() {
        const barra = document.getElementById("barra-lateral");
        const boton = document.getElementById("boton-sidebar");
        const backdrop = document.getElementById("drupal-sidebar-backdrop");
        if (barra && barra.classList.contains("abierta")) {
            barra.classList.remove("abierta");
            if (boton) boton.setAttribute("aria-expanded", "false");
            if (backdrop) backdrop.hidden = true;
        }
    }

    async function navegar(urlDestino, opciones = {}) {
        const vistaDestino = obtenerVistaDesdeUrl(urlDestino);
        if (!vistaDestino) {
            window.location.href = urlDestino;
            return;
        }

        const uDestino = new URL(urlDestino, window.location.href);
        const uActual = new URL(window.location.href);

        // Si es solo un cambio de #ancla en la misma vista y misma query, hacer scroll suave sin recargar
        if (
            uDestino.pathname === uActual.pathname
            && uDestino.search === uActual.search
            && uDestino.hash
            && opciones.forzar !== true
        ) {
            if (opciones.pushState !== false) {
                window.history.pushState({ vista: vistaDestino, url: uDestino.href }, "", uDestino.href);
            }
            const objetivo = document.getElementById(uDestino.hash.slice(1));
            if (objetivo) {
                objetivo.scrollIntoView({ behavior: "smooth", block: "start" });
            }
            cerrarDrawerMovilSiAbierto();
            return;
        }

        if (abortadorNavegacion) {
            abortadorNavegacion.abort();
        }
        abortadorNavegacion = new AbortController();
        const signal = abortadorNavegacion.signal;

        if (global.NewsCmsDrupalShell && typeof global.NewsCmsDrupalShell.guardarScrollSidebar === "function") {
            global.NewsCmsDrupalShell.guardarScrollSidebar(true);
        }

        mostrarCarga();

        try {
            const respuesta = await fetch(
                `../php/admin_vista.php?vista=${encodeURIComponent(vistaDestino)}`,
                {
                    method: "GET",
                    credentials: "same-origin",
                    cache: "no-store",
                    signal,
                    headers: {
                        "X-Requested-With": "XMLHttpRequest",
                        "Accept": "application/json"
                    }
                }
            );

            let datos = null;
            try {
                datos = await respuesta.json();
            } catch {
                datos = null;
            }

            if (respuesta.status === 401 || (datos && datos.autenticado === false)) {
                window.location.href = (datos && datos.redirigir) || "../acceso.html";
                return;
            }

            if (respuesta.status === 403) {
                ocultarCarga();
                if (vistaDestino !== "index.html") {
                    navegar("index.html", { pushState: true });
                }
                return;
            }

            if (!respuesta.ok || !datos || !datos.success) {
                window.location.href = uDestino.href;
                return;
            }

            // Limpiar recursos del módulo saliente (p. ej. TinyMCE en editar_noticia.html)
            const moduloAnterior = vistaActual ? global.NewsCmsAdminModulos[vistaActual] : null;
            if (moduloAnterior && typeof moduloAnterior.cleanup === "function") {
                try {
                    moduloAnterior.cleanup();
                } catch {
                    // Ignorar errores de limpieza
                }
            }

            const main = document.querySelector(".area-principal > main");
            if (!main) {
                window.location.href = uDestino.href;
                return;
            }

            // Actualizar URL antes de inicializar el módulo para que lea query params (?id=, ?modulo=)
            if (opciones.pushState !== false) {
                window.history.pushState({ vista: vistaDestino, url: uDestino.href }, "", uDestino.href);
            }

            main.className = datos.main_class || "contenido-admin drupal-contenido";
            main.innerHTML = datos.html || "";
            document.title = datos.titulo || document.title;
            vistaActual = vistaDestino;

            // Cargar scripts específicos del módulo solo si no fueron cargados antes
            const listaScripts = Array.isArray(datos.scripts) ? datos.scripts : [];
            for (const src of listaScripts) {
                await cargarScriptSiFalta(src);
            }

            const moduloNuevo = global.NewsCmsAdminModulos[vistaDestino];
            if (moduloNuevo && typeof moduloNuevo.init === "function") {
                await moduloNuevo.init();
            }

            cerrarDrawerMovilSiAbierto();

            if (uDestino.hash) {
                const targetHash = document.getElementById(uDestino.hash.slice(1));
                if (targetHash) {
                    targetHash.scrollIntoView({ behavior: "auto", block: "start" });
                } else {
                    window.scrollTo(0, 0);
                }
            } else {
                window.scrollTo(0, 0);
            }
        } catch (err) {
            if (err && err.name === "AbortError") {
                return;
            }
            window.location.href = uDestino.href;
        } finally {
            ocultarCarga();
        }
    }

    function vincularEventosRouter() {
        registrarScriptsIniciales();

        try {
            window.history.replaceState(
                { vista: vistaActual, url: window.location.href },
                "",
                window.location.href
            );
        } catch {
            // Ignorar si replaceState no está permitido
        }

        document.addEventListener("click", (ev) => {
            if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) {
                return;
            }
            const enlace = ev.target && ev.target.closest ? ev.target.closest("a[href]") : null;
            if (!enlace) {
                return;
            }
            if (
                enlace.hasAttribute("download")
                || enlace.hasAttribute("data-no-pjax")
                || (enlace.target && enlace.target !== "" && enlace.target !== "_self")
            ) {
                return;
            }

            const href = enlace.getAttribute("href") || "";
            if (!href || href.startsWith("#") || href.startsWith("mailto:") || href.startsWith("tel:") || href.startsWith("javascript:")) {
                return;
            }

            const vistaDestino = obtenerVistaDesdeUrl(enlace.href);
            if (!vistaDestino) {
                return;
            }

            ev.preventDefault();
            navegar(enlace.href, { pushState: true });
        });

        window.addEventListener("popstate", () => {
            const vistaPop = obtenerVistaDesdeUrl(window.location.href);
            if (vistaPop) {
                navegar(window.location.href, { pushState: false, forzar: true });
            }
        });
    }

    vincularEventosRouter();

    global.NewsCmsAdminRouter = {
        navegar,
        obtenerVistaActual: () => vistaActual,
        esVistaDinamica: (url) => Boolean(obtenerVistaDesdeUrl(url))
    };
})(window);
