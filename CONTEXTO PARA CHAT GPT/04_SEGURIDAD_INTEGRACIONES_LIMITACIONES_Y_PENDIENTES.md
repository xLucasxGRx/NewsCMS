# 04 — Seguridad, Integraciones, Rendimiento, Limitaciones y Pendientes

## 1. Evaluación técnica de seguridad (implementación real)

| Área | Mecanismo implementado | Archivos de respaldo |
|---|---|---|
| **Autenticación y contraseñas** | Hash con `password_hash(..., PASSWORD_DEFAULT)` y verificación con `password_verify()`; longitud mínima de 10 caracteres en creación y restablecimiento; regeneración de ID de sesión (`session_regenerate_id(true)`) tras login exitoso; bloqueo de 60 s tras 5 intentos fallidos por sesión. | `php/iniciar_sesion.php`, `php/usuarios.php` |
| **Sesiones** | `session.use_strict_mode = 1`, cookie `httponly = true`, `samesite = 'Lax'`, verificación en cada solicitud contra `usuarios.estado = 'activo'` (desactivar un usuario revoca inmediatamente su sesión). | `config/seguridad.php` (`iniciarSesionSegura`, `estaAutenticado`) |
| **Protección CSRF** | Token aleatorio de 64 hex (`bin2hex(random_bytes(32))`) almacenado en `$_SESSION['csrf_token']` y verificado con `hash_equals()` en todas las operaciones `POST` autenticadas. | `config/seguridad.php` (`generarTokenCsrf`, `validarTokenCsrf`) |
| **Control de acceso (RBAC)** | Validación obligatoria en backend por rol y por permiso granular (`permisos_roles`) en todos los endpoints `php/*.php` y en `php/admin_vista.php` (401 si no autenticado, 403 si sin permiso). | `config/seguridad.php`, `php/roles_permisos.php`, `php/admin_vista.php`, `php/panel.php` |
| **Protección contra SQL Injection** | Uso consistente de **PDO** con sentencias preparadas reales (`ATTR_EMULATE_PREPARES => false`) en los endpoints PHP. | `config/conexion.php`, `php/*.php` |
| **Protección contra XSS** | En frontend, construcción DOM con `createElement` + `textContent` para textos dinámicos; en backend, sanitización HTML de lista blanca para el cuerpo TinyMCE en `php/noticias.php` y escape XML (`ENT_XML1`) en `php/rss.php`. | `php/noticias.php`, `php/rss.php`, `js/*.js` |
| **Manejo de archivos subidos e instalador ZIP** | Validación de MIME/extensión y tamaño (portadas, banners ≤ 2 MB, ZIP ≤ 5 MB / ≤ 30 archivos / ≤ 10 MB descomprimido); rechazo de path traversal (`..`, rutas absolutas) y extensiones ejecutables (`.php`, `.exe`, `.sh`, etc.); validación CSS anti-`@import`/URLs remotas en temas (`cssEsSeguro`); verificación `realpath()` en eliminación de directorios; bloqueo de ejecución PHP mediante `.htaccess` en `uploads/`, `plugins/`, `temas/`, `config/` y `vendor/phpmailer/`. | `php/complementos.php`, `php/temas.php`, `php/noticias.php`, `php/publicidad.php`, `*/.htaccess` |
| **Protección de rutas y secretos** | `config/seguridad.php` y `php/servicio_correo.php` bloquean acceso directo por HTTP (`403`). `config/.htaccess` protege `config/`. Las credenciales SMTP se exigen estrictamente **fuera del DocumentRoot** (`esRutaFueraDeDocumentRoot()`). | `config/.htaccess`, `php/servicio_correo.php` |
| **Configuración de errores** | Errores PDO registrados con `error_log(...)` devolviendo respuestas JSON genéricas (sin volcar trazas SQL al cliente). | `config/conexion.php`, `php/*.php` |

---

## 2. Integraciones externas

1. **Google OAuth 2.0 + PKCE (`S256`) — Comentarios sociales:**
   - **Archivos:** `php/google_iniciar.php`, `php/google_retorno.php`, `php/google_salir.php`, `config/google_oauth_local.php` (plantilla en `config/google_oauth_local.example.php`).
   - **Funcionamiento:** genera `state` anti-CSRF y `code_verifier`/`code_challenge` PKCE (`S256`), redirige a `accounts.google.com`, valida el intercambio de token y registra/actualiza el visitante en `usuarios_sociales`.
   - **Estado:** código implementado; el flujo externo completo con Google es **NO VERIFICABLE** sin interacción real y credenciales activas.
2. **SMTP / PHPMailer — Boletín informativo (Newsletter):**
   - **Archivos:** `php/servicio_correo.php`, `php/newsletter.php`, `vendor/phpmailer/`, plantilla `config/smtp_local.example.php`.
   - **Funcionamiento:** lee credenciales desde `C:\xampp\newscms_secrets\smtp_local.php` (fuera del DocumentRoot), limita envíos a `NEWSCMS_MAX_ENVIOS_BOLETIN = 25` por lote e inserta enlace individual de baja hacia `baja_newsletter.html?token=...`.
   - **Estado:** código implementado; el envío efectivo hacia servidores SMTP externos es **NO VERIFICABLE** en auditoría de solo lectura.
3. **Redes sociales (`feed_redes_sociales`):**
   - No consume APIs externas (evita dependencia de tokens de terceros); almacena y muestra enlaces verificados HTTPS hacia perfiles/publicaciones en `Facebook`, `Instagram`, `TikTok` y `X`.
4. **TinyMCE 8 (`vendor/tinymce/`):**
   - Totalmente local (sin CDN ni clave API externa).

---

## 3. Rendimiento y caché

- **Caché HTTP controlada:** `admin/.htaccess`, `php/admin_vista.php`, `php/configuracion.php`, `php/temas.php` y `php/panel.php` emiten `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` para evitar vistas obsoletas tras cambios administrativos. Los recursos estáticos usan parámetros de versión (`?v=...`).
- **Navegación administrativa PJAX:** `js/admin_router.js` evita recargar CSS, shell lateral, cabecera y scripts ya cargados en memoria entre módulos de `admin/`, reduciendo tráfico a solicitudes ligeras `Fetch/XHR` hacia `php/admin_vista.php`.
- **Consultas e índices:** las tablas críticas (`noticias`, `actualizaciones_noticias`, `comentarios`, `anuncios`, `enlaces_sociales`, `suscriptores_newsletter`) tienen índices en columnas de filtrado (`estado`, `categoria_id`, `autor_id`, `fecha_publicacion`, `visible`).
- **Imágenes:** se almacenan en `uploads/portadas/` y `uploads/publicidad/` con `loading="lazy"` en galerías de temas; no existe redimensionado/conversión automática a WebP en servidor.

---

## 4. Limitaciones conocidas, dependencias locales y aspectos pendientes

### Problemas / limitaciones comprobadas en el código actual
1. **URLs locales fijas en constantes PHP:** `php/rss.php` (`$urlBase = 'http://localhost:8081/NewsCMS'`) y `php/servicio_correo.php` (`NEWSCMS_URL_BAJA_BASE = 'http://localhost:8081/NewsCMS/baja_newsletter.html'`) tienen el host/puerto local codificado; al desplegar en otro dominio o puerto deberán parametrizarse.
2. **Cookies de sesión sin flag `secure`:** en `config/seguridad.php` (`iniciarSesionSegura()`), `session_set_cookie_params` no activa `secure => true` porque el entorno local opera sobre HTTP (`localhost:8081`). En producción sobre HTTPS convendría activarlo dinámicamente.
3. **Sin bloqueo persistente por IP en login:** el límite de 5 intentos fallidos (`php/iniciar_sesion.php`) se almacena en `$_SESSION`, por lo que reiniciando cookies de sesión puede reiniciarse el contador.
4. **Sin compresión ni redimensionado automático de imágenes:** el servidor valida formato y peso, pero guarda la imagen en su resolución original.
5. **Alcance funcional acotado en algunas vistas:**
   - `noticia.html` no posee bloque dedicado de «Noticias relacionadas» en el diseño base.
   - `admin/revision.html` no posee acción separada de «Rechazo definitivo» (usa «Solicitar cambios»).
   - `admin/configuracion.html` no incluye paneles de configuración de caché, SMTP ni OAuth desde la interfaz web (se configuran por archivos locales seguros).
   - `paquetes_demo/` contiene `Aviso-institucional.zip` y `Tema-institucional.zip` preparados para pruebas manuales, no instalados por diseño.

### Elementos no verificables mediante auditoría de lectura
- Entrega real de correos electrónicos vía Gmail/SMTP desde `php/servicio_correo.php`.
- Flujo interactivo completo de autorización de Google OAuth 2.0 contra `accounts.google.com`.
- Comportamiento bajo alta concurrencia o despliegue en servidor Linux con HTTPS.
