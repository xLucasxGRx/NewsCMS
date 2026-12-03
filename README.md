# NewsCMS — Portal Informativo Universitario UNSM (Drupal 11 + Drupal AI)

Migración completa del proyecto **NewsCMS (Grupo 5)** a **Drupal 11.4 + DDEV** con integración oficial de **Inteligencia Artificial (Drupal AI + Google Gemini)** y entorno Docker unificado (`newscms`).

---

## 1. ¿Cómo levantarlo en cualquier máquina del equipo (DDEV)?

Solo necesitas **Docker** y **DDEV** instalados:

```bash
git clone -b drupal11-ai https://github.com/xLucasxGRx/NewsCMS.git
cd NewsCMS
ddev start
ddev composer install
ddev import-db --file=db/newscms_drupal.sql.gz
ddev drush cr
```

### URLs disponibles (`ddev status`):
- **Portal Público (Portada Editorial):** https://newscms.ddev.site/
- **Todas las Noticias (Buscador + Filtros):** https://newscms.ddev.site/noticias
- **Archivo Histórico (Año / Mes / Categoría):** https://newscms.ddev.site/archivo
- **Acceso Editorial (Login):** https://newscms.ddev.site/user/login
- **Panel de Contenido y Moderación:** https://newscms.ddev.site/admin/content/moderated
- **Configuración de NewsCMS (Portal / Redes / Newsletter):** https://newscms.ddev.site/admin/config/newscms
- **Panel Drupal AI:** https://newscms.ddev.site/admin/config/ai
- **phpMyAdmin (Base de datos visual):** https://newscms.ddev.site:8037 (o ejecuta `ddev phpmyadmin`)
- **Mailpit (Correos de Newsletter en local):** https://newscms.ddev.site:8026 (o ejecuta `ddev mailpit`)

---

## 2. Usuarios y Roles Migrados

| Rol | Usuario | Correo | Contraseña | Permisos principales |
|---|---|---|---|---|
| **Administrador** | `admin` | `admin@newscms.test` | *(o acceso directo con `ddev drush uli`)* | Control total del sitio, IA, módulos y usuarios. |
| **Editor General** | `editor` | `editor@newscms.test` | `Editor2026!` | Revisar, aprobar/publicar, solicitar correcciones, archivar, gestionar categorías/etiquetas, comentarios, newsletter e IA editorial. |
| **Redactor Universitario** | `redactor` | `redactor@newscms.test` | `Redactor2026!` | Crear y editar noticias propias, enviar a revisión editorial, usar Asistente IA en CKEditor 5 y Sugerencias IA (no puede publicar directamente). |

---

## 3. Cómo activar la Inteligencia Artificial (Google Gemini — Gratis)

Todo el ecosistema **Drupal AI** ya está instalado y configurado:
- `drupal/ai` (Núcleo AI + Explorador API + Registro de llamadas)
- `drupal/gemini_provider` (Proveedor Google Gemini configurado con `models/gemini-2.5-flash`)
- `ai_ckeditor` (Asistente IA integrado en la barra de **CKEditor 5** al redactar noticias: completar texto, resumir, corregir ortografía, reformatear HTML y prompt libre)
- `ai_content_suggestions` (Sugerencias automáticas de títulos, resúmenes, tono, legibilidad y etiquetas en el formulario de **Noticia**)
- `ai_assistant_api` + `ai_chatbot` (Chatbot **Asistente IA NewsCMS** flotante en el portal público)

### Pasos para poner tu API Key gratuita de Google Gemini:
1. Obtén una API Key gratuita en **Google AI Studio**: https://aistudio.google.com/apikey
2. Inicia sesión como administrador (`ddev drush uli`) y ve a:
   **Configuración → Sistema → Keys → Editar `Google Gemini API Key`**
   (`https://newscms.ddev.site/admin/config/system/keys/manage/gemini_api_key`)
3. Pega tu API Key en **Key value** y haz clic en **Guardar**.
4. ¡Listo! Ya funcionan el **Asistente IA en CKEditor 5**, las **Sugerencias IA de contenido**, el **Chatbot público** y el **AI API Explorer** (`/admin/config/ai/explorers`).

---

## 4. Arquitectura Migrada a Drupal 11

- **Módulo personalizado:** `web/modules/custom/newscms_core`
  - **Controladores:** Portada editorial (`/portada`), Catálogo buscable (`/noticias`), Archivo histórico (`/archivo`), Baja de Newsletter (`/newsletter/baja/{token}`).
  - **6 Bloques nativos de Drupal:** Ticker de Última Hora, Nube de Etiquetas, Feed de Redes Sociales, Gestor de Publicidad, Newsletter y Selector de Temas Visuales.
  - **Formularios de administración:** Configuración del portal, Redes sociales y Gestión/envío de Newsletter.
- **Tema personalizado:** `web/themes/custom/newscms`
  - Diseño fiel a NewsCMS + cambio instantáneo entre los **5 estilos visuales**: *Institucional NewsCMS*, *Newspaper*, *Digital Magazine*, *Tech Blog (Modo oscuro)* y *Sports News*.
- **Contenido y base de datos (`db/newscms_drupal.sql.gz`):**
  - **12 noticias reales** (10 publicadas, 1 en *Pendiente de revisión*, 1 en *Cambios solicitados*) con sus **imágenes de portada**, **5 categorías**, **14 etiquetas**, **Flujo Editorial**, **2 banners publicitarios**, **4 redes sociales**, **1 comentario aprobado**, **1 suscriptor** y **1 boletín borrador**.
