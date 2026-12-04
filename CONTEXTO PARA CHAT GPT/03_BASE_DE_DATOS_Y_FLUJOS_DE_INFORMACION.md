# 03 — Base de Datos y Flujos de Información de NewsCMS

## 1. Motor y configuración general
- **Motor:** MariaDB / MySQL con motor de almacenamiento **InnoDB**.
- **Base de datos:** `newscms_db` (`CHARACTER SET utf8mb4`, `COLLATE utf8mb4_unicode_ci`).
- **Archivos SQL:** `sql/newscms.sql` (esquema completo de 17 tablas + datos iniciales), `sql/migracion_etiquetas_clave_unica.sql` y `sql/migracion_flujo_actualizaciones.sql`.
- **Conexión:** `config/conexion.php` instancia un objeto `PDO` global (`$pdo`) con `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC` y `PDO::ATTR_EMULATE_PREPARES => false`.
- **Migraciones idempotentes en tiempo de ejecución:** `php/complementos.php` (`asegurarColumnaOrigenComplementos()`) y `php/temas.php` (`asegurarColumnaOrigenTemas()`) garantizan la columna `es_predeterminado TINYINT(1) NOT NULL DEFAULT 0` en `complementos` y `temas`.

---

## 2. Catálogo completo de tablas (17 tablas)

| # | Tabla | Clave Primaria | Claves Únicas / Índices | Claves Foráneas | Columnas principales |
|---|---|---|---|---|---|
| 1 | `usuarios` | `id` (AI) | `uk_usuarios_usuario`, `uk_usuarios_correo` | — | `nombre`, `usuario`, `correo`, `contrasena` (hash bcrypt/Argon), `rol` (`administrador`/`editor`/`redactor`), `estado` (`activo`/`inactivo`), `fecha_creacion` |
| 2 | `categorias` | `id` (AI) | `uk_categorias_identificador` | — | `nombre`, `identificador`, `descripcion` |
| 3 | `etiquetas` | `id` (AI) | `uk_etiquetas_identificador`, `uk_etiquetas_clave_normalizada` | — | `nombre`, `clave_normalizada`, `identificador` |
| 4 | `noticias` | `id` (AI) | `uk_noticias_identificador`, `idx_noticias_estado`, `idx_noticias_categoria`, `idx_noticias_autor`, `idx_noticias_fecha_pub` | `categoria_id → categorias(id)` (RESTRICT), `autor_id → usuarios(id)` (RESTRICT) | `titulo`, `identificador`, `resumen`, `contenido` (`LONGTEXT`), `imagen`, `estado` (`borrador`, `pendiente_revision`, `cambios_solicitados`, `publicada`, `archivada`), `es_destacada`, `es_ultima_hora`, `fecha_publicacion`, `fecha_creacion`, `fecha_actualizacion` |
| 5 | `noticias_etiquetas` | `(noticia_id, etiqueta_id)` | — | `noticia_id → noticias(id)` (CASCADE), `etiqueta_id → etiquetas(id)` (CASCADE) | Relación N:M entre noticias y etiquetas |
| 6 | `revisiones_editoriales` | `id` (AI) | `idx_revisiones_noticia`, `idx_revisiones_editor` | `noticia_id → noticias(id)` (CASCADE), `editor_id → usuarios(id)` (RESTRICT) | `accion`, `observaciones`, `fecha_creacion` |
| 7 | `actualizaciones_noticias` | `id` (AI) | `idx_act_noticia_estado`, `idx_act_estado` | `noticia_id → noticias(id)` (CASCADE), `autor_id → usuarios(id)`, `categoria_id → categorias(id)`, `editor_id → usuarios(id)` | `titulo`, `resumen`, `contenido`, `imagen`, `etiquetas_json`, `es_destacada`, `es_ultima_hora`, `estado` (`borrador`, `pendiente_revision`, `cambios_solicitados`, `aprobada`, `descartada`), `observaciones`, `fecha_revision` |
| 8 | `complementos` | `id` (AI) | `uk_complementos_identificador` | — | `nombre`, `identificador`, `descripcion`, `version`, `zona`, `archivo_js`, `archivo_css`, `activo`, `es_predeterminado` *(runtime)*, `fecha_instalacion` |
| 9 | `enlaces_sociales` | `id` (AI) | `idx_enlaces_visible` | — | `plataforma` (`Facebook`/`Instagram`/`TikTok`/`X`), `titulo`, `descripcion`, `url`, `visible`, `fecha_creacion` |
| 10 | `anuncios` | `id` (AI) | `idx_anuncios_visible` | — | `titulo`, `descripcion`, `imagen`, `enlace`, `visible`, `fecha_creacion` |
| 11 | `suscriptores_newsletter` | `id` (AI) | `uk_newsletter_correo`, `uk_newsletter_token`, `idx_newsletter_estado` | — | `correo`, `estado` (`activo`/`inactivo`), `token_baja`, `fecha_registro`, `fecha_baja` |
| 12 | `boletines_newsletter` | `id` (AI) | — | — | `asunto`, `contenido`, `estado` (`borrador`/`enviado`), `fecha_creacion`, `fecha_envio` |
| 13 | `usuarios_sociales` | `id` (AI) | `uk_social_proveedor_id(proveedor, proveedor_id)` | — | `proveedor` (`google`), `proveedor_id`, `nombre`, `correo`, `fecha_registro` |
| 14 | `comentarios` | `id` (AI) | `idx_comentarios_noticia_estado`, `idx_comentarios_usuario` | `noticia_id → noticias(id)` (CASCADE), `usuario_social_id → usuarios_sociales(id)` (CASCADE) | `contenido`, `estado` (`pendiente`/`aprobado`/`rechazado`), `fecha_creacion`, `fecha_revision` |
| 15 | `temas` | `id` (AI) | `uk_temas_identificador` | — | `nombre`, `identificador`, `descripcion`, `version`, `archivo_css`, `activo`, `es_predeterminado` *(runtime)*, `fecha_instalacion` |
| 16 | `configuracion` | `clave` (`VARCHAR(80)`) | — | — | `valor` (`TEXT`): claves `nombre_portal`, `subtitulo_portal`, `descripcion_portal`, `texto_pie_pagina`, `correo_contacto`, y opcionalmente `plugin_cfg_<identificador>` para plugins ZIP personalizados |
| 17 | `permisos_roles` | `id` (AI) | `uk_rol_permiso(rol, permiso)` | — | `rol`, `permiso`, `permitido` (`0`/`1`) |

---

## 3. Mapa de operaciones CRUD por archivo PHP

| Archivo PHP | Lectura (`SELECT`) | Inserción (`INSERT`) | Actualización (`UPDATE`) | Eliminación (`DELETE`) |
|---|---|---|---|---|
| `php/iniciar_sesion.php` | `usuarios` | — | — | — |
| `php/comprobar_sesion.php` | `usuarios`, `permisos_roles` | — | — | — |
| `php/estadisticas.php` | `noticias`, `actualizaciones_noticias`, `usuarios` | — | — | — |
| `php/noticias.php` | `noticias`, `categorias`, `etiquetas`, `noticias_etiquetas`, `usuarios`, `actualizaciones_noticias`, `revisiones_editoriales` | `noticias`, `noticias_etiquetas`, `actualizaciones_noticias`, `revisiones_editoriales` | `noticias`, `actualizaciones_noticias` | `noticias_etiquetas`, `noticias` |
| `php/revision.php` | `noticias`, `actualizaciones_noticias`, `revisiones_editoriales`, `categorias`, `usuarios`, `etiquetas` | `revisiones_editoriales`, `noticias_etiquetas` | `noticias`, `actualizaciones_noticias` | `noticias_etiquetas` (al sincronizar) |
| `php/catalogos.php` | `categorias`, `etiquetas`, `noticias_etiquetas`, `noticias` | `categorias`, `etiquetas` | `categorias`, `etiquetas` | `categorias`, `etiquetas` |
| `php/usuarios.php` | `usuarios` | `usuarios` | `usuarios` (datos, estado, contraseña) | — *(no elimina usuarios)* |
| `php/roles_permisos.php` | `permisos_roles` | `permisos_roles` (`ON DUPLICATE KEY`) | `permisos_roles` | — |
| `php/configuracion.php` | `configuracion` | `configuracion` (`ON DUPLICATE KEY`) | `configuracion` | — |
| `php/complementos.php` | `complementos`, `configuracion` | `complementos`, `configuracion` | `complementos`, `configuracion` | `complementos` (`es_predeterminado=0`), `configuracion` (`plugin_cfg_*`) |
| `php/temas.php` | `temas` | `temas` | `temas` (transacción única de `activo`) | `temas` (`es_predeterminado=0`) |
| `php/publicidad.php` | `anuncios` | `anuncios` | `anuncios` | `anuncios` |
| `php/redes_sociales.php` | `enlaces_sociales` | `enlaces_sociales` | `enlaces_sociales` | `enlaces_sociales` |
| `php/newsletter.php` | `suscriptores_newsletter`, `boletines_newsletter` | `suscriptores_newsletter`, `boletines_newsletter` | `suscriptores_newsletter`, `boletines_newsletter` | `boletines_newsletter` (borradores) |
| `php/comentarios.php` | `comentarios`, `usuarios_sociales`, `noticias` | `comentarios` | `comentarios` (moderación) | `comentarios` |
| `php/google_retorno.php` | `usuarios_sociales` | `usuarios_sociales` (`ON DUPLICATE KEY`) | `usuarios_sociales` | — |
| `php/rss.php` | `noticias`, `categorias` | — | — | — |

---

## 4. Principales flujos de información

### Flujo A: Publicación de una noticia nueva
`Redactor/Editor` → `admin/editar_noticia.html` (`js/editar_noticia.js` + TinyMCE) → `POST php/noticias.php` (`FormData` + `csrf_token` + imagen en `uploads/portadas/`) → `INSERT noticias (estado='pendiente_revision')` + `noticias_etiquetas` → `Editor/Admin` abre `admin/revision.html` (`js/revision.js`) → `POST php/revision.php` (`accion=aprobar`) → `UPDATE noticias SET estado='publicada', fecha_publicacion=NOW()` + `INSERT revisiones_editoriales` → visible en `index.html`, `noticias.html`, `noticia.html`, `archivo.html` y `php/rss.php`.

### Flujo B: Propuesta de actualización de una noticia ya publicada
`Autor/Editor` edita noticia publicada en `admin/editar_noticia.html` → `POST php/noticias.php` → `INSERT/UPDATE actualizaciones_noticias (estado='pendiente_revision')` (la fila de `noticias` sigue intacta en el portal) → `Editor/Admin` aprueba en `admin/revision.html` → `POST php/revision.php` aplica los campos aprobados sobre `noticias` y `noticias_etiquetas` y marca `actualizaciones_noticias.estado = 'aprobada'`.

### Flujo C: Activación de tema visual
`Admin` en `admin/temas.html` (`js/temas_admin.js`) → `POST php/temas.php` (`accion=activar`) → transacción PDO (`UPDATE temas SET activo=0` + `UPDATE temas SET activo=1 WHERE id=?`) → en cada página pública `js/cargador_temas.js` consulta `GET php/temas.php?modo=activo` → inyecta `temas/<slug>/tema.css` y `js/temas/<slug>.js`.

### Flujo D: Navegación pública y categorías dinámicas
`Admin/Editor` crea categoría en `admin/categorias.html` → `POST php/catalogos.php` → `INSERT categorias` → en todas las páginas públicas (`index.html`, `noticias.html`, `noticia.html`, `archivo.html`), `js/nav_publica.js` consulta `GET php/catalogos.php` y reconstruye `<nav id="menu-principal">` incluyendo automáticamente la nueva categoría.
