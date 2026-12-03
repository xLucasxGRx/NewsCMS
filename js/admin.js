/**
 * NewsCMS - Script del panel administrativo (Dashboard estilo Drupal)
 * Verifica la sesión en el servidor, carga estadísticas reales, noticias recientes,
 * pendientes de revisión y accesos rápidos autorizados.
 */

let csrfTokenActual = "";

document.addEventListener("DOMContentLoaded", () => {
    iniciarPanel();
});

/**
 * Comprueba la sesión en php/comprobar_sesion.php antes de mostrar el panel.
 */
async function iniciarPanel() {
    try {
        const respuesta = await fetch("../php/comprobar_sesion.php", {
            credentials: "same-origin"
        });

        if (!respuesta.ok) {
            window.location.href = "../acceso.html";
            return;
        }

        const datos = await respuesta.json();
        if (!datos.autenticado || !datos.usuario) {
            window.location.href = "../acceso.html";
            return;
        }

        csrfTokenActual = datos.csrf_token || "";
        const permisos = datos.permisos || {};
        const modulosPermitidos = datos.modulos_permitidos || ["Dashboard"];

        mostrarDatosUsuario(datos.usuario);

        if (window.NewsCmsDrupalShell) {
            window.NewsCmsDrupalShell.aplicarShellPagina({
                modulosPermitidos,
                permisos,
                activoClave: "dashboard",
                rutaMiga: [
                    { texto: "Administración", href: "index.html" },
                    { texto: "Panel de control" }
                ],
                obtenerCsrf: () => csrfTokenActual
            });
        } else {
            renderizarModulos(modulosPermitidos);
            inicializarSidebarMovil();
            inicializarCierreSesion();
        }

        renderizarTareasPrincipales(modulosPermitidos, permisos);

        if (datos.permisos && !permisos.crear_noticias) {
            document.querySelectorAll('a[href="editar_noticia.html"]').forEach((enlace) => {
                enlace.hidden = true;
            });
        }

        const moduloUrl = new URLSearchParams(window.location.search).get("modulo");
        if (moduloUrl === "Configuración") {
            window.location.href = "configuracion.html";
            return;
        }
        if (moduloUrl && moduloUrl !== "Dashboard") {
            const botonDestino = document.querySelector(`.boton-modulo[data-modulo="${CSS.escape(moduloUrl)}"]`);
            if (botonDestino) {
                seleccionarModulo(moduloUrl, botonDestino);
            }
        }

        const contenedor = document.getElementById("contenedor-admin");
        if (contenedor) {
            contenedor.hidden = false;
        }

        const promesas = [];

        if (!datos.permisos || permisos.ver_dashboard) {
            promesas.push(cargarEstadisticas());
        } else {
            const bloqueStats = document.getElementById("bloque-estadisticas") || document.querySelector(".rejilla-estadisticas");
            if (bloqueStats) {
                bloqueStats.hidden = true;
            }
        }

        if (!datos.permisos || permisos.consultar_noticias_propias || permisos.consultar_noticias_ajenas) {
            promesas.push(cargarTablaDashboard());
        } else {
            const panelTabla = document.querySelector(".panel-noticias-dashboard");
            if (panelTabla) {
                panelTabla.hidden = true;
            }
        }

        if (permisos.consultar_revision) {
            const panelPendientes = document.getElementById("panel-pendientes-dashboard");
            if (panelPendientes) {
                panelPendientes.hidden = false;
            }
            promesas.push(cargarPendientesDashboard());
        }

        await Promise.all(promesas);
    } catch {
        window.location.href = "../acceso.html";
    }
}

/**
 * Muestra el nombre y rol del usuario autenticado usando textContent.
 */
function mostrarDatosUsuario(usuario) {
    const elNombre = document.getElementById("nombre-usuario");
    const elRol = document.getElementById("rol-usuario");
    const elRolSidebar = document.getElementById("rol-sidebar");

    if (elNombre) {
        elNombre.textContent = usuario.nombre || "";
    }
    if (elRol) {
        elRol.textContent = usuario.rol || "";
    }
    if (elRolSidebar) {
        elRolSidebar.textContent = usuario.rol || "";
    }
}

/**
 * Renderiza el panel de Tareas principales usando únicamente rutas reales autorizadas.
 */
function renderizarTareasPrincipales(modulosPermitidos, permisos) {
    const lista = document.getElementById("lista-tareas-principales");
    if (!lista) {
        return;
    }

    const modulos = new Set(modulosPermitidos);
    const tareas = [
        {
            visible: Boolean(permisos.crear_noticias),
            icono: "content",
            titulo: "Crear nueva noticia",
            descripcion: "Redacta un artículo con TinyMCE, portada, categorías y etiquetas.",
            href: "editar_noticia.html"
        },
        {
            visible: Boolean(permisos.consultar_revision),
            icono: "content",
            titulo: "Revisar propuestas pendientes",
            descripcion: "Aprueba borradores y propuestas de actualización editorial.",
            href: "revision.html"
        },
        {
            visible: modulos.has("Categorías"),
            icono: "structure",
            titulo: "Administrar categorías",
            descripcion: "Organiza las secciones temáticas del portal de noticias.",
            href: "categorias.html"
        },
        {
            visible: modulos.has("Etiquetas"),
            icono: "structure",
            titulo: "Administrar etiquetas",
            descripcion: "Gestiona etiquetas normalizadas y evita duplicados.",
            href: "etiquetas.html"
        },
        {
            visible: modulos.has("Complementos"),
            icono: "extend",
            titulo: "Gestionar complementos",
            descripcion: "Última hora, Redes sociales, Comentarios, Nube de etiquetas, Boletín y Publicidad.",
            href: "complementos.html"
        },
        {
            visible: modulos.has("Temas"),
            icono: "appearance",
            titulo: "Gestionar temas visuales",
            descripcion: "Cambia entre Newspaper, Digital Magazine, Tech Blog y Sports News.",
            href: "temas.html"
        },
        {
            visible: modulos.has("Configuración"),
            icono: "configuration",
            titulo: "Configuración y permisos",
            descripcion: "Ajusta identidad del portal y matriz de permisos por rol.",
            href: "configuracion.html"
        },
        {
            visible: true,
            icono: "rss",
            titulo: "Ver canal RSS automático",
            descripcion: "Abre la sindicación XML pública de noticias publicadas.",
            href: "../php/rss.php",
            externo: true
        }
    ];

    lista.textContent = "";
    tareas.filter((t) => t.visible).forEach((tarea) => {
        const li = document.createElement("li");
        const a = document.createElement("a");
        a.href = tarea.href;
        a.className = "drupal-action-item";
        if (tarea.externo) {
            a.target = "_blank";
            a.rel = "noopener noreferrer";
        }

        const spanIco = document.createElement("span");
        spanIco.className = "drupal-action-item-icono";
        if (window.NewsCmsDrupalShell) {
            spanIco.appendChild(window.NewsCmsDrupalShell.crearIconoSvg(tarea.icono));
        }

        const spanTxt = document.createElement("span");
        spanTxt.className = "drupal-action-item-texto";

        const titulo = document.createElement("span");
        titulo.className = "drupal-action-item-titulo";
        titulo.textContent = tarea.titulo;

        const desc = document.createElement("span");
        desc.className = "drupal-action-item-desc";
        desc.textContent = tarea.descripcion;

        spanTxt.appendChild(titulo);
        spanTxt.appendChild(desc);
        a.appendChild(spanIco);
        a.appendChild(spanTxt);
        li.appendChild(a);
        lista.appendChild(li);
    });
}

/**
 * Fallback en caso de no cargarse NewsCmsDrupalShell.
 */
function renderizarModulos(modulosPermitidos) {
    const lista = document.getElementById("lista-modulos");
    if (!lista) {
        return;
    }

    lista.textContent = "";

    modulosPermitidos.forEach((modulo, indice) => {
        const li = document.createElement("li");
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = indice === 0 ? "boton-modulo activo" : "boton-modulo";
        boton.setAttribute("data-modulo", modulo);
        boton.textContent = modulo;

        boton.addEventListener("click", () => {
            const mapa = {
                "Noticias": "noticias.html",
                "Categorías": "categorias.html",
                "Etiquetas": "etiquetas.html",
                "Revisión editorial": "revision.html",
                "Usuarios": "usuarios.html",
                "Complementos": "complementos.html",
                "Temas": "temas.html",
                "Configuración": "configuracion.html"
            };
            if (mapa[modulo]) {
                window.location.href = mapa[modulo];
                return;
            }
            seleccionarModulo(modulo, boton);
        });

        li.appendChild(boton);
        lista.appendChild(li);
    });
}

/**
 * Cambia entre el Dashboard y módulos pendientes autorizados.
 */
function seleccionarModulo(modulo, botonActivo) {
    const botones = document.querySelectorAll(".boton-modulo");
    const tituloModulo = document.getElementById("titulo-modulo");
    const vistaDashboard = document.getElementById("vista-dashboard");
    const vistaModuloVacio = document.getElementById("vista-modulo-vacio");
    const nombreModuloDetalle = document.getElementById("nombre-modulo-detalle");
    const descripcionModuloDetalle = document.getElementById("descripcion-modulo-detalle");

    botones.forEach((item) => item.classList.remove("activo"));
    botonActivo.classList.add("activo");

    if (tituloModulo) {
        tituloModulo.textContent = modulo;
    }

    if (modulo === "Dashboard") {
        vistaDashboard.classList.remove("oculto");
        vistaModuloVacio.classList.add("oculto");
    } else {
        vistaDashboard.classList.add("oculto");
        vistaModuloVacio.classList.remove("oculto");
        if (nombreModuloDetalle) {
            nombreModuloDetalle.textContent = modulo;
        }
        if (descripcionModuloDetalle) {
            descripcionModuloDetalle.textContent = "Módulo pendiente de desarrollo en próximas fases.";
        }
    }
}

/**
 * Obtiene las estadísticas reales desde php/estadisticas.php mediante fetch().
 */
async function cargarEstadisticas() {
    try {
        const respuesta = await fetch("../php/estadisticas.php", {
            credentials: "same-origin"
        });

        if (respuesta.status === 401) {
            window.location.href = "../acceso.html";
            return;
        }

        if (!respuesta.ok) {
            return;
        }

        const datos = await respuesta.json();
        if (!datos.ok) {
            return;
        }

        const total = Number(datos.total_noticias ?? 0);
        const publicadas = Number(datos.noticias_publicadas ?? 0);
        const pendientes = Number(datos.noticias_pendientes ?? 0);
        const usuarios = Number(datos.total_usuarios ?? 0);

        document.getElementById("stat-total-noticias").textContent = String(total);
        document.getElementById("stat-noticias-publicadas").textContent = String(publicadas);
        document.getElementById("stat-noticias-pendientes").textContent = String(pendientes);
        document.getElementById("stat-total-usuarios").textContent = String(usuarios);

        const etiquetaTabla = document.getElementById("etiqueta-tabla");
        if (etiquetaTabla) {
            etiquetaTabla.textContent = total === 0 ? "Sin registros" : `${total} noticias`;
        }
    } catch {
        // Mantener valores en 0 si no se pudo consultar el servidor
    }
}

/**
 * Carga las noticias recientes en la tabla del Dashboard desde MySQL.
 */
async function cargarTablaDashboard() {
    const cuerpo = document.getElementById("cuerpo-tabla-dashboard");
    if (!cuerpo) {
        return;
    }

    try {
        const respuesta = await fetch("../php/noticias.php?modo=admin_lista", {
            credentials: "same-origin"
        });
        if (!respuesta.ok) {
            return;
        }

        const datos = await respuesta.json();
        const noticias = (datos.noticias || []).slice(0, 5);
        if (noticias.length === 0) {
            cuerpo.textContent = "";
            const tr = document.createElement("tr");
            const td = document.createElement("td");
            td.colSpan = 6;
            td.className = "fila-vacia";
            td.textContent = "Aún no existen noticias registradas en el sistema.";
            tr.appendChild(td);
            cuerpo.appendChild(tr);
            return;
        }

        const etiquetasEstado = {
            borrador: "Borrador",
            pendiente_revision: "Pendiente de revisión",
            cambios_solicitados: "Cambios solicitados",
            publicada: "Publicada",
            archivada: "Archivada"
        };

        cuerpo.textContent = "";
        noticias.forEach((n) => {
            const tr = document.createElement("tr");

            const tdTitulo = document.createElement("td");
            tdTitulo.className = "celda-titulo-dash";
            tdTitulo.setAttribute("data-etiqueta", "Título");
            const spanTitulo = document.createElement("span");
            spanTitulo.className = "titulo-noticia-dash";
            spanTitulo.textContent = n.titulo;
            tdTitulo.appendChild(spanTitulo);

            const tdCategoria = document.createElement("td");
            tdCategoria.setAttribute("data-etiqueta", "Categoría");
            const chipCat = document.createElement("span");
            chipCat.className = "chip-categoria-dash";
            chipCat.textContent = n.categoria;
            tdCategoria.appendChild(chipCat);

            const tdAutor = document.createElement("td");
            tdAutor.className = "celda-autor-dash";
            tdAutor.setAttribute("data-etiqueta", "Autor");
            tdAutor.textContent = n.autor;

            const tdEstado = document.createElement("td");
            tdEstado.className = "celda-estado-dash";
            tdEstado.setAttribute("data-etiqueta", "Estado");
            const badge = document.createElement("span");
            badge.className = `estado-badge estado-${n.estado}`;
            badge.textContent = etiquetasEstado[n.estado] || n.estado;
            tdEstado.appendChild(badge);

            const tdFecha = document.createElement("td");
            tdFecha.className = "celda-fecha-dash";
            tdFecha.setAttribute("data-etiqueta", "Fecha");
            const fechaBase = n.fecha_publicacion || n.fecha_creacion || "";
            tdFecha.textContent = fechaBase ? fechaBase.slice(0, 10) : "-";

            const tdAcciones = document.createElement("td");
            tdAcciones.className = "celda-acciones celda-acciones-dash";
            tdAcciones.setAttribute("data-etiqueta", "Acciones");
            if (n.puede_editar) {
                const aEdit = document.createElement("a");
                aEdit.href = `editar_noticia.html?id=${encodeURIComponent(n.id)}`;
                aEdit.className = "enlace-accion";
                aEdit.textContent = "Editar";
                tdAcciones.appendChild(aEdit);
            }
            const aVer = document.createElement("a");
            aVer.href = `../noticia.html?id=${encodeURIComponent(n.id)}`;
            aVer.className = "enlace-accion enlace-ver";
            aVer.textContent = "Ver";
            tdAcciones.appendChild(aVer);

            tr.appendChild(tdTitulo);
            tr.appendChild(tdCategoria);
            tr.appendChild(tdAutor);
            tr.appendChild(tdEstado);
            tr.appendChild(tdFecha);
            tr.appendChild(tdAcciones);
            cuerpo.appendChild(tr);
        });
    } catch {
        // Mantener mensaje por defecto si falla la consulta
    }
}

/**
 * Carga la lista real de noticias y actualizaciones pendientes de revisión.
 */
async function cargarPendientesDashboard() {
    const lista = document.getElementById("lista-pendientes-dashboard");
    const badge = document.getElementById("contador-pendientes-badge");
    if (!lista) {
        return;
    }

    try {
        const respuesta = await fetch("../php/revision.php?accion=pendientes", {
            credentials: "same-origin"
        });
        if (!respuesta.ok) {
            return;
        }

        const datos = await respuesta.json();
        const items = Array.isArray(datos.noticias) ? datos.noticias : [];
        const total = Number(datos.total ?? items.length);

        if (badge) {
            badge.textContent = total === 1 ? "1 pendiente" : `${total} pendientes`;
        }

        lista.textContent = "";
        if (items.length === 0) {
            const li = document.createElement("li");
            li.className = "drupal-estado-vacio";
            li.textContent = "No hay noticias ni propuestas pendientes de revisión en este momento.";
            lista.appendChild(li);
            return;
        }

        items.slice(0, 5).forEach((item) => {
            const li = document.createElement("li");
            li.className = "drupal-pendientes-item";

            const info = document.createElement("div");
            info.className = "drupal-pendientes-info";

            const titulo = document.createElement("span");
            titulo.className = "drupal-pendientes-titulo";
            titulo.textContent = item.titulo || "Sin título";

            const tipoTexto = item.tipo_revision === "actualizacion" ? "Propuesta de actualización" : "Noticia nueva";
            const meta = document.createElement("span");
            meta.className = "drupal-pendientes-meta";
            meta.textContent = `${tipoTexto} · ${item.categoria || "Sin categoría"} · ${item.autor || ""}`;

            info.appendChild(titulo);
            info.appendChild(meta);

            const enlace = document.createElement("a");
            enlace.href = "revision.html";
            enlace.className = "enlace-accion";
            enlace.textContent = "Revisar";

            li.appendChild(info);
            li.appendChild(enlace);
            lista.appendChild(li);
        });
    } catch {
        lista.textContent = "";
        const li = document.createElement("li");
        li.className = "drupal-estado-vacio";
        li.textContent = "No se pudo consultar la bandeja de revisión.";
        lista.appendChild(li);
    }
}

function inicializarSidebarMovil() {
    const botonSidebar = document.getElementById("boton-sidebar");
    const barraLateral = document.getElementById("barra-lateral");
    if (!botonSidebar || !barraLateral) {
        return;
    }
    botonSidebar.addEventListener("click", () => {
        const abierta = barraLateral.classList.toggle("abierta");
        botonSidebar.setAttribute("aria-expanded", abierta ? "true" : "false");
    });
}

function inicializarCierreSesion() {
    const botonSalir = document.getElementById("boton-salir");
    if (!botonSalir) {
        return;
    }
    botonSalir.addEventListener("click", async () => {
        const datosFormulario = new FormData();
        datosFormulario.append("csrf_token", csrfTokenActual);
        try {
            const respuesta = await fetch("../php/cerrar_sesion.php", {
                method: "POST",
                body: datosFormulario,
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
