/**
 * Complemento: Ticker de Última Hora v1.1.0
 * Cintillo periodístico en tiempo real alimentado exclusivamente por noticias
 * publicadas marcadas como última hora (php/noticias.php?modo=publico).
 */

const INTERVALO_ACTUALIZACION_MS = 45000;

function crearIconoRayoSvg() {
    const ns = "http://www.w3.org/2000/svg";
    const svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.setAttribute("width", "16");
    svg.setAttribute("height", "16");
    svg.setAttribute("fill", "currentColor");
    svg.setAttribute("aria-hidden", "true");
    svg.classList.add("tuh-icono-rayo");

    const path = document.createElementNS(ns, "path");
    path.setAttribute("d", "M13 2 4.5 13.5h6L9.5 22 19.5 10.5h-6L13 2z");
    svg.appendChild(path);
    return svg;
}

function normalizarTitulares(lista) {
    if (!Array.isArray(lista)) {
        return [];
    }
    const vistos = new Set();
    const limpios = [];

    for (const item of lista) {
        if (!item || item.id === undefined || item.id === null) {
            continue;
        }
        const idNum = Number(item.id);
        const titulo = String(item.titulo || "").trim();
        if (!Number.isFinite(idNum) || idNum <= 0 || titulo === "") {
            continue;
        }
        // Defensa adicional: excluir cualquier registro que no figure como publicado si viene el campo estado
        if (item.estado && String(item.estado).toLowerCase() !== "publicada") {
            continue;
        }
        if (vistos.has(idNum)) {
            continue;
        }
        vistos.add(idNum);
        limpios.push({ id: idNum, titulo });
    }

    return limpios;
}

function generarFirmaTitulares(titulares) {
    return titulares.map((t) => `${t.id}:${t.titulo}`).join("|");
}

async function obtenerTitularesUltimaHora() {
    try {
        const respuesta = await fetch("php/noticias.php?modo=publico", {
            cache: "no-store"
        });
        if (!respuesta.ok) {
            return null;
        }
        const datos = await respuesta.json();
        if (!datos || !datos.ok) {
            return null;
        }
        return normalizarTitulares(datos.ultimas_hora || []);
    } catch {
        return null;
    }
}

export async function iniciar(contenedor) {
    if (!contenedor) {
        return;
    }

    // Evitar inicializar duplicadamente si el cargador se invoca más de una vez
    const previo = contenedor.querySelector(".tuh-barra");
    if (previo) {
        previo.remove();
    }

    const barra = document.createElement("section");
    barra.className = "tuh-barra ticker-ultima-hora";
    barra.setAttribute("aria-label", "Noticias de última hora");
    barra.hidden = true;

    const interior = document.createElement("div");
    interior.className = "contenedor tuh-interior";

    const cintillo = document.createElement("div");
    cintillo.className = "tuh-cintillo";

    const etiqueta = document.createElement("div");
    etiqueta.className = "tuh-etiqueta";
    etiqueta.appendChild(crearIconoRayoSvg());

    const textoEtiqueta = document.createElement("span");
    textoEtiqueta.className = "tuh-etiqueta-texto";
    textoEtiqueta.textContent = "ÚLTIMA HORA";
    etiqueta.appendChild(textoEtiqueta);

    const pista = document.createElement("div");
    pista.className = "tuh-pista";
    pista.setAttribute("aria-live", "polite");

    const carril = document.createElement("div");
    carril.className = "tuh-carril";
    pista.appendChild(carril);

    const contador = document.createElement("span");
    contador.className = "tuh-contador";
    contador.setAttribute("aria-label", "Cantidad de noticias de última hora");

    cintillo.appendChild(etiqueta);
    cintillo.appendChild(pista);
    cintillo.appendChild(contador);
    interior.appendChild(cintillo);
    barra.appendChild(interior);
    contenedor.appendChild(barra);

    let ultimaFirma = "";
    let grupoPrincipalRef = null;
    let grupoCopiaRef = null;

    const ajustarVelocidad = () => {
        if (barra.hidden || !grupoPrincipalRef || !grupoCopiaRef) {
            return;
        }
        const anchoPista = pista.clientWidth;
        if (anchoPista <= 0) {
            return;
        }
        grupoPrincipalRef.style.minWidth = `${anchoPista}px`;
        grupoCopiaRef.style.minWidth = `${anchoPista}px`;

        const distancia = Math.max(grupoPrincipalRef.scrollWidth, anchoPista);
        const duracionSegundos = Math.max(18, Math.min(54, Math.round(distancia / 58)));
        carril.style.setProperty("--tuh-duracion", `${duracionSegundos}s`);
    };

    const crearGrupo = (titulares, esCopia) => {
        const grupo = document.createElement("div");
        grupo.className = esCopia ? "tuh-grupo tuh-copia" : "tuh-grupo";
        if (esCopia) {
            grupo.setAttribute("aria-hidden", "true");
        }

        titulares.forEach((n) => {
            const enlace = document.createElement("a");
            enlace.href = `noticia.html?id=${encodeURIComponent(n.id)}`;
            enlace.className = "tuh-enlace";
            enlace.textContent = n.titulo;
            if (esCopia) {
                enlace.tabIndex = -1;
            }
            grupo.appendChild(enlace);

            const sep = document.createElement("span");
            sep.className = "tuh-separador";
            sep.setAttribute("aria-hidden", "true");
            sep.textContent = "•";
            grupo.appendChild(sep);
        });

        return grupo;
    };

    const renderizar = (titulares) => {
        const cintilloBasico = document.querySelector(".franja-ultima-hora");

        if (!titulares || titulares.length === 0) {
            ultimaFirma = "";
            barra.hidden = true;
            carril.textContent = "";
            grupoPrincipalRef = null;
            grupoCopiaRef = null;
            if (cintilloBasico) {
                cintilloBasico.hidden = true;
            }
            return;
        }

        const firma = generarFirmaTitulares(titulares);
        if (firma === ultimaFirma && !barra.hidden) {
            return;
        }
        ultimaFirma = firma;

        if (cintilloBasico) {
            cintilloBasico.hidden = true;
        }

        carril.textContent = "";
        grupoPrincipalRef = crearGrupo(titulares, false);
        grupoCopiaRef = crearGrupo(titulares, true);
        carril.appendChild(grupoPrincipalRef);
        carril.appendChild(grupoCopiaRef);

        contador.textContent = titulares.length === 1 ? "1 noticia" : `${titulares.length} noticias`;
        barra.hidden = false;

        requestAnimationFrame(ajustarVelocidad);
    };

    const titularesIniciales = await obtenerTitularesUltimaHora();
    if (titularesIniciales !== null) {
        renderizar(titularesIniciales);
    }

    window.addEventListener("resize", ajustarVelocidad, { passive: true });

    // Actualización periódica silenciosa sin recargar la página
    const temporizador = window.setInterval(async () => {
        if (!document.body.contains(barra)) {
            window.clearInterval(temporizador);
            return;
        }
        const actualizados = await obtenerTitularesUltimaHora();
        if (actualizados !== null) {
            renderizar(actualizados);
        }
    }, INTERVALO_ACTUALIZACION_MS);
}
