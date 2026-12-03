# 23. Verificación de Requisitos Académicos del Docente

**Fecha de verificación:** 2026-12-02  
**Proyecto:** NewsCMS — Grupo 5, Tipo: Drupal

---

## A. Los 6 Módulos Obligatorios del Docente

| # | Requisito Obligatorio | Evidencia Real Verificada (Frontend → Backend → BD) | Estado |
|---|---|---|---|
| **1** | **Noticias con editor de texto enriquecido TinyMCE** | `admin/editar_noticia.html` carga localmente `vendor/tinymce/js/tinymce/tinymce.min.js` (`v8.10.2`, idioma `es`, confirmado `typeof window.tinymce !== 'undefined'` en Chrome); guardado y sanitización `DOMDocument` en `php/noticias.php`; almacenamiento en `noticias`. | **COMPLETADA** |
| **2** | **Categorías y etiquetas** | `admin/categorias.html` y `admin/etiquetas.html` (`js/catalogos_admin.js`) + selector rápido en `admin/editar_noticia.html` + filtro `categoria_id` en `admin/noticias.html`; backend `php/catalogos.php` + `php/normalizacion_etiquetas.php`; tablas `categorias`, `etiquetas` (`clave_normalizada` única), `noticias_etiquetas`. Probado CRUD temporal con bloqueo `409`. | **COMPLETADA** |
| **3** | **Redactores y aprobación editorial** | `admin/revision.html` (`js/revision.js`) + `php/revision.php` + `actualizaciones_noticias` + `revisiones_editoriales` + `permisos_roles`. Flujo dual verificado y suite `test_roles_permisos.php` (**38/38** pasadas) confirmando aislamiento de Administrador, Editor y Redactor. | **COMPLETADA** |
| **4** | **Noticias destacadas y Breaking News** | Banderas `es_destacada` y `es_ultima_hora` en `noticias`, gestionables según permiso `publicar_noticias` en `editar_noticia.html` / `php/noticias.php`, expuestas en `php/noticias.php?modo=publico` (`principal`, `destacadas`, `ultimas_hora`) y renderizadas en `index.html` + plugin `ticker_ultima_hora`. | **COMPLETADA** |
| **5** | **Archivo por fecha y categoría** | `archivo.html` (`js/archivo.js`) conectado a `php/noticias.php?modo=archivo` con filtros por año, mes, categoría y paginación real (verificado HTTP 200 y respuesta JSON filtrada para `categoria=tecnologia`). | **COMPLETADA** |
| **6** | **RSS Feed automático** | `php/rss.php` genera salida XML `RSS 2.0` automática con las 20 noticias publicadas más recientes y sus fechas/categorías reales; accesible desde footer público, sidebar administrativo (`Canal RSS`) y Configuración. | **COMPLETADA** |

---

## B. Los 6 Plugins Complementarios Conservados

| # | Plugin | Zona en Portal | Endpoint Público / Admin Verificado | Estado |
|---|---|---|---|---|
| **1** | **Breaking News Ticker** (`ticker_ultima_hora`) | `portada_superior` | `php/noticias.php?modo=publico` (`ok: true`) | **COMPLETADA** |
| **2** | **Social Feed** (`feed_redes_sociales`) | `portada_inferior` | `php/redes_sociales.php?modo=publico` (`ok: true`, 3 canales) + `admin/redes_sociales.html` | **COMPLETADA** |
| **3** | **Comment System con login social** (`comentarios_sociales`) | `detalle_noticia` | `php/comentarios.php?modo=publico&noticia_id=1` (`ok: true`) + `php/google_*.php` + `admin/comentarios.html` | **COMPLETADA** |
| **4** | **Tag Cloud** (`nube_etiquetas`) | `portada_inferior` | `php/catalogos.php?modo=nube_etiquetas` (`ok: true`) | **COMPLETADA** |
| **5** | **Newsletter Subscription** (`newsletter`) | `portada_inferior` | `php/newsletter.php?modo=estado_publico` (`ok: true`) + `admin/newsletter.html` + `baja_newsletter.html` *(no se enviaron correos reales durante la prueba)* | **PARCIAL** *(operativo; tope de 25 envíos por lote pendiente)* |
| **6** | **Ad Manager** (`gestor_publicidad`) | `portada_inferior` | `php/publicidad.php?modo=publico` (`ok: true`) + alias `complementos.php?canal=patrocinios` + `admin/publicidad.html` | **COMPLETADA** |

---

## C. Los 4 Temas Visuales Conservados

| # | Tema | Identificador | Verificación | Estado |
|---|---|---|---|---|
| **1** | **Newspaper** | `newspaper` | Presente en `temas/newspaper/`, listado en `admin/temas.html` con vista previa fiel serif/papel. | **COMPLETADA** |
| **2** | **Digital Magazine** | `digital_magazine` | Presente en `temas/digital_magazine/`, vista previa fiel púrpura/coral. | **COMPLETADA** |
| **3** | **Tech Blog** | `tech_blog` | Activado temporalmente en MariaDB y verificado en Chrome sobre `index.html` (`body` `#0b1120` y tarjetas `#111827` sin sobreescritura); luego restaurado diseño original. | **COMPLETADA** |
| **4** | **Sports News** | `sports_news` | Presente en `temas/sports_news/`, vista previa fiel rojo/negro alto contraste. | **COMPLETADA** |
