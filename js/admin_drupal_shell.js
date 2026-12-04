/**
 * NewsCMS — Layout Administrativo Global Único Estilo Drupal (100% en español)
 * Única fuente de verdad para el sidebar lateral, la cabecera global, breadcrumbs,
 * menú móvil responsivo y cierre de sesión CSRF en las 16 páginas de admin/.
 */

(function (global) {
    const SVG_NS = "http://www.w3.org/2000/svg";
    const CLAVE_SCROLL_SIDEBAR = "newscms_admin_sidebar_scroll";
    const CLAVE_GRUPOS_SIDEBAR = "newscms_admin_sidebar_grupos";
    let scrollSidebarRestaurado = false;
    let observadorContenedorSidebar = null;
    let ultimoEstadoOpcionesShell = null;
    let complementosActivosCache = null;

    // Registro centralizado de submenús administrativos que pertenecen a complementos opcionales
    const SUBMENUS_COMPLEMENTOS = [
        { identificador: "feed_redes_sociales", texto: "Redes sociales", href: "redes_sociales.html" },
        { identificador: "comentarios_sociales", texto: "Comentarios sociales", href: "comentarios.html" },
        { identificador: "newsletter", texto: "Boletín informativo", href: "newsletter.html" },
        { identificador: "gestor_publicidad", texto: "Gestor de publicidad", href: "publicidad.html" }
    ];

    function obtenerHijosExtend(complementosActivos) {
        const setActivos = new Set(Array.isArray(complementosActivos) ? complementosActivos : []);
        const hijos = [{ texto: "Complementos instalados", href: "complementos.html" }];
        SUBMENUS_COMPLEMENTOS.forEach((sub) => {
            if (setActivos.has(sub.identificador)) {
                hijos.push({ texto: sub.texto, href: sub.href });
            }
        });
        return hijos;
    }

    async function sincronizarComplementosSidebar(forzarConsulta) {
        if (!forzarConsulta && Array.isArray(complementosActivosCache)) {
            return complementosActivosCache;
        }
        try {
            const resp = await fetch("../php/complementos.php?modo=activos", {
                credentials: "same-origin",
                cache: "no-store"
            });
            if (!resp.ok) {
                return Array.isArray(complementosActivosCache) ? complementosActivosCache : [];
            }
            const datos = await resp.json();
            const lista = Array.isArray(datos?.complementos) ? datos.complementos : [];
            complementosActivosCache = lista
                .map((c) => String(c?.identificador || "").trim())
                .filter(Boolean);
            if (ultimoEstadoOpcionesShell) {
                renderizarNavegacionDrupal({
                    ...ultimoEstadoOpcionesShell,
                    complementosActivos: complementosActivosCache
                });
            }
            return complementosActivosCache;
        } catch {
            return Array.isArray(complementosActivosCache) ? complementosActivosCache : [];
        }
    }

    const ICONOS = {
        dashboard: [
            ["rect", { x: "3", y: "3", width: "7", height: "7", rx: "1" }],
            ["rect", { x: "14", y: "3", width: "7", height: "7", rx: "1" }],
            ["rect", { x: "14", y: "14", width: "7", height: "7", rx: "1" }],
            ["rect", { x: "3", y: "14", width: "7", height: "7", rx: "1" }]
        ],
        content: [
            ["path", { d: "M4 5a2 2 0 0 1 2-2h9l5 5v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5z" }],
            ["path", { d: "M14 3v5h5" }],
            ["path", { d: "M8 13h8" }],
            ["path", { d: "M8 17h5" }]
        ],
        revision: [
            ["path", { d: "M9 11l3 3L22 4" }],
            ["path", { d: "M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" }]
        ],
        categorias: [
            ["path", { d: "M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z" }]
        ],
        etiquetas: [
            ["path", { d: "M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z" }],
            ["circle", { cx: "7", cy: "7", r: "1.5" }]
        ],
        structure: [
            ["path", { d: "M4 7h16" }],
            ["path", { d: "M4 12h10" }],
            ["path", { d: "M4 17h7" }],
            ["circle", { cx: "18", cy: "15", r: "3" }]
        ],
        appearance: [
            ["path", { d: "M12 3a9 9 0 0 0 0 18h1.5a2.5 2.5 0 0 0 0-5H12a2 2 0 0 1 0-4h4a5 5 0 0 0 0-9h-4Z" }],
            ["circle", { cx: "7.5", cy: "10.5", r: "1" }],
            ["circle", { cx: "10.5", cy: "7.5", r: "1" }]
        ],
        extend: [
            ["path", { d: "M14 4a2 2 0 1 1 4 0v2h2a1 1 0 0 1 1 1v4h-2a2 2 0 1 0 0 4h2v4a1 1 0 0 1-1 1h-4v-2a2 2 0 1 0-4 0v2H8a1 1 0 0 1-1-1v-4H5a2 2 0 1 1 0-4h2V7a1 1 0 0 1 1-1h6V4Z" }]
        ],
        configuration: [
            ["circle", { cx: "12", cy: "12", r: "3" }],
            ["path", { d: "M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.08a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.08a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z" }]
        ],
        people: [
            ["path", { d: "M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" }],
            ["circle", { cx: "9", cy: "7", r: "4" }],
            ["path", { d: "M22 21v-2a4 4 0 0 0-3-3.87" }],
            ["path", { d: "M16 3.13a4 4 0 0 1 0 7.75" }]
        ],
        rss: [
            ["path", { d: "M4 11a9 9 0 0 1 9 9" }],
            ["path", { d: "M4 4a16 16 0 0 1 16 16" }],
            ["circle", { cx: "5", cy: "19", r: "1.5" }]
        ]
    };

    function crearIconoSvg(nombre) {
        const svg = document.createElementNS(SVG_NS, "svg");
        svg.setAttribute("viewBox", "0 0 24 24");
        svg.setAttribute("width", "18");
        svg.setAttribute("height", "18");
        svg.setAttribute("fill", "none");
        svg.setAttribute("stroke", "currentColor");
        svg.setAttribute("stroke-width", "1.9");
        svg.setAttribute("stroke-linecap", "round");
        svg.setAttribute("stroke-linejoin", "round");
        svg.setAttribute("aria-hidden", "true");

        const figuras = ICONOS[nombre] || ICONOS.dashboard;
        figuras.forEach(([tag, attrs]) => {
            const nodo = document.createElementNS(SVG_NS, tag);
            Object.entries(attrs).forEach(([k, v]) => nodo.setAttribute(k, v));
            svg.appendChild(nodo);
        });
        return svg;
    }

    /**
     * Construye de forma única el esqueleto del sidebar y de la cabecera global
     * para evitar duplicar HTML en cada archivo de admin/*.html.
     */
    function asegurarEsqueletoGlobal() {
        const barra = document.getElementById("barra-lateral");
        if (barra && !barra.dataset.drupalMounted) {
            barra.dataset.drupalMounted = "1";
            barra.className = "barra-lateral drupal-sidebar";
            barra.setAttribute("aria-label", "Navegación administrativa");
            barra.textContent = "";

            const marca = document.createElement("div");
            marca.className = "marca-admin drupal-marca";

            const identidad = document.createElement("a");
            identidad.href = "index.html";
            identidad.className = "drupal-marca-identidad";

            const isotipo = document.createElement("span");
            isotipo.className = "drupal-marca-isotipo";
            isotipo.setAttribute("aria-hidden", "true");
            const svgGota = document.createElementNS(SVG_NS, "svg");
            svgGota.setAttribute("viewBox", "0 0 24 24");
            svgGota.setAttribute("width", "18");
            svgGota.setAttribute("height", "18");
            svgGota.setAttribute("fill", "none");
            svgGota.setAttribute("stroke", "currentColor");
            svgGota.setAttribute("stroke-width", "2");
            svgGota.setAttribute("stroke-linecap", "round");
            svgGota.setAttribute("stroke-linejoin", "round");
            const pathGota = document.createElementNS(SVG_NS, "path");
            pathGota.setAttribute("d", "M12 2.7C8.6 7 6 10.1 6 13.7a6 6 0 1 0 12 0C18 10.1 15.4 7 12 2.7Z");
            svgGota.appendChild(pathGota);
            isotipo.appendChild(svgGota);

            const textos = document.createElement("span");
            textos.className = "drupal-marca-textos";
            const logo = document.createElement("span");
            logo.className = "logo-admin";
            logo.appendChild(document.createTextNode("News"));
            const spanCms = document.createElement("span");
            spanCms.textContent = "CMS";
            logo.appendChild(spanCms);
            const sub = document.createElement("span");
            sub.className = "drupal-marca-sub";
            sub.textContent = "Administración";
            textos.appendChild(logo);
            textos.appendChild(sub);

            identidad.appendChild(isotipo);
            identidad.appendChild(textos);

            const rolSidebar = document.createElement("span");
            rolSidebar.id = "rol-sidebar";
            rolSidebar.className = "rol-usuario";

            marca.appendChild(identidad);
            marca.appendChild(rolSidebar);

            const nav = document.createElement("nav");
            nav.id = "menu-lateral-admin";
            nav.className = "menu-lateral drupal-menu";
            nav.setAttribute("aria-label", "Módulos disponibles");
            const ul = document.createElement("ul");
            ul.id = "lista-modulos";
            ul.className = "lista-modulos drupal-nav-lista";
            nav.appendChild(ul);

            const pie = document.createElement("div");
            pie.className = "pie-sidebar drupal-pie-sidebar";
            const volver = document.createElement("a");
            volver.href = "../index.html";
            volver.className = "enlace-volver drupal-pie-enlace";
            volver.textContent = "← Volver al portal público";
            const rss = document.createElement("a");
            rss.href = "../php/rss.php";
            rss.target = "_blank";
            rss.rel = "noopener noreferrer";
            rss.className = "drupal-pie-enlace";
            rss.textContent = "Canal RSS automático ↗";
            pie.appendChild(volver);
            pie.appendChild(rss);

            barra.appendChild(marca);
            barra.appendChild(nav);
            barra.appendChild(pie);
        }

        const cabecera = document.getElementById("cabecera-global-admin") || document.querySelector("header.cabecera-admin");
        if (cabecera && !cabecera.dataset.drupalMounted) {
            cabecera.dataset.drupalMounted = "1";
            cabecera.id = "cabecera-global-admin";
            cabecera.className = "cabecera-admin drupal-topbar";
            cabecera.textContent = "";

            const izq = document.createElement("div");
            izq.className = "cabecera-izquierda drupal-topbar-izq";

            const btnSidebar = document.createElement("button");
            btnSidebar.type = "button";
            btnSidebar.id = "boton-sidebar";
            btnSidebar.className = "boton-sidebar";
            btnSidebar.setAttribute("aria-expanded", "false");
            btnSidebar.setAttribute("aria-controls", "barra-lateral");
            btnSidebar.setAttribute("aria-label", "Mostrar u ocultar menú lateral");
            btnSidebar.textContent = "☰";

            const navBread = document.createElement("nav");
            navBread.className = "drupal-breadcrumbs";
            navBread.setAttribute("aria-label", "Ruta de navegación");
            const ol = document.createElement("ol");
            ol.id = "drupal-breadcrumbs-lista";
            navBread.appendChild(ol);

            izq.appendChild(btnSidebar);
            izq.appendChild(navBread);

            const der = document.createElement("div");
            der.className = "cabecera-derecha drupal-topbar-der";

            const verPortal = document.createElement("a");
            verPortal.href = "../index.html";
            verPortal.className = "drupal-enlace-portal";
            verPortal.textContent = "Ver portal ↗";

            const ficha = document.createElement("div");
            ficha.className = "ficha-usuario-cabecera";
            const nombreEl = document.createElement("span");
            nombreEl.id = "nombre-usuario";
            nombreEl.className = "perfil-previa";
            const rolEl = document.createElement("span");
            rolEl.id = "rol-usuario";
            rolEl.className = "rol-usuario";
            ficha.appendChild(nombreEl);
            ficha.appendChild(rolEl);

            const btnSalir = document.createElement("button");
            btnSalir.type = "button";
            btnSalir.id = "boton-salir";
            btnSalir.className = "boton-salir";
            btnSalir.textContent = "Cerrar sesión";

            der.appendChild(verPortal);
            der.appendChild(ficha);
            der.appendChild(btnSalir);

            cabecera.appendChild(izq);
            cabecera.appendChild(der);
        }
    }

    function obtenerContenedorScrollSidebar() {
        return document.getElementById("menu-lateral-admin")
            || document.querySelector("#barra-lateral .menu-lateral.drupal-menu");
    }

    function leerScrollSidebarGuardado() {
        try {
            const raw = sessionStorage.getItem(CLAVE_SCROLL_SIDEBAR);
            if (raw === null) return null;
            const num = Number(raw);
            return Number.isFinite(num) && num >= 0 ? num : null;
        } catch {
            return null;
        }
    }

    function guardarScrollSidebar(forzar) {
        const nav = obtenerContenedorScrollSidebar();
        const contenedor = document.getElementById("contenedor-admin");
        if (!nav || (contenedor && contenedor.hidden)) {
            return;
        }
        if (!forzar && !scrollSidebarRestaurado) {
            return;
        }
        try {
            sessionStorage.setItem(CLAVE_SCROLL_SIDEBAR, String(Math.round(nav.scrollTop)));
        } catch {
            // Ignorar si sessionStorage no está disponible
        }
    }

    function leerGruposExpandidosSidebar() {
        try {
            const raw = sessionStorage.getItem(CLAVE_GRUPOS_SIDEBAR);
            const arr = raw ? JSON.parse(raw) : [];
            return new Set(Array.isArray(arr) ? arr.filter((x) => typeof x === "string") : []);
        } catch {
            return new Set();
        }
    }

    function guardarGruposExpandidosSidebar(gruposSet) {
        try {
            sessionStorage.setItem(CLAVE_GRUPOS_SIDEBAR, JSON.stringify(Array.from(gruposSet)));
        } catch {
            // Ignorar si sessionStorage no está disponible
        }
    }

    function vincularPersistenciaScrollSidebar() {
        const nav = obtenerContenedorScrollSidebar();
        const barra = document.getElementById("barra-lateral");
        if (!nav || nav.dataset.scrollPersistBound === "1") {
            return;
        }
        nav.dataset.scrollPersistBound = "1";

        nav.addEventListener("scroll", () => {
            guardarScrollSidebar(false);
        }, { passive: true });

        if (barra) {
            barra.addEventListener("click", (ev) => {
                const enlace = ev.target && ev.target.closest ? ev.target.closest("a[href]") : null;
                if (enlace) {
                    guardarScrollSidebar(true);
                }
            }, true);
        }

        window.addEventListener("pagehide", () => guardarScrollSidebar(false));
        window.addEventListener("beforeunload", () => guardarScrollSidebar(false));
    }

    function restaurarScrollSidebar() {
        const nav = obtenerContenedorScrollSidebar();
        if (!nav) {
            return;
        }

        const valorGuardado = leerScrollSidebarGuardado();
        const contenedor = document.getElementById("contenedor-admin");

        const aplicarPosicion = () => {
            if (valorGuardado !== null) {
                const aplicarAhora = () => {
                    const maxScroll = Math.max(0, nav.scrollHeight - nav.clientHeight);
                    nav.scrollTop = Math.min(valorGuardado, maxScroll);
                };
                aplicarAhora();
                requestAnimationFrame(() => {
                    aplicarAhora();
                    requestAnimationFrame(() => {
                        aplicarAhora();
                        scrollSidebarRestaurado = true;
                    });
                });
            } else {
                scrollSidebarRestaurado = true;
            }
        };

        if (observadorContenedorSidebar) {
            observadorContenedorSidebar.disconnect();
            observadorContenedorSidebar = null;
        }

        if (!contenedor || !contenedor.hidden) {
            aplicarPosicion();
            return;
        }

        observadorContenedorSidebar = new MutationObserver(() => {
            if (!contenedor.hidden) {
                if (observadorContenedorSidebar) {
                    observadorContenedorSidebar.disconnect();
                    observadorContenedorSidebar = null;
                }
                aplicarPosicion();
            }
        });
        observadorContenedorSidebar.observe(contenedor, {
            attributes: true,
            attributeFilter: ["hidden"]
        });
    }

    function urlAdminFresca(href) {
        if (!href || href.startsWith("..") || href.startsWith("http") || href.startsWith("#")) {
            return href;
        }
        const [rutaYQuery, hash] = href.split("#");
        const separador = rutaYQuery.includes("?") ? "&" : "?";
        const conParam = rutaYQuery.includes("ui=drupal") ? rutaYQuery : `${rutaYQuery}${separador}ui=drupal`;
        return hash ? `${conParam}#${hash}` : conParam;
    }

    function actualizarBreadcrumbs(rutaMiga) {
        const ol = document.getElementById("drupal-breadcrumbs-lista");
        if (!ol || !Array.isArray(rutaMiga) || rutaMiga.length === 0) {
            return;
        }
        ol.textContent = "";
        rutaMiga.forEach((paso, idx) => {
            const li = document.createElement("li");
            if (paso.href && idx < rutaMiga.length - 1) {
                const a = document.createElement("a");
                a.href = urlAdminFresca(paso.href);
                a.textContent = paso.texto;
                li.appendChild(a);
            } else {
                const span = document.createElement("span");
                span.setAttribute("aria-current", "page");
                span.textContent = paso.texto;
                li.appendChild(span);
            }
            ol.appendChild(li);
        });
    }

    /**
     * Renderiza el sidebar definitivo en español respetando permisos y módulos reales:
     * INICIO: Panel de control
     * GESTIÓN EDITORIAL: Contenido, Revisión editorial, Categorías, Etiquetas
     * SISTEMA Y SITIO: Apariencia, Extender, Configuración, Usuarios
     * SINDICACIÓN: Canal RSS
     */
    function renderizarNavegacionDrupal(opciones) {
        asegurarEsqueletoGlobal();

        const lista = document.getElementById("lista-modulos");
        if (!lista) {
            return;
        }

        const modulos = new Set(Array.isArray(opciones?.modulosPermitidos) ? opciones.modulosPermitidos : ["Dashboard"]);
        const permisos = opciones?.permisos || {};
        const activoClave = opciones?.activoClave || "dashboard";
        const subActivoHref = opciones?.subActivoHref || "";

        ultimoEstadoOpcionesShell = { ...(opciones || {}) };
        if (Array.isArray(opciones?.complementosActivos)) {
            complementosActivosCache = opciones.complementosActivos.slice();
        }
        const complementosActivos = Array.isArray(complementosActivosCache) ? complementosActivosCache : [];

        const puedeNoticias = modulos.has("Noticias");
        const puedeCrear = Boolean(permisos.crear_noticias);
        const puedeRevision = modulos.has("Revisión editorial");
        const puedeCategorias = modulos.has("Categorías");
        const puedeEtiquetas = modulos.has("Etiquetas");
        const puedeTemas = modulos.has("Temas");
        const puedeComplementos = modulos.has("Complementos");
        const puedeConfig = modulos.has("Configuración");
        const puedeUsuarios = modulos.has("Usuarios");

        const items = [
            {
                seccion: "Inicio",
                clave: "dashboard",
                titulo: "Panel de control",
                modulo: "Dashboard",
                icono: "dashboard",
                href: "index.html",
                visible: true,
                hijos: []
            },
            {
                seccion: "Gestión editorial",
                clave: "content",
                titulo: "Contenido",
                modulo: "Noticias",
                icono: "content",
                href: "noticias.html",
                visible: puedeNoticias,
                hijos: [
                    { texto: "Todas las noticias", href: "noticias.html" },
                    ...(puedeCrear ? [{ texto: "Crear noticia", href: "editar_noticia.html" }] : []),
                    { texto: "Archivo histórico", href: "archivo.html" }
                ]
            },
            {
                seccion: "Gestión editorial",
                clave: "revision",
                titulo: "Revisión editorial",
                modulo: "Revisión editorial",
                icono: "revision",
                href: "revision.html",
                visible: puedeRevision,
                hijos: []
            },
            {
                seccion: "Gestión editorial",
                clave: "categorias",
                titulo: "Categorías",
                modulo: "Categorías",
                icono: "categorias",
                href: "categorias.html",
                visible: puedeCategorias,
                hijos: []
            },
            {
                seccion: "Gestión editorial",
                clave: "etiquetas",
                titulo: "Etiquetas",
                modulo: "Etiquetas",
                icono: "etiquetas",
                href: "etiquetas.html",
                visible: puedeEtiquetas,
                hijos: []
            },
            {
                seccion: "Sistema y sitio",
                clave: "appearance",
                titulo: "Apariencia",
                modulo: "Temas",
                icono: "appearance",
                href: "temas.html",
                visible: puedeTemas,
                hijos: []
            },
            {
                seccion: "Sistema y sitio",
                clave: "extend",
                titulo: "Extender",
                modulo: "Complementos",
                icono: "extend",
                href: "complementos.html",
                visible: puedeComplementos,
                hijos: obtenerHijosExtend(complementosActivos)
            },
            {
                seccion: "Sistema y sitio",
                clave: "configuration",
                titulo: "Configuración",
                modulo: "Configuración",
                icono: "configuration",
                href: "configuracion.html",
                visible: puedeConfig,
                hijos: [
                    { texto: "Configuración general", href: "configuracion.html#seccion-portal" },
                    { texto: "Roles y permisos", href: "configuracion.html#seccion-roles-permisos" }
                ]
            },
            {
                seccion: "Sistema y sitio",
                clave: "people",
                titulo: "Usuarios",
                modulo: "Usuarios",
                icono: "people",
                href: "usuarios.html",
                visible: puedeUsuarios,
                hijos: []
            },
            {
                seccion: "Sindicación",
                clave: "rss",
                titulo: "Canal RSS",
                modulo: "RSS",
                icono: "rss",
                href: "rss.html",
                visible: true,
                hijos: []
            }
        ];

        const gruposExpandidos = leerGruposExpandidosSidebar();
        const itemActivoObj = items.find((it) => it.clave === activoClave);
        if (itemActivoObj && itemActivoObj.hijos.length > 0) {
            gruposExpandidos.add(activoClave);
            guardarGruposExpandidosSidebar(gruposExpandidos);
        }

        const firmaActual = items
            .filter((it) => it.visible)
            .map((it) => `${it.clave}:${it.hijos.map((h) => h.href).join(",")}`)
            .join("|");

        const crearSublista = (item) => {
            const subUl = document.createElement("ul");
            subUl.className = "drupal-sublista";
            item.hijos.forEach((hijo) => {
                const subLi = document.createElement("li");
                const subA = document.createElement("a");
                subA.href = urlAdminFresca(hijo.href);
                subA.dataset.subHref = hijo.href;
                const subActivo = item.clave === activoClave && hijo.href === subActivoHref;
                subA.className = subActivo ? "drupal-sublink activo" : "drupal-sublink";
                subA.textContent = hijo.texto;
                subLi.appendChild(subA);
                subUl.appendChild(subLi);
            });
            return subUl;
        };

        // Si el sidebar ya está montado con los mismos módulos, actualizar in-place sin reconstruir el DOM
        if (lista.dataset.firmaModulos === firmaActual && lista.children.length > 0) {
            items.forEach((item) => {
                if (!item.visible) {
                    return;
                }
                const li = lista.querySelector(`.drupal-nav-item[data-clave="${item.clave}"]`);
                if (!li) {
                    return;
                }
                const link = li.querySelector(":scope > .drupal-nav-link");
                if (link) {
                    link.classList.toggle("activo", item.clave === activoClave);
                }
                const debeEstarExpandido = item.hijos.length > 0
                    && (item.clave === activoClave || gruposExpandidos.has(item.clave));
                let subUl = li.querySelector(":scope > .drupal-sublista");
                if (debeEstarExpandido && !subUl) {
                    li.dataset.grupoExpandido = "1";
                    subUl = crearSublista(item);
                    li.appendChild(subUl);
                }
                if (subUl) {
                    subUl.querySelectorAll(".drupal-sublink").forEach((subA) => {
                        const subActivo = item.clave === activoClave && subA.dataset.subHref === subActivoHref;
                        subA.classList.toggle("activo", subActivo);
                    });
                }
            });
            vincularPersistenciaScrollSidebar();
            return;
        }

        lista.dataset.firmaModulos = firmaActual;
        lista.textContent = "";
        let seccionActual = "";

        items.forEach((item) => {
            if (!item.visible) {
                return;
            }

            if (item.seccion && item.seccion !== seccionActual) {
                seccionActual = item.seccion;
                const liSec = document.createElement("li");
                liSec.className = "drupal-nav-seccion";
                liSec.textContent = seccionActual;
                lista.appendChild(liSec);
            }

            const li = document.createElement("li");
            li.className = "drupal-nav-item";
            li.dataset.clave = item.clave;

            const a = document.createElement("a");
            a.href = urlAdminFresca(item.href);
            a.className = item.clave === activoClave
                ? "boton-modulo drupal-nav-link activo"
                : "boton-modulo drupal-nav-link";
            a.setAttribute("data-modulo", item.modulo);
            if (item.externo) {
                a.target = "_blank";
                a.rel = "noopener noreferrer";
            }

            const spanIco = document.createElement("span");
            spanIco.className = "drupal-nav-icono";
            spanIco.appendChild(crearIconoSvg(item.icono));

            const spanTxt = document.createElement("span");
            spanTxt.textContent = item.titulo;

            a.appendChild(spanIco);
            a.appendChild(spanTxt);
            li.appendChild(a);

            const estaExpandido = item.hijos.length > 0
                && (item.clave === activoClave || gruposExpandidos.has(item.clave));

            if (estaExpandido) {
                li.dataset.grupoExpandido = "1";
                li.appendChild(crearSublista(item));
            }

            lista.appendChild(li);
        });

        vincularPersistenciaScrollSidebar();
        restaurarScrollSidebar();
    }

    /**
     * Aplica de forma unificada el layout global Drupal en cualquier página de admin/*.html.
     */
    function aplicarShellPagina(opciones) {
        asegurarEsqueletoGlobal();
        renderizarNavegacionDrupal(opciones);
        if (!Array.isArray(opciones?.complementosActivos)) {
            sincronizarComplementosSidebar(true);
        }
        if (Array.isArray(opciones?.rutaMiga)) {
            actualizarBreadcrumbs(opciones.rutaMiga);
        }
        inicializarSidebarDrupal();
        if (typeof opciones?.obtenerCsrf === "function") {
            inicializarSalirDrupal(opciones.obtenerCsrf);
        }
    }

    function inicializarSidebarDrupal() {
        const boton = document.getElementById("boton-sidebar");
        const barra = document.getElementById("barra-lateral");
        if (!boton || !barra || boton.dataset.drupalSidebarBound === "1") {
            return;
        }
        boton.dataset.drupalSidebarBound = "1";

        let backdrop = document.getElementById("drupal-sidebar-backdrop");
        if (!backdrop) {
            backdrop = document.createElement("div");
            backdrop.id = "drupal-sidebar-backdrop";
            backdrop.className = "drupal-modal-backdrop";
            backdrop.hidden = true;
            document.body.appendChild(backdrop);
        }

        const cerrar = () => {
            barra.classList.remove("abierta");
            boton.setAttribute("aria-expanded", "false");
            backdrop.hidden = true;
        };

        boton.addEventListener("click", () => {
            const abierta = barra.classList.toggle("abierta");
            boton.setAttribute("aria-expanded", abierta ? "true" : "false");
            backdrop.hidden = !abierta;
        });

        backdrop.addEventListener("click", cerrar);
        document.addEventListener("keydown", (ev) => {
            if (ev.key === "Escape" && barra.classList.contains("abierta")) {
                cerrar();
            }
        });
    }

    function inicializarSalirDrupal(obtenerCsrf) {
        const botonSalir = document.getElementById("boton-salir");
        if (!botonSalir || botonSalir.dataset.drupalLogoutBound === "1") {
            return;
        }
        botonSalir.dataset.drupalLogoutBound = "1";

        botonSalir.addEventListener("click", async () => {
            const form = new FormData();
            form.append("csrf_token", typeof obtenerCsrf === "function" ? (obtenerCsrf() || "") : "");
            try {
                const respuesta = await fetch("../php/cerrar_sesion.php", {
                    method: "POST",
                    body: form,
                    credentials: "same-origin"
                });
                if (respuesta.ok) {
                    const datos = await respuesta.json();
                    window.location.href = datos.redirigir || "../acceso.html";
                    return;
                }
            } catch {
                // Redirigir al acceso en caso de fallo de red
            }
            window.location.href = "../acceso.html";
        });
    }

    // Montar esqueleto inmediatamente para que todos los IDs existan antes de los controladores de página
    asegurarEsqueletoGlobal();

    global.NewsCmsDrupalShell = {
        crearIconoSvg,
        asegurarEsqueletoGlobal,
        actualizarBreadcrumbs,
        renderizarNavegacionDrupal,
        aplicarShellPagina,
        inicializarSidebarDrupal,
        inicializarSalirDrupal,
        guardarScrollSidebar,
        obtenerContenedorScrollSidebar,
        sincronizarComplementosSidebar,
        obtenerHijosExtend
    };
})(window);
