# 21. Actualización 02 — Implementación Funcional, Unificación Drupal y Español

**Fecha:** 2026-12-02  
**Alcance:** Integración funcional completa de los 14 módulos administrativos sobre la infraestructura existente (PHP 8.2 nativo, MariaDB `newscms_db` con 17 tablas, 6 complementos y 4 temas), traducción integral al español y corrección de incidencias detectadas en la auditoría inicial.

---

## 1. Principio Aplicado: Reutilización Sin Reconstrucción
- No se crearon tablas nuevas ni se ejecutaron migraciones destructivas sobre `newscms_db`.
- No se reinstalaron plugins ni se sobrescribieron configuraciones de `configuracion`, `permisos_roles`, `usuarios`, `categorias`, `etiquetas`, `noticias`, `complementos` ni `temas`.
- No se enviaron correos reales por SMTP ni se modificaron credenciales de Google OAuth.

---

## 2. Traducción y Unificación del Shell Administrativo (14 Pantallas)
Se actualizó `js/admin_drupal_shell.js` (`aplicarShellPagina` y `renderizarNavegacionDrupal`) para aplicar de forma uniforme el diseño Drupal en español (`css/drupal_admin.css`) en las **14 vistas de `admin/*.html`**:

| Inglés previo | Español implementado | Ruta real enlazada |
|---|---|---|
| Dashboard | **Panel de control** | `admin/index.html` |
| Content | **Contenido** (`Todas las noticias`, `Crear noticia`, `Revisión editorial`, `Archivo histórico`) | `noticias.html`, `editar_noticia.html`, `revision.html`, `../archivo.html` |
| Structure | **Estructura** (`Categorías`, `Etiquetas`) | `categorias.html`, `etiquetas.html` |
| Appearance | **Apariencia** (`Temas instalados`) | `temas.html` |
| Extend | **Extender** (`Complementos instalados`, `Redes sociales`, `Comentarios sociales`, `Boletín informativo`, `Gestor de publicidad`) | `complementos.html`, `redes_sociales.html`, `comentarios.html`, `newsletter.html`, `publicidad.html` |
| Configuration | **Configuración** (`Configuración general`, `Roles y permisos`) | `configuracion.html#seccion-portal`, `configuracion.html#seccion-roles-permisos` |
| People | **Usuarios** (`Cuentas y roles`) | `usuarios.html` |
| RSS Feed | **Canal RSS** | `../php/rss.php` |
| Recent content / Top tasks | **Contenido reciente** / **Tareas principales** | `admin/index.html` |

---

## 3. Funcionalidades Conectadas y Errores Corregidos

| Área | Archivo(s) | Cambio Realizado |
|---|---|---|
| **Filtro por categoría en Noticias admin** | `admin/noticias.html`, `js/admin_noticias.js`, `php/noticias.php` | Se añadió `<select id="filtro-categoria">` poblado desde `php/catalogos.php` y el parámetro `categoria_id` en `responderListaAdmin()`. |
| **Vistas previas fieles de temas y filtrado de fila huérfana** | `js/temas_admin.js`, `php/temas.php` | `crearPreviewDecorativaTema(tema, estaActivo)` representa paleta, radios y contraste reales de `newspaper`, `digital_magazine`, `tech_blog` y `sports_news`. `listarTemasAdmin()` filtra filas cuya hoja CSS no existe en disco (`tema_demostracion`) sin borrar datos de BD y exige `tienePermiso('gestionar_temas')`. |
| **Corrección CSS de temas en portada pública** | `css/estilos.css` | Se sustituyó la variable indefinida `var(--color-fondo-tarjeta)` por `var(--color-superficie, #ffffff)` y `border-radius: var(--radio, 6px)` en `.portada-editorial .tarjeta-seccion`, permitiendo que `tech_blog` y los demás temas apliquen correctamente su superficie y radios en `index.html`. |
| **Corrección RBAC y ruta de acceso** | `php/noticias.php`, `config/seguridad.php` | `puedeEditarNoticia()` ahora evalúa `!tienePermiso('publicar_noticias')` en lugar de restringir por rol fijo `'redactor'`; `requerirAutenticacion()` apunta a `acceso.html` en lugar de `acceso.php`. |
| **Corrección global `[hidden]`, breadcrumbs y logout seguro** | `css/drupal_admin.css`, `js/admin_drupal_shell.js`, 14 `admin/*.html`, 13 `js/*admin*.js` | Todas las pantallas admin heredan `body.admin-drupal [hidden] { display: none !important; }`, breadcrumbs dinámicos, enlace `"Configuración"` corregido desde `usuarios.html` y cierre de sesión CSRF con `try/catch`. |

---

## 4. Endpoints y Tablas Reutilizadas
- **Endpoints reutilizados:** `php/comprobar_sesion.php`, `php/iniciar_sesion.php`, `php/cerrar_sesion.php`, `php/estadisticas.php`, `php/noticias.php`, `php/revision.php`, `php/catalogos.php`, `php/temas.php`, `php/complementos.php`, `php/configuracion.php`, `php/roles_permisos.php`, `php/usuarios.php`, `php/comentarios.php`, `php/newsletter.php`, `php/publicidad.php`, `php/redes_sociales.php`, `php/rss.php`.
- **Tablas reutilizadas (17):** `usuarios`, `permisos_roles`, `categorias`, `etiquetas`, `noticias`, `noticias_etiquetas`, `actualizaciones_noticias`, `revisiones_editoriales`, `complementos`, `temas`, `configuracion`, `enlaces_sociales`, `anuncios`, `boletines_newsletter`, `suscriptores_newsletter`, `usuarios_sociales`, `comentarios`.
