# 00 — Visión General y Estado Actual de NewsCMS

> **Proyecto:** NewsCMS (Portal de noticias con gestión editorial y administración inspirada en Drupal)  
> **Ruta raíz:** `C:\xampp\htdocs\NewsCMS`  
> **URL local de referencia:** `http://localhost:8081/NewsCMS/`  
> **Fecha de auditoría:** 2026-12-03

---

## 1. Qué es NewsCMS y cuál es su propósito

**NewsCMS** es un sistema de gestión de contenidos (CMS) propio desarrollado sin frameworks de aplicación (PHP 8 nativo, MariaDB/MySQL, HTML5, CSS3 y JavaScript ES6+ puro), diseñado para operar un portal informativo de noticias con flujo editorial estructurado y un panel administrativo unificado inspirado en **Drupal CMS**.

### Problema que busca resolver
Centralizar el ciclo completo de producción periodística —redacción enriquecida, revisión editorial previa a publicación, control de roles y permisos, organización por categorías y etiquetas, publicación en portada, sindicación RSS y extensibilidad mediante plugins y temas en paquetes ZIP— sin depender de CMS de terceros ni de frameworks pesados.

---

## 2. Tipos de usuarios

1. **Visitantes / Lectores públicos (anónimos):** consultan portada, categorías, todas las noticias, detalle de artículos, archivo histórico, buscador y feed RSS 2.0 sin necesidad de registrarse. Opcionalmente pueden suscribirse al boletín por correo electrónico (`suscriptores_newsletter`).
2. **Lectores autenticados con Google (usuarios sociales):** mediante el plugin `comentarios_sociales` (OAuth 2.0 + PKCE con Google), pueden publicar comentarios en `noticia.html`, sujetos a moderación administrativa. No tienen acceso al panel administrativo.
3. **Personal interno editorial (`usuarios`):**
   - **Administrador (`administrador`):** control total del CMS (contenido, revisión editorial, catálogos, apariencia/temas, complementos/plugins, configuración general, matriz RBAC y cuentas de usuarios).
   - **Editor (`editor`):** gestión editorial completa por defecto (noticias propias y ajenas, revisión y aprobación, solicitud de correcciones, visibilidad destacada/última hora, retirar/restaurar publicaciones, categorías y etiquetas).
   - **Redactor (`redactor`):** creación y edición de noticias propias en `borrador` o `cambios_solicitados` y envío a revisión editorial. No puede publicar directamente ni gestionar módulos del sistema.

---

## 3. Características principales

- **Panel administrativo unificado estilo Drupal (`admin/`):** 16 pantallas compartiendo un único shell (`js/admin_drupal_shell.js` + `css/drupal_admin.css`), con barra lateral blanca fija, cabecera única de `57px`, breadcrumbs dinámicos, persistencia de scroll/submenús en `sessionStorage` y navegación dinámica sin recarga completa de documento (PJAX vía `js/admin_router.js` y `php/admin_vista.php`).
- **Flujo editorial completo con propuestas de actualización:** las noticias nuevas pasan por `borrador → pendiente_revision → publicada` (o `cambios_solicitados`), y las ediciones sobre noticias ya publicadas se gestionan en la tabla `actualizaciones_noticias` sin sobrescribir la versión vigente hasta su aprobación.
- **Editor WYSIWYG local:** TinyMCE 8 Community instalado en `vendor/tinymce/` en español, con sanitización HTML en servidor (`php/noticias.php`).
- **Matriz RBAC dinámica:** 13 permisos editables para `editor` y `redactor` + 7 permisos protegidos exclusivos de `administrador`, almacenados en `permisos_roles` y validados en cada endpoint PHP.
- **Sistema de 6 complementos (plugins) y 4 temas visuales predeterminados** más instalador/desinstalador seguro de paquetes ZIP personalizados con protección persistente (`es_predeterminado = 1`).
- **Navegación pública unificada (`js/nav_publica.js`):** categorías cargadas dinámicamente desde `php/catalogos.php` en todas las páginas públicas (`index.html`, `noticias.html`, `noticia.html`, `archivo.html`), con etiqueta unificada «Todas las noticias».

---

## 4. Organización funcional: Páginas públicas y Paneles administrativos

### 4.1 Páginas públicas (raíz del proyecto)
| Archivo | Propósito |
|---|---|
| `index.html` | Portada principal: Breaking News Ticker, Noticia Principal, Noticias Destacadas, Últimas Noticias, Explorar por Categorías y columna auxiliar de plugins. |
| `noticias.html` | Listado público filtrable por categoría (`?categoria=`), etiqueta (`?etiqueta=`) y búsqueda (`?q=`). |
| `noticia.html` | Detalle individual de una noticia (`?id=`), con imagen, cuerpo HTML, etiquetas y zona `detalle_noticia` (Comentarios sociales). |
| `archivo.html` | Hemeroteca / archivo cronológico filtrable por año, mes y categoría con paginación. |
| `acceso.html` | Formulario de inicio de sesión exclusivo para personal interno (con protección CSRF y bloqueo por intentos fallidos). |
| `baja_newsletter.html` | Página pública de confirmación de baja de suscripción al boletín mediante `token_baja`. |
| `php/rss.php` | Generador XML RSS 2.0 automático de las últimas 20 noticias publicadas. |
| `php/panel.php` | Puerta de entrada segura del enlace «Panel» en el footer: redirige a `admin/index.html` si hay sesión con permisos, a `acceso.html` si es anónimo, o a `index.html` si carece de permisos. |

### 4.2 Paneles de administración (`admin/` — 16 páginas)
- **Inicio:** `admin/index.html` (Panel de control / Dashboard).
- **Gestión editorial:** `admin/noticias.html` (Todas las noticias), `admin/editar_noticia.html` (Crear/Editar noticia con TinyMCE), `admin/archivo.html` (Archivo histórico), `admin/revision.html` (Centro de Revisión Editorial), `admin/categorias.html` (Categorías), `admin/etiquetas.html` (Etiquetas).
- **Sistema y sitio:** `admin/temas.html` (Apariencia), `admin/complementos.html` (Extender), `admin/redes_sociales.html`, `admin/comentarios.html`, `admin/newsletter.html`, `admin/publicidad.html`, `admin/configuracion.html` (Configuración general + Roles y permisos), `admin/usuarios.html` (Usuarios).
- **Sindicación:** `admin/rss.html` (Consola administrativa del Canal RSS).

---

## 5. Ciclo de vida extremo a extremo (de administración a portal público)

1. El usuario accede a `acceso.html` (o hace clic en **Panel** en el footer → `php/panel.php`).
2. `js/acceso.js` envía credenciales + `csrf_token` a `php/iniciar_sesion.php`, que verifica contraseña con `password_verify()`, regenera el ID de sesión (`session_regenerate_id(true)`) y redirige a `admin/index.html`.
3. Desde el menú lateral (`js/admin_drupal_shell.js`), el router PJAX (`js/admin_router.js`) carga `admin/editar_noticia.html` vía `php/admin_vista.php` sin recargar el documento.
4. El redactor o editor redacta la noticia en TinyMCE 8, sube la portada (`uploads/portadas/`), elige categoría/etiquetas y pulsa **Enviar a revisión** (`POST php/noticias.php` → estado `pendiente_revision`).
5. En `admin/revision.html`, un Editor o Administrador evalúa el artículo (`php/revision.php`) y pulsa **Aprobar y publicar** (o **Solicitar cambios** con observaciones registradas en `revisiones_editoriales`).
6. Al aprobarse, la noticia pasa a `estado = 'publicada'` con `fecha_publicacion = NOW()`.
7. De forma inmediata, `index.html`, `noticias.html`, `noticia.html`, `archivo.html` y `php/rss.php` consultan la base de datos y muestran la noticia bajo el tema visual activo (`js/cargador_temas.js` + `temas/<slug>/tema.css` + `js/temas/<slug>.js`) y los complementos activos (`js/cargador_complementos.js`).

---

## 6. Clasificación global del estado actual

### Funcionalidades terminadas (`IMPLEMENTADO`)
- Autenticación interna, cierre de sesión CSRF, bloqueo temporal (60 s tras 5 intentos) y validación de cuenta activa.
- Panel administrativo unificado Drupal (16 vistas), persistencia de scroll/submenús del sidebar y navegación dinámica PJAX con `History API` (`pushState` / `popstate`).
- CRUD completo de noticias con TinyMCE 8 local, subida de portadas, flujo de borradores, propuestas de actualización, revisión editorial, historial de observaciones y retirar/restaurar.
- Gestión completa de Categorías (con reflejo automático en menú público) y Etiquetas (normalizadas con clave única y paginación).
- Administración de Usuarios (crear, editar, activar/desactivar, restablecer contraseña ≥ 10 caracteres) y matriz RBAC dinámica (13 editables + 7 protegidos).
- Sistema de 4 temas diferenciados (`newspaper`, `digital_magazine`, `tech_blog`, `sports_news`) + Diseño original + instalación y eliminación segura de temas ZIP personalizados.
- Sistema de 6 plugins predeterminados + instalación, configuración genérica y eliminación segura de plugins ZIP personalizados.
- Configuración general del portal, Archivo histórico (público y administrativo) y Canal RSS 2.0 (público y consola administrativa).

### Funcionalidades parcialmente desarrolladas o con alcance acotado (`PARCIAL` / limitaciones reales)
- **Detalle público de noticia (`noticia.html`):** no incluye un bloque independiente de «Noticias relacionadas» (se navega por etiquetas y categorías).
- **Revisión editorial:** no existe acción separada de «Rechazar definitivo»; el rechazo con motivo se canaliza mediante **Solicitar cambios**.
- **Configuración (`admin/configuracion.html`):** cubre identidad del portal y matriz RBAC; no posee formularios separados para caché/rendimiento o formatos de texto.

### Funcionalidades dependientes de servicios externos (`NO VERIFICABLE` por lectura estática)
- **Envío real de boletines SMTP (`php/servicio_correo.php`):** requiere archivo privado externo al DocumentRoot (`C:\xampp\newscms_secrets\smtp_local.php`) con credenciales SMTP reales y conectividad saliente.
- **Inicio de sesión Google OAuth 2.0 para lectores (`php/google_iniciar.php` / `php/google_retorno.php`):** requiere credenciales válidas en `config/google_oauth_local.php` y flujo interactivo con `accounts.google.com`.
