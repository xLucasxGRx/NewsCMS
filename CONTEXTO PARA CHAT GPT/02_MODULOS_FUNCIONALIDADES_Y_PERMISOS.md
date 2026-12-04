# 02 — Módulos, Funcionalidades y Permisos de NewsCMS

## 1. Leyenda de estados de auditoría
- **IMPLEMENTADO:** existe y su funcionamiento completo está respaldado en frontend, backend y BD.
- **PARCIAL:** existe y funciona, pero tiene alcances acotados o características no implementadas.
- **SOLO INTERFAZ:** existe visualmente sin lógica backend correspondiente.
- **NO IMPLEMENTADO:** no existe en el proyecto.
- **NO VERIFICABLE:** su ejecución real depende de credenciales externas o servicios de terceros fuera de una auditoría de lectura.

---

## 2. Inventario detallado de módulos administrativos y públicos

### 2.1 Autenticación, Sesiones y Puerta de Entrada al Panel
- **Propósito:** autenticar al personal editorial interno, mantener sesiones seguras y proteger rutas administrativas.
- **Qué puede hacer el usuario/admin:** iniciar sesión con usuario o correo y contraseña, cerrar sesión con CSRF, acceder al panel desde el enlace **Panel** del footer público (`php/panel.php`).
- **Funcionamiento interno:** `php/iniciar_sesion.php` valida CSRF, aplica bloqueo de 60 s tras 5 fallos, verifica hash `password_verify()` y estado `activo`, regenera ID de sesión. `php/comprobar_sesion.php` entrega usuario, `modulos_permitidos`, `permisos` y `csrf_token`. `php/cerrar_sesion.php` destruye sesión y cookie.
- **Archivos:** `php/iniciar_sesion.php`, `php/comprobar_sesion.php`, `php/cerrar_sesion.php`, `php/panel.php`, `config/seguridad.php` | `js/acceso.js`, `js/admin_drupal_shell.js` | `acceso.html`.
- **Tablas BD:** `usuarios`, `permisos_roles`.
- **Dependencias:** base de todos los módulos administrativos.
- **Estado:** **IMPLEMENTADO**.

### 2.2 Panel de Control (Dashboard)
- **Propósito:** ofrecer resumen estadístico, actividad reciente, pendientes de revisión y accesos rápidos según rol.
- **Qué puede hacer el admin/editor/redactor:** ver 4 KPIs (Total de noticias, Publicadas, Pendientes de revisión, Usuarios editoriales), revisar tabla de Contenido reciente, ver Pendientes de revisión y navegar por Tareas principales.
- **Archivos:** `php/estadisticas.php`, `php/noticias.php`, `php/revision.php` | `js/admin.js` | `admin/index.html`.
- **Tablas BD:** `noticias`, `actualizaciones_noticias`, `usuarios`, `categorias`.
- **Dependencias:** `comprobar_sesion.php`, `admin_drupal_shell.js`, `admin_router.js`.
- **Estado:** **IMPLEMENTADO**.

### 2.3 Gestión de Noticias (Listado, Creación y Edición con TinyMCE 8)
- **Propósito:** administrar el ciclo completo de redacción y publicación de noticias.
- **Qué puede hacer el admin/editor/redactor:** listar con contadores por estado, buscar por título y autor, filtrar por categoría y estado, paginar, crear noticias con TinyMCE 8, subir imagen de portada (`uploads/portadas/`), asignar categoría y etiquetas (con creación rápida de etiquetas), guardar borradores, enviar a revisión, proponer actualizaciones sobre noticias publicadas, retirar/restaurar publicaciones y marcar destacadas/última hora (según permisos).
- **Funcionamiento interno:** `php/noticias.php` atiende `modo=publico`, `modo=listado`, `modo=detalle`, `modo=archivo`, `modo=admin_lista`, `modo=admin_obtener` y `POST` (`borrador`, `pendiente_revision`, `retirar`, `restaurar`, `eliminar`, etc.) con sanitización HTML en servidor. `js/editar_noticia.js` inicializa TinyMCE local, ejecuta `tinymce.triggerSave()` antes del envío y limpia instancias en `limpiarEditorNoticia()` al navegar por PJAX.
- **Archivos:** `php/noticias.php`, `php/catalogos.php` | `js/admin_noticias.js`, `js/editar_noticia.js` | `admin/noticias.html`, `admin/editar_noticia.html`.
- **Tablas BD:** `noticias`, `noticias_etiquetas`, `actualizaciones_noticias`, `categorias`, `etiquetas`, `revisiones_editoriales`, `usuarios`.
- **Dependencias:** TinyMCE (`vendor/tinymce/`), Categorías, Etiquetas, Revisión editorial.
- **Estado:** **IMPLEMENTADO**.

### 2.4 Revisión Editorial
- **Propósito:** evaluar borradores nuevos y propuestas de actualización antes de publicarlos en el portal.
- **Qué puede hacer el admin/editor:** consultar bandeja de pendientes, leer el artículo completo (y comparar contra la versión publicada vigente si es una actualización), ver historial de observaciones, **Aprobar y publicar**, o **Solicitar cambios** con observaciones obligatorias.
- **Archivos:** `php/revision.php`, `php/noticias.php` | `js/revision.js` | `admin/revision.html`.
- **Tablas BD:** `noticias`, `actualizaciones_noticias`, `revisiones_editoriales`, `noticias_etiquetas`, `categorias`, `usuarios`.
- **Dependencias:** Gestión de noticias, permisos `consultar_revision`, `aprobar_noticias`, `solicitar_correcciones`.
- **Estado:** **IMPLEMENTADO** *(nota: no existe botón independiente «Rechazar»; la devolución con motivo se ejecuta mediante «Solicitar cambios»)*.

### 2.5 Categorías y Etiquetas
- **Propósito:** estructurar las secciones principales (Categorías) y palabras clave transversales (Etiquetas).
- **Qué puede hacer el admin/editor:** crear, editar y eliminar categorías (bloqueo `ON DELETE RESTRICT` si tienen noticias); buscar, paginar (16 por página), crear, editar y eliminar etiquetas con normalización automática contra duplicados (`php/normalizacion_etiquetas.php`).
- **Archivos:** `php/catalogos.php`, `php/normalizacion_etiquetas.php` | `js/catalogos_admin.js` | `admin/categorias.html`, `admin/etiquetas.html`.
- **Tablas BD:** `categorias`, `etiquetas`, `noticias_etiquetas`.
- **Dependencias:** menú público (`js/nav_publica.js`), editor de noticias, Nube de Etiquetas.
- **Estado:** **IMPLEMENTADO**.

### 2.6 Archivo Histórico (Público y Administrativo)
- **Propósito:** consultar cronológicamente las noticias publicadas por año, mes y categoría.
- **Archivos:** `php/noticias.php` (`modo=archivo`), `php/catalogos.php` | `js/archivo.js`, `js/archivo_admin.js` | `archivo.html`, `admin/archivo.html`.
- **Tablas BD:** `noticias`, `categorias`, `usuarios`.
- **Estado:** **IMPLEMENTADO**.

### 2.7 Portal Público (Portada, Listado, Detalle y Navegación Unificada)
- **Propósito:** presentar noticias publicadas a los visitantes bajo el tema activo y los plugins activos.
- **Funcionamiento interno:** `js/app.js` renderiza noticia principal, destacadas, últimas noticias y tarjetas por categoría. `js/nav_publica.js` carga dinámicamente las categorías de BD en la barra superior de las 4 páginas públicas con «Todas las noticias». `js/noticias_publico.js` gestiona listado, filtros y búsqueda. `js/noticia_detalle.js` carga el artículo completo y sus etiquetas. `js/configuracion_portal.js` aplica nombre, subtítulo, descripción y footer.
- **Archivos:** `php/noticias.php`, `php/catalogos.php`, `php/configuracion.php` | `js/app.js`, `js/nav_publica.js`, `js/noticias_publico.js`, `js/noticia_detalle.js`, `js/configuracion_portal.js` | `index.html`, `noticias.html`, `noticia.html`, `archivo.html`.
- **Tablas BD:** `noticias`, `categorias`, `etiquetas`, `noticias_etiquetas`, `configuracion`, `usuarios`.
- **Estado:** **IMPLEMENTADO** *(nota: `noticia.html` no tiene bloque dedicado de «Noticias relacionadas» en el diseño base)*.

### 2.8 Apariencia y Gestión de Temas
- **Propósito:** instalar temas ZIP, activar uno de los 4 temas editoriales diferenciados o restaurar el diseño original, y eliminar temas personalizados inactivos.
- **Archivos:** `php/temas.php` | `js/temas_admin.js`, `js/cargador_temas.js`, `js/temas/{newspaper,digital_magazine,tech_blog,sports_news}.js` | `admin/temas.html`, `temas/*/tema.{json,css}`.
- **Tablas BD:** `temas` (con columna `es_predeterminado`).
- **Estado:** **IMPLEMENTADO**.

### 2.9 Configuración General y Matriz RBAC
- **Propósito:** editar identidad/textos del portal público y configurar permisos dinámicos por rol.
- **Archivos:** `php/configuracion.php`, `php/roles_permisos.php`, `config/seguridad.php` | `js/configuracion_admin.js`, `js/configuracion_portal.js` | `admin/configuracion.html`.
- **Tablas BD:** `configuracion`, `permisos_roles`.
- **Estado:** **IMPLEMENTADO** *(nota: no hay formularios separados de caché o formatos de texto)*.

### 2.10 Gestión de Usuarios
- **Propósito:** administrar cuentas internas del equipo editorial (crear, editar, cambiar rol, activar/desactivar, restablecer contraseña ≥ 10 caracteres).
- **Archivos:** `php/usuarios.php` | `js/usuarios_admin.js` | `admin/usuarios.html`.
- **Tablas BD:** `usuarios`.
- **Estado:** **IMPLEMENTADO** *(sin borrado físico intencional para preservar autoría)*.

### 2.11 Canal RSS 2.0 (Público y Consola Administrativa)
- **Propósito:** generar automáticamente el feed XML RSS 2.0 de las últimas 20 noticias publicadas y ofrecer verificación/copia en el panel administrativo.
- **Archivos:** `php/rss.php` | `js/rss_admin.js` | `admin/rss.html`.
- **Tablas BD:** `noticias`, `categorias`.
- **Estado:** **IMPLEMENTADO**.

### 2.12 Extender — Gestor de Complementos y los 6 Plugins
| Módulo / Plugin | Propósito | Archivos PHP | Archivos JS / HTML | Tablas BD | Estado |
|---|---|---|---|---|---|
| **Gestor de Complementos (Extender)** | Instalar ZIP, activar/desactivar, configurar plugins ZIP y eliminar personalizados inactivos | `php/complementos.php` | `js/complementos_admin.js`, `js/cargador_complementos.js`, `admin/complementos.html` | `complementos`, `configuracion` | **IMPLEMENTADO** |
| **Ticker de Última Hora** (`ticker_ultima_hora`) | Cintillo animado de noticias marcadas como última hora (`portada_superior`) | `php/noticias.php` | `plugins/ticker_ultima_hora/{plugin.json,principal.js,estilos.css}` | `noticias`, `complementos` | **IMPLEMENTADO** |
| **Nube de Etiquetas** (`nube_etiquetas`) | Etiquetas más usadas con tamaño proporcional (`portada_inferior`) | `php/catalogos.php` | `plugins/nube_etiquetas/{plugin.json,principal.js,estilos.css}` | `etiquetas`, `noticias_etiquetas`, `noticias` | **IMPLEMENTADO** |
| **Feed de Redes Sociales** (`feed_redes_sociales`) | Lista compacta de enlaces oficiales (`Facebook`, `Instagram`, `TikTok`, `X`) en `portada_inferior` | `php/redes_sociales.php` | `js/redes_sociales_admin.js`, `admin/redes_sociales.html`, `plugins/feed_redes_sociales/*` | `enlaces_sociales` | **IMPLEMENTADO** |
| **Gestor de Publicidad** (`gestor_publicidad`) | Hasta 3 anuncios visibles con banner opcional (`uploads/publicidad/`) en `portada_inferior` | `php/publicidad.php`, `php/complementos.php` (canal `patrocinios`) | `js/publicidad_admin.js`, `admin/publicidad.html`, `plugins/gestor_publicidad/*` | `anuncios` | **IMPLEMENTADO** |
| **Newsletter / Boletín** (`newsletter`) | Suscripción pública, baja por token (`baja_newsletter.html`), gestión de suscriptores/borradores y envío SMTP | `php/newsletter.php`, `php/servicio_correo.php` | `js/newsletter_admin.js`, `js/baja_newsletter.js`, `admin/newsletter.html`, `baja_newsletter.html`, `plugins/newsletter/*` | `suscriptores_newsletter`, `boletines_newsletter` | **IMPLEMENTADO** *(envío SMTP real: **NO VERIFICABLE** sin credenciales externas activas)* |
| **Comentarios Sociales** (`comentarios_sociales`) | Comentarios en `noticia.html` autenticados con Google OAuth 2.0 + moderación admin | `php/comentarios.php`, `php/google_iniciar.php`, `php/google_retorno.php`, `php/google_salir.php` | `js/comentarios_admin.js`, `admin/comentarios.html`, `plugins/comentarios_sociales/*` | `usuarios_sociales`, `comentarios` | **IMPLEMENTADO** *(login externo Google OAuth: **NO VERIFICABLE** sin flujo interactivo externo)* |

---

## 3. Sistema de Roles y Permisos (RBAC — `config/seguridad.php`)

- **13 permisos editables** (`permisos_roles`): `ver_dashboard`, `crear_noticias`, `consultar_noticias_propias`, `consultar_noticias_ajenas`, `editar_noticias_propias`, `editar_noticias_ajenas`, `enviar_revision`, `publicar_noticias`, `consultar_revision`, `aprobar_noticias`, `solicitar_correcciones`, `gestionar_categorias`, `gestionar_etiquetas`.
- **7 permisos protegidos exclusivos de `administrador`:** `administrar_usuarios`, `modificar_roles_permisos`, `configurar_sistema`, `gestionar_complementos`, `configurar_complementos`, `gestionar_temas`, `moderar_comentarios`.
- `validarDependenciasPermisos()` impide combinaciones incoherentes (p. ej. editar sin consultar, aprobar sin consultar revisión, o revocar permisos al administrador).
- Los cambios en `php/roles_permisos.php` persisten en `permisos_roles` y surten efecto inmediato en todas las sesiones activas porque `obtenerPermisosPorRol()` consulta la BD en cada solicitud.
