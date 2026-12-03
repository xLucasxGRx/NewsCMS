/**
 * NewsCMS — Navegación pública unificada con categorías dinámicas desde MariaDB (php/catalogos.php).
 * Mantiene coherencia visual en Portada, Todas las noticias, Categorías, Archivo y Detalle de noticia
 * respetando todos los temas activos y el menú móvil responsivo.
 */

(function iniciarNavegacionPublica() {
    function obtenerPaginaActual() {
        const ruta = window.location.pathname.toLowerCase();
        if (ruta.endsWith("/noticias.html")) return "noticias";
        if (ruta.endsWith("/noticia.html")) return "noticia";
        if (ruta.endsWith("/archivo.html")) return "archivo";
        return "index";
    }

    function obtenerCategoriaActivaUrl() {
        const params = new URLSearchParams(window.location.search);
        return (params.get("categoria") || "").trim().toLowerCase();
    }

    function propagarPreviewSiAplica(href) {
        const paramsActual = new URLSearchParams(window.location.search);
        const preview = (paramsActual.get("tema_preview") || "").trim();
        if (!preview || !/^[a-z][a-z0-9_]{1,50}$/.test(preview) || href.startsWith("#")) {
            return href;
        }
        try {
            const u = new URL(href, window.location.href);
            u.searchParams.set("tema_preview", preview);
            return u.pathname.split("/").pop() + u.search + u.hash;
        } catch {
            return href;
        }
    }

    function actualizarEstadoActivoMenu(lista) {
        if (!lista) return;
        const pagina = obtenerPaginaActual();
        const selectCat = document.getElementById("filtro-categoria-publica");
        const catActiva = pagina === "noticias"
            ? ((selectCat && selectCat.value ? selectCat.value : obtenerCategoriaActivaUrl()) || "").toLowerCase()
            : "";

        lista.querySelectorAll("a.enlace-nav").forEach((enlace) => {
            const tipo = enlace.dataset.navTipo || "";
            const slug = (enlace.dataset.catSlug || "").toLowerCase();
            let activo = false;

            if (tipo === "inicio" && pagina === "index") {
                activo = true;
            } else if (tipo === "categoria" && pagina === "noticias" && catActiva !== "" && slug === catActiva) {
                activo = true;
            } else if (tipo === "todas" && pagina === "noticias" && catActiva === "") {
                activo = true;
            } else if (tipo === "archivo" && pagina === "archivo") {
                activo = true;
            }

            enlace.classList.toggle("activo", activo);
            if (activo) {
                enlace.setAttribute("aria-current", "page");
            } else {
                enlace.removeAttribute("aria-current");
            }
        });
    }

    async function cargarMenuDinamico() {
        const nav = document.getElementById("menu-principal");
        const lista = nav ? nav.querySelector("ul.lista-navegacion") : null;
        if (!lista) return;

        const pagina = obtenerPaginaActual();

        try {
            const resp = await fetch("php/catalogos.php", { cache: "no-store" });
            if (!resp.ok) {
                actualizarEstadoActivoMenu(lista);
                return;
            }
            const datos = await resp.json();
            const categorias = Array.isArray(datos.categorias) ? datos.categorias : [];

            const frag = document.createDocumentFragment();

            // 1. Inicio
            const liInicio = document.createElement("li");
            const aInicio = document.createElement("a");
            aInicio.href = propagarPreviewSiAplica(pagina === "index" ? "#inicio" : "index.html");
            aInicio.className = "enlace-nav";
            aInicio.dataset.navTipo = "inicio";
            aInicio.dataset.seccion = "Inicio";
            aInicio.textContent = "Inicio";
            liInicio.appendChild(aInicio);
            frag.appendChild(liInicio);

            // 2. Categorías dinámicas desde BD
            categorias.forEach((cat) => {
                const li = document.createElement("li");
                const a = document.createElement("a");
                const slug = String(cat.identificador || "").trim();
                const nombre = String(cat.nombre || "").trim();
                if (!slug || !nombre) return;

                a.href = propagarPreviewSiAplica(`noticias.html?categoria=${encodeURIComponent(slug)}`);
                a.className = "enlace-nav";
                a.dataset.navTipo = "categoria";
                a.dataset.catSlug = slug;
                a.dataset.seccion = nombre;
                a.textContent = nombre;
                li.appendChild(a);
                frag.appendChild(li);
            });

            // 3. Todas las noticias
            const liTodas = document.createElement("li");
            const aTodas = document.createElement("a");
            aTodas.href = propagarPreviewSiAplica("noticias.html");
            aTodas.className = "enlace-nav";
            aTodas.dataset.navTipo = "todas";
            aTodas.textContent = "Todas las noticias";
            liTodas.appendChild(aTodas);
            frag.appendChild(liTodas);

            // 4. Archivo
            const liArchivo = document.createElement("li");
            const aArchivo = document.createElement("a");
            aArchivo.href = propagarPreviewSiAplica("archivo.html");
            aArchivo.className = "enlace-nav";
            aArchivo.dataset.navTipo = "archivo";
            aArchivo.textContent = "Archivo";
            liArchivo.appendChild(aArchivo);
            frag.appendChild(liArchivo);

            lista.textContent = "";
            lista.appendChild(frag);
            actualizarEstadoActivoMenu(lista);
        } catch {
            actualizarEstadoActivoMenu(lista);
        }
    }

    function vincularControlesCabecera() {
        const pagina = obtenerPaginaActual();

        // Menú móvil en páginas secundarias (index.html ya lo vincula en js/app.js)
        if (pagina !== "index") {
            const botonMenu = document.getElementById("boton-menu");
            const menu = document.getElementById("menu-principal");
            if (botonMenu && menu && botonMenu.dataset.navPublicaBound !== "1") {
                botonMenu.dataset.navPublicaBound = "1";
                botonMenu.addEventListener("click", () => {
                    const abierto = menu.classList.toggle("abierto");
                    botonMenu.setAttribute("aria-expanded", abierto ? "true" : "false");
                });
            }
        }

        // Buscador global en noticia.html y archivo.html
        if (pagina === "noticia" || pagina === "archivo") {
            const formBusq = document.getElementById("formulario-busqueda");
            const campoBusq = document.getElementById("campo-busqueda");
            if (formBusq && campoBusq && formBusq.dataset.navPublicaBound !== "1") {
                formBusq.dataset.navPublicaBound = "1";
                formBusq.addEventListener("submit", (e) => {
                    e.preventDefault();
                    const q = campoBusq.value.trim();
                    const destino = q ? `noticias.html?q=${encodeURIComponent(q)}` : "noticias.html";
                    window.location.href = propagarPreviewSiAplica(destino);
                });
            }
        }

        // Sincronizar resaltado del menú cuando cambia el selector de categoría en noticias.html
        const selectCat = document.getElementById("filtro-categoria-publica");
        if (selectCat) {
            selectCat.addEventListener("change", () => {
                const nav = document.getElementById("menu-principal");
                const lista = nav ? nav.querySelector("ul.lista-navegacion") : null;
                actualizarEstadoActivoMenu(lista);
            });
        }
    }

    document.addEventListener("DOMContentLoaded", () => {
        vincularControlesCabecera();
        cargarMenuDinamico();
    });
})();
