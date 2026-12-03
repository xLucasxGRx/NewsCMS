# 24. Historial de Cambios (Actualizaciones 01 y 02)

## 2026-12-02 — Auditoría Inicial (`CONTEXTO PARA CHATGPT/00–20`)
- Auditoría estática y de base de datos de solo lectura sobre los `105` archivos fuente propios y `17` tablas de `newscms_db`.
- Generación de documentos `00_INDICE_GENERAL.md` a `20_REGISTRO_DE_AUDITORIA.md`.

---

## 2026-12-02 — Actualización 01 (Sistema Visual Drupal + Dashboard y Configuración)
- **Creados:**
  - `css/drupal_admin.css`: tokens Azul Drupal `#003cc5`, fondo `#f5f7fa`, tarjetas blancas con encabezados `#eef4ff`, sidebar vertical claro con iconos, topbar con breadcrumbs, tablas, badges, alertas, formularios, responsive y regla `body.admin-drupal [hidden]`.
  - `js/admin_drupal_shell.js`: helper reutilizable de navegación agrupada, SVG locales, menú móvil con respaldo y logout CSRF.
- **Modificados:**
  - `admin/index.html` + `js/admin.js`: rediseño del Panel de control con KPIs reales, tabla reciente, panel real de pendientes (`revision.php?accion=pendientes`) y panel de tareas principales filtradas por permisos.
  - `admin/configuracion.html` + `js/configuracion_admin.js`: rediseño con breadcrumbs, 4 tarjetas agrupadas estilo Drupal, formulario de identidad del portal y matriz de 20 permisos.
- **Pruebas:** `verify_drupal_admin.php` (37/37), `test_roles_permisos.php` (38/38), `verify_portada.php` (41/41).

---

## 2026-12-02 — Actualización 02 (Integración Funcional Completa y Español)
- **Traducción integral al español y unificación de las 14 páginas admin:**
  - Actualizado `js/admin_drupal_shell.js` (`Panel de control`, `Contenido`, `Estructura`, `Apariencia`, `Extender`, `Configuración`, `Usuarios`, `Canal RSS` + `aplicarShellPagina()`).
  - Actualizadas las 14 vistas `admin/*.html` (`index`, `noticias`, `editar_noticia`, `revision`, `categorias`, `etiquetas`, `temas`, `complementos`, `configuracion`, `usuarios`, `comentarios`, `newsletter`, `publicidad`, `redes_sociales`) y sus 13 controladores JS para compartir el shell Drupal en español, breadcrumbs dinámicos y cierre de sesión con `try/catch`.
- **Correcciones funcionales y de seguridad:**
  - `admin/noticias.html`, `js/admin_noticias.js`, `php/noticias.php`: añadido filtro por categoría (`categoria_id`) en el listado administrativo.
  - `php/noticias.php` (`puedeEditarNoticia`) y `config/seguridad.php` (`requerirAutenticacion`): permiso `publicar_noticias` evaluado de forma agnóstica al nombre del rol y ruta corregida a `acceso.html`.
  - `php/temas.php` y `js/temas_admin.js`: filtrado de filas huérfanas sin CSS físico (`tema_demostracion`), chequeo de `tienePermiso('gestionar_temas')` y vistas previas fieles a cada uno de los 4 temas.
  - `css/estilos.css`: sustituido `var(--color-fondo-tarjeta)` indefinido por `var(--color-superficie, #ffffff)` y `border-radius: var(--radio, 6px)` en `.portada-editorial .tarjeta-seccion`.
- **Pruebas ejecutadas sin dañar datos reales:**
  - `verify_actualizacion_02.php`: **52 pasadas, 0 fallidas** (sintaxis 3 PHP + 14 JS, 6 plugins, RSS 2.0, archivo, filtro categoría, CRUD + `409` etiquetas, activación real de `tech_blog` en Chrome + restauración, recorrido de las 14 páginas admin en español con `0` errores JS y `0` desbordamiento horizontal).
  - `test_roles_permisos.php`: **38 pasadas, 0 fallidas**.
  - `verify_portada.php`: **41 pasadas, 0 fallidas**.
- **Documentación añadida:** `21_ACTUALIZACION_02_IMPLEMENTACION.md`, `22_MATRIZ_FUNCIONAL_DE_MODULOS.md`, `23_VERIFICACION_REQUISITOS_DOCENTE.md`, `24_HISTORIAL_DE_CAMBIOS.md` y actualización de `00_INDICE_GENERAL.md`.
