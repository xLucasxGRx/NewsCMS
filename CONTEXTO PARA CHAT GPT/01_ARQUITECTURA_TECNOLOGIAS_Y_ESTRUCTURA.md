# 01 — Arquitectura, Tecnologías y Estructura de NewsCMS

## 1. Stack tecnológico y dependencias

| Capa | Tecnología real | Detalle en el proyecto |
|---|---|---|
| Servidor Web | Apache 2.4 (XAMPP) | Reglas en `.htaccess`, `admin/.htaccess`, `config/.htaccess`, `plugins/.htaccess`, `temas/.htaccess`, `uploads/.htaccess`, `vendor/phpmailer/.htaccess`. |
| Backend | PHP 8.x nativo (sin framework) | 24 scripts en `php/` + 2 núcleos compartidos en `config/conexion.php` y `config/seguridad.php`. |
| Base de datos | MariaDB / MySQL (InnoDB, `utf8mb4_unicode_ci`) | Base `newscms_db`, 17 tablas definidas en `sql/newscms.sql`, acceso exclusivo mediante **PDO** con sentencias preparadas (`ATTR_EMULATE_PREPARES => false`). |
| Frontend | HTML5, CSS3 y JavaScript ES6+ nativo | Sin React, Vue, Angular, Bootstrap ni jQuery. Uso de `Fetch API`, `FormData`, `History API`, `MutationObserver`, `DOMParser` y ES Modules (`type="module"` en `js/cargador_complementos.js`). |
| Editor enriquecido | TinyMCE 8 Community (local) | Instalado en `vendor/tinymce/` con paquete de idioma español `langs/es.js` y licencia `gpl`. |
| Correo SMTP | PHPMailer 7.x (local) | Instalado en `vendor/phpmailer/`, consumido exclusivamente por `php/servicio_correo.php`. |

---

## 2. Arquitectura general y comunicación entre capas

NewsCMS sigue una arquitectura **cliente ligero desacoplado sobre API JSON PHP (MVC pragmático sin framework)**:

1. **Páginas HTML estáticas como vistas base:** tanto el portal público (`*.html` en raíz) como el panel administrativo (`admin/*.html`) entregan esqueletos HTML limpios.
2. **Controladores JavaScript por módulo (`js/`):** al cargar la vista (o al recibir el fragmento PJAX), el controlador JS consulta el estado de sesión (`php/comprobar_sesion.php`) y consume endpoints JSON en `php/*.php` mediante `fetch()` + `credentials: "same-origin"`.
3. **Endpoints PHP especializados (`php/`):** cada archivo en `php/` actúa como controlador REST-like (diferenciando `GET` con `?modo=` / `?accion=` y `POST` con `accion` + `csrf_token`), aplica validaciones RBAC/CSRF en servidor y ejecuta consultas PDO preparadas sobre MariaDB.
4. **Renderizado DOM seguro:** la mayoría de controladores construyen nodos con `document.createElement()` y `textContent`, evitando inyección HTML en datos dinámicos (excepto el cuerpo HTML previamente sanitizado en servidor de noticias TinyMCE y fragmentos HTML de plantillas internas en `php/admin_vista.php`).

---

## 3. Estructura de directorios y responsabilidad real

```text
C:\xampp\htdocs\NewsCMS\
├── admin/                  # 16 vistas HTML administrativas + .htaccess (Cache-Control: no-store)
├── config/                 # Conexión PDO, núcleo de seguridad/RBAC y ejemplos/config OAuth (protegido con .htaccess)
├── css/                    # estilos.css (público), admin.css (módulos admin), drupal_admin.css (shell Drupal)
├── img/                    # Recursos gráficos estáticos locales del portal
├── js/                     # 26 controladores JS (público + admin + shell + router PJAX)
│   └── temas/              # 4 motores estructurales JS por tema (newspaper, digital_magazine, tech_blog, sports_news)
├── paquetes/               # 10 carpetas y ZIP de respaldo/distribución de los 6 plugins y 4 temas base
├── paquetes_demo/          # 2 paquetes ZIP de demostración NO instalados (Aviso-institucional.zip, Tema-institucional.zip)
├── php/                    # 24 endpoints y servicios backend PHP
├── plugins/                # 6 plugins activos/instalados (cada uno con plugin.json, principal.js, estilos.css) + .htaccess
├── sql/                    # newscms.sql (DDL completo) + 2 migraciones incrementales
├── temas/                  # 4 temas instalados (cada uno con tema.json y tema.css) + .htaccess restrictivo
├── uploads/                # Archivos subidos por usuarios: portadas/ y publicidad/ (protegido contra ejecución PHP)
├── vendor/                 # Dependencias locales de terceros: tinymce/ y phpmailer/
├── index.html              # Portada pública
├── noticias.html           # Listado público (categoría, etiqueta, búsqueda)
├── noticia.html            # Detalle individual de noticia
├── archivo.html            # Archivo histórico público
├── acceso.html             # Login editorial interno
├── baja_newsletter.html    # Confirmación de baja de boletín
├── .htaccess               # DirectoryIndex index.html
└── .gitignore              # Exclusión de credenciales locales y archivos temporales
```

---

## 4. Funcionamiento interno del Panel Administrativo

### 4.1 Shell único (`js/admin_drupal_shell.js` + `css/drupal_admin.css`)
- Ningún archivo de `admin/*.html` duplica el HTML del sidebar ni de la cabecera: todos contienen únicamente los contenedores vacíos `<aside id="barra-lateral">` y `<header id="cabecera-global-admin">`.
- `asegurarEsqueletoGlobal()` construye una sola vez el sidebar (marca, rol, `<nav id="menu-lateral-admin">`, pie) y la cabecera global (`#boton-sidebar`, breadcrumbs, `Ver portal ↗`, ficha usuario/rol, `#boton-salir`).
- `aplicarShellPagina()` actualiza in-place las clases `.activo`, expande submenús y actualiza breadcrumbs **sin destruir ni reconstruir el DOM** del sidebar ni de la cabecera.
- **Persistencia de scroll y submenús:** guarda `scrollTop` de `#menu-lateral-admin` en `sessionStorage` (`newscms_admin_sidebar_scroll`) y los grupos expandidos (`newscms_admin_sidebar_grupos`), restaurándolos tras hacerse visible `#contenedor-admin` mediante `MutationObserver` + doble `requestAnimationFrame`.

### 4.2 Navegación dinámica sin recarga (PJAX: `js/admin_router.js` + `php/admin_vista.php`)
1. Al hacer clic en un enlace interno hacia cualquiera de las 16 vistas de `admin/*.html`, `js/admin_router.js` intercepta el evento y hace `fetch("../php/admin_vista.php?vista=...")` con `X-Requested-With: XMLHttpRequest`.
2. `php/admin_vista.php` verifica sesión (`401`) y permisos RBAC (`403`), valida el nombre de vista contra una lista blanca de las 16 pantallas y devuelve JSON con `{ success, vista, titulo, main_class, html, scripts }`.
3. `js/admin_router.js` ejecuta `cleanup()` del módulo saliente (p. ej. `limpiarEditorNoticia()` destruye TinyMCE con `tinymce.remove()`), sustituye únicamente `<main>`, actualiza la URL con `history.pushState()`, carga scripts faltantes bajo demanda sin duplicarlos e invoca `window.NewsCmsAdminModulos[vista].init()`.
4. `window.addEventListener("popstate")` soporta **Atrás / Adelante** sin recargar el documento, mientras que las URL directas y `F5` sirven la página HTML completa con `Cache-Control: no-store` (`admin/.htaccess`).

---

## 5. Funcionamiento del Sistema de Plugins

- **Registro y control:** tabla `complementos` gestionada por `php/complementos.php` (`modo=activos` para público, `modo=admin_lista` para admin, `modo=config_publica` para configuraciones genéricas de plugins ZIP, y `POST` con acciones `instalar`, `activar`, `desactivar`, `guardar_config`, `eliminar`).
- **Carga en el portal público (`js/cargador_complementos.js`):**
  1. Consulta `php/complementos.php?modo=activos`.
  2. Por cada plugin activo, valida formato de `identificador`, `archivo_js` y `zona` con expresiones regulares.
  3. Busca el contenedor `[data-zona="<zona>"]` (`portada_superior`, `portada_inferior` o `detalle_noticia`).
  4. Inyecta `plugins/<id>/<archivo_css>` si existe e importa dinámicamente `../plugins/<id>/<archivo_js>` como módulo ES, invocando `modulo.iniciar(contenedorZona)`.
- **Seguridad en instalación/eliminación ZIP:** `php/complementos.php` valida tamaño (≤ 5 MB, ≤ 30 archivos, ≤ 10 MB descomprimido), extensiones permitidas (bloquea `.php` y ejecutables), manifiesto `plugin.json` y protege los 6 plugins base con `es_predeterminado = 1`. `plugins/.htaccess` bloquea la ejecución de scripts PHP dentro de `plugins/`.

---

## 6. Funcionamiento del Sistema de Temas Visuales

- **Separación de seguridad y estructura:**
  - Los archivos CSS y manifiestos viven en `temas/<identificador>/tema.css` y `tema.json`. `temas/.htaccess` bloquea estrictamente `.php`, `.js`, `.html` y ejecutables dentro de `temas/` para proteger el servidor ante ZIPs subidos.
  - Los 4 temas predeterminados (`newspaper`, `digital_magazine`, `tech_blog`, `sports_news`) cuentan además con plantillas estructurales propias en `js/temas/<identificador>.js` que transforman el DOM del portal público con datos reales (masthead y opinión en Newspaper, hero full-bleed y galería en Digital Magazine, barra de etiquetas + tiempo de lectura + TOC en Tech Blog, ticker/hero deportivo y agenda en Sports News).
- **Carga pública (`js/cargador_temas.js` + `php/temas.php`):**
  - Consulta `php/temas.php?modo=activo` (o `?modo=preview&tema=<slug>` si la URL lleva `?tema_preview=`).
  - Aplica `data-tema-activo` y clase `tema-<slug>` al documento, inyecta `<link id="tema-activo-css">` y carga `<script id="tema-activo-plantilla">` si existe `js/temas/<slug>.js`.
- **Instalación y eliminación ZIP:** `php/temas.php` valida `tema.json`, analiza el CSS con `cssEsSeguro()` (prohíbe `@import`, URLs `http/https` remotas y `expression()`), registra con `es_predeterminado = 0` y protege los 4 temas base (`es_predeterminado = 1`) y el tema activo contra eliminación.

---

## 7. Navegación Pública Unificada

`js/nav_publica.js` se incluye en `index.html`, `noticias.html`, `noticia.html` y `archivo.html`. Consulta `php/catalogos.php` para poblar dinámicamente `<nav id="menu-principal"><ul class="lista-navegacion">` con **Inicio**, todas las **categorías reales de BD**, **Todas las noticias** y **Archivo**, resaltando la ruta/categoría activa y vinculando el menú móvil `#boton-menu` y el buscador de cabecera.
