/**
 * Complemento Gestor de Publicidad 2.0 (portal público)
 * Muestra hasta 3 anuncios vigentes en #zona-portada-inferior con encuadre configurable,
 * CTA personalizado y registro anónimo de impresiones y clics.
 */

function esEnlacePublicidadSeguro(url) {
    if (typeof url !== "string" || !url.trim()) {
        return false;
    }
    try {
        const parsed = new URL(url.trim(), window.location.origin);
        return (parsed.protocol === "http:" || parsed.protocol === "https:") && parsed.hostname !== "";
    } catch {
        return false;
    }
}

async function obtenerPublicidadPublica() {
    try {
        return await fetch("php/publicidad.php?modo=publico");
    } catch {
        return await fetch("php/complementos.php?canal=patrocinios&modo=publico");
    }
}

function enviarEventoPublicidad(accion, idAnuncio) {
    const id = Number(idAnuncio || 0);
    if (id <= 0) {
        return;
    }

    const params = new URLSearchParams();
    params.set("accion", accion);
    params.set("id", String(id));

    if (accion === "registrar_clic" && typeof navigator.sendBeacon === "function") {
        try {
            const enviado = navigator.sendBeacon("php/publicidad.php", params);
            if (enviado) {
                return;
            }
        } catch {
            // Continuar con fetch keepalive
        }
    }

    fetch("php/publicidad.php", {
        method: "POST",
        body: params,
        credentials: "same-origin",
        keepalive: true
    }).catch(() => {
        params.set("canal", "patrocinios");
        fetch("php/complementos.php?canal=patrocinios", {
            method: "POST",
            body: params,
            credentials: "same-origin",
            keepalive: true
        }).catch(() => {});
    });
}

function registrarImpresionUnicaSesion(idAnuncio) {
    const id = Number(idAnuncio || 0);
    if (id <= 0) {
        return;
    }
    const clave = `newscms_pub_imp_${id}`;
    try {
        if (window.sessionStorage && window.sessionStorage.getItem(clave) === "1") {
            return;
        }
        if (window.sessionStorage) {
            window.sessionStorage.setItem(clave, "1");
        }
    } catch {
        // Si sessionStorage no está disponible, el servidor igual deduplica por sesión PHP.
    }
    enviarEventoPublicidad("registrar_impresion", id);
}

function observarImpresionesAnuncios(tarjetas) {
    if (!Array.isArray(tarjetas) || tarjetas.length === 0) {
        return;
    }

    if (typeof window.IntersectionObserver !== "function") {
        tarjetas.forEach(({ id }) => registrarImpresionUnicaSesion(id));
        return;
    }

    const observador = new IntersectionObserver(
        (entradas) => {
            entradas.forEach((entrada) => {
                if (entrada.isIntersecting && entrada.intersectionRatio >= 0.4) {
                    const id = Number(entrada.target.dataset.anuncioId || 0);
                    registrarImpresionUnicaSesion(id);
                    observador.unobserve(entrada.target);
                }
            });
        },
        { threshold: [0.4] }
    );

    tarjetas.forEach(({ elemento }) => observador.observe(elemento));
}

function asignarImagenPublicaConRespaldo(img, rutaImagen, idAnuncio, onFalloTotal) {
    const urlRespaldo = `php/complementos.php?canal=patrocinios&modo=imagen&id=${encodeURIComponent(idAnuncio)}`;
    let intentoRespaldo = false;

    img.onerror = () => {
        if (!intentoRespaldo) {
            intentoRespaldo = true;
            img.src = urlRespaldo;
            return;
        }
        img.onerror = null;
        if (typeof onFalloTotal === "function") {
            onFalloTotal();
        }
    };

    img.src = rutaImagen;
}

function crearIconoEnlaceExterno() {
    const ns = "http://www.w3.org/2000/svg";
    const svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("fill", "none");
    svg.setAttribute("stroke", "currentColor");
    svg.setAttribute("stroke-width", "2");
    svg.setAttribute("stroke-linecap", "round");
    svg.setAttribute("stroke-linejoin", "round");
    svg.setAttribute("class", "publicidad-cta-icono");
    svg.setAttribute("aria-hidden", "true");

    const box = document.createElementNS(ns, "path");
    box.setAttribute("d", "M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6");

    const arrow1 = document.createElementNS(ns, "polyline");
    arrow1.setAttribute("points", "15 3 21 3 21 9");

    const arrow2 = document.createElementNS(ns, "line");
    arrow2.setAttribute("x1", "10");
    arrow2.setAttribute("y1", "14");
    arrow2.setAttribute("x2", "21");
    arrow2.setAttribute("y2", "3");

    svg.appendChild(box);
    svg.appendChild(arrow1);
    svg.appendChild(arrow2);
    return svg;
}

function resolverTextoCta(anuncio) {
    const personalizado = typeof anuncio.texto_boton === "string" ? anuncio.texto_boton.trim() : "";
    if (personalizado !== "") {
        return personalizado;
    }
    return "Visitar sitio";
}

export async function iniciar(contenedor) {
    const zona = contenedor || document.getElementById("zona-portada-inferior");
    if (!zona) {
        return;
    }

    if (zona.querySelector(".publicidad-bloque")) {
        return;
    }

    try {
        const respuesta = await obtenerPublicidadPublica();
        if (!respuesta.ok) {
            return;
        }

        const datos = await respuesta.json();
        if (!datos.ok || !Array.isArray(datos.anuncios) || datos.anuncios.length === 0) {
            return;
        }

        const listaAnuncios = datos.anuncios.slice(0, 3);

        const bloque = document.createElement("section");
        bloque.className = "publicidad-bloque publicidad-showcase";
        bloque.setAttribute("aria-label", "Publicidad");

        const cabecera = document.createElement("div");
        cabecera.className = "publicidad-cabecera";

        const etiqueta = document.createElement("span");
        etiqueta.className = "publicidad-etiqueta";
        etiqueta.textContent = "Publicidad";

        cabecera.appendChild(etiqueta);
        bloque.appendChild(cabecera);

        const rejilla = document.createElement("div");
        rejilla.className = "publicidad-rejilla";

        const tarjetasParaObservar = [];

        listaAnuncios.forEach((anuncio) => {
            const idAnuncio = Number(anuncio.id || 0);
            const tituloTexto = typeof anuncio.titulo === "string" ? anuncio.titulo.trim() : "";
            const descTexto = typeof anuncio.descripcion === "string" ? anuncio.descripcion.trim() : "";
            const altTexto = typeof anuncio.texto_alt === "string" ? anuncio.texto_alt.trim() : "";
            const rutaImagen = typeof anuncio.imagen === "string" ? anuncio.imagen.trim() : "";
            const encuadre = ["cover", "contain", "center"].includes(anuncio.encuadre)
                ? anuncio.encuadre
                : "cover";
            const tieneEnlace = esEnlacePublicidadSeguro(anuncio.enlace);

            const tarjeta = document.createElement("article");
            tarjeta.className = "publicidad-tarjeta";
            tarjeta.dataset.anuncioId = String(idAnuncio);

            if (rutaImagen !== "") {
                const marco = document.createElement("div");
                marco.className = `publicidad-marco-imagen publicidad-marco--${encuadre}`;

                const imagen = document.createElement("img");
                imagen.className = "publicidad-imagen";
                imagen.alt = altTexto !== ""
                    ? altTexto
                    : (tituloTexto !== "" ? `Anuncio de ${tituloTexto}` : "Anuncio publicitario");
                imagen.loading = "lazy";
                asignarImagenPublicaConRespaldo(imagen, rutaImagen, idAnuncio, () => {
                    marco.remove();
                    tarjeta.classList.add("publicidad-tarjeta--textual");
                });

                marco.appendChild(imagen);
                tarjeta.appendChild(marco);
            } else {
                tarjeta.classList.add("publicidad-tarjeta--textual");
            }

            const cuerpo = document.createElement("div");
            cuerpo.className = "publicidad-cuerpo";

            const info = document.createElement("div");
            info.className = "publicidad-info";

            const titulo = document.createElement("h3");
            titulo.className = "publicidad-titulo";
            titulo.textContent = tituloTexto;
            info.appendChild(titulo);

            if (descTexto !== "") {
                const desc = document.createElement("p");
                desc.className = "publicidad-desc";
                desc.textContent = descTexto;
                info.appendChild(desc);
            }

            cuerpo.appendChild(info);

            if (tieneEnlace) {
                const cta = document.createElement("a");
                cta.className = "publicidad-cta-btn";
                cta.href = anuncio.enlace.trim();
                cta.target = "_blank";
                cta.rel = "noopener noreferrer";
                cta.addEventListener("click", () => {
                    enviarEventoPublicidad("registrar_clic", idAnuncio);
                });

                const lbl = document.createElement("span");
                lbl.textContent = resolverTextoCta(anuncio);
                cta.appendChild(lbl);
                cta.appendChild(crearIconoEnlaceExterno());

                cuerpo.appendChild(cta);
            }

            tarjeta.appendChild(cuerpo);
            rejilla.appendChild(tarjeta);
            tarjetasParaObservar.push({ id: idAnuncio, elemento: tarjeta });
        });

        bloque.appendChild(rejilla);
        zona.appendChild(bloque);

        observarImpresionesAnuncios(tarjetasParaObservar);
    } catch {
        // Silencioso en portada pública si el servicio no responde.
    }
}
