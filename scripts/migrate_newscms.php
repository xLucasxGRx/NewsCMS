<?php

/**
 * @file
 * Provisioning and full migration script from legacy NewsCMS (Grupo 5)
 * to Drupal 11 + Drupal AI (Google Gemini).
 *
 * Run via: ddev drush scr scripts/migrate_newscms.php
 */

use Drupal\block\Entity\Block;
use Drupal\comment\Entity\Comment;
use Drupal\comment\Plugin\Field\FieldType\CommentItemInterface;
use Drupal\editor\Entity\Editor;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\key\Entity\Key;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\pathauto\Entity\PathautoPattern;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\workflows\Entity\Workflow;

echo "=== Iniciando migración completa de NewsCMS a Drupal 11 + IA ===\n";

// -----------------------------------------------------------------------------
// 1. Configuración institucional del sitio y de NewsCMS
// -----------------------------------------------------------------------------
\Drupal::configFactory()->getEditable('system.site')
  ->set('name', 'NewsCMS')
  ->set('slogan', 'Portal Informativo Universitario — UNSM')
  ->set('mail', 'redaccion@newscms.edu.pe')
  ->set('page.front', '/portada')
  ->save();

\Drupal::configFactory()->getEditable('newscms_core.settings')
  ->set('descripcion_portal', 'Medio digital universitario con cobertura de actualidad académica, tecnología, investigación, economía regional, deportes y cultura.')
  ->set('texto_pie_pagina', 'Portal periodístico universitario con flujo de redacción, revisión editorial, taxonomías, complementos modulares, temas visuales e Inteligencia Artificial.')
  ->set('tema_visual', 'default')
  ->save();

\Drupal::configFactory()->getEditable('newscms_core.social')
  ->set('links', [
    [
      'plataforma' => 'Facebook',
      'titulo' => 'UNSM Página Oficial',
      'descripcion' => 'Comunicados académicos, transmisiones en vivo y agenda institucional.',
      'url' => 'https://www.facebook.com/unsm.edu.pe',
      'visible' => TRUE,
    ],
    [
      'plataforma' => 'Instagram',
      'titulo' => '@unsm.oficial',
      'descripcion' => 'Fotoperiodismo del campus, vida universitaria y cobertura cultural.',
      'url' => 'https://www.instagram.com/',
      'visible' => TRUE,
    ],
    [
      'plataforma' => 'X',
      'titulo' => '@NewsCMS_UNSM',
      'descripcion' => 'Alertas informativas en tiempo real y titulares de última hora.',
      'url' => 'https://x.com/',
      'visible' => TRUE,
    ],
    [
      'plataforma' => 'TikTok',
      'titulo' => '@unsm.universidad',
      'descripcion' => 'Resúmenes en video de ciencia, deportes y proyectos estudiantiles.',
      'url' => 'https://www.tiktok.com/',
      'visible' => TRUE,
    ],
  ])
  ->save();
echo "[OK] Configuración institucional y redes sociales guardadas.\n";

// -----------------------------------------------------------------------------
// 2. Taxonomías: Categorías y Etiquetas
// -----------------------------------------------------------------------------
if (!Vocabulary::load('categorias')) {
  Vocabulary::create([
    'vid' => 'categorias',
    'name' => 'Categorías',
    'description' => 'Secciones editoriales principales del portal NewsCMS.',
  ])->save();
}

if (!Vocabulary::load('etiquetas')) {
  Vocabulary::create([
    'vid' => 'etiquetas',
    'name' => 'Etiquetas',
    'description' => 'Etiquetas temáticas transversales para la nube de etiquetas y búsqueda.',
  ])->save();
}

$categorias_seed = [
  1 => ['Actualidad', 'Noticias de interés general y acontecimientos recientes.'],
  2 => ['Tecnología', 'Avances tecnológicos, software, innovación y ciencia.'],
  3 => ['Deportes', 'Información sobre competencias, resultados y disciplinas deportivas.'],
  4 => ['Economía', 'Finanzas, mercados, emprendimiento y desarrollo económico.'],
  5 => ['Entretenimiento', 'Cultura, cine, música y espectáculos.'],
];

$cat_map = [];
foreach ($categorias_seed as $legacy_id => [$name, $desc]) {
  $existing = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
    'vid' => 'categorias',
    'name' => $name,
  ]);
  if ($existing) {
    $term = reset($existing);
  }
  else {
    $term = Term::create([
      'vid' => 'categorias',
      'name' => $name,
      'description' => $desc,
      'weight' => $legacy_id,
    ]);
    $term->save();
  }
  $cat_map[$legacy_id] = (int) $term->id();
}

$etiquetas_seed = [
  1 => 'Inteligencia Artificial',
  2 => 'Investigación',
  3 => 'UNSM',
  4 => 'Ciberseguridad',
  5 => 'Software Libre',
  6 => 'Acreditación',
  7 => 'Becas y Movilidad',
  8 => 'Sostenibilidad',
  9 => 'Deporte Universitario',
  10 => 'Bioeconomía',
  11 => 'Emprendimiento',
  12 => 'Cultura Amazónica',
  13 => 'Robótica',
  14 => 'Transformación Digital',
];

$tag_map = [];
foreach ($etiquetas_seed as $legacy_id => $name) {
  $existing = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
    'vid' => 'etiquetas',
    'name' => $name,
  ]);
  if ($existing) {
    $term = reset($existing);
  }
  else {
    $term = Term::create([
      'vid' => 'etiquetas',
      'name' => $name,
      'weight' => $legacy_id,
    ]);
    $term->save();
  }
  $tag_map[$legacy_id] = (int) $term->id();
}
echo "[OK] Taxonomías creadas (" . count($cat_map) . " categorías, " . count($tag_map) . " etiquetas).\n";

// -----------------------------------------------------------------------------
// 3. Tipos de Contenido: Noticia y Anuncio Publicitario + Campos
// -----------------------------------------------------------------------------
$ensure_field = function (string $bundle, string $field_name, string $type, string $label, array $storage_settings = [], array $field_settings = [], int $cardinality = 1, bool $required = FALSE, mixed $default_value = NULL): void {
  if (!FieldStorageConfig::loadByName('node', $field_name)) {
    FieldStorageConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'type' => $type,
      'cardinality' => $cardinality,
      'settings' => $storage_settings,
    ])->save();
  }
  if (!FieldConfig::loadByName('node', $bundle, $field_name)) {
    $config = [
      'field_name' => $field_name,
      'entity_type' => 'node',
      'bundle' => $bundle,
      'label' => $label,
      'required' => $required,
      'settings' => $field_settings,
    ];
    if ($default_value !== NULL) {
      $config['default_value'] = $default_value;
    }
    FieldConfig::create($config)->save();
  }
};

// Content Type: noticia
if (!NodeType::load('noticia')) {
  $type = NodeType::create([
    'type' => 'noticia',
    'name' => 'Noticia',
    'description' => 'Artículo periodístico universitario con categoría, etiquetas, portada, flujo editorial y comentarios.',
    'new_revision' => TRUE,
  ]);
  $type->save();
}

$ensure_field('noticia', 'body', 'text_with_summary', 'Contenido editorial', [], ['display_summary' => FALSE]);
$ensure_field('noticia', 'field_resumen', 'string_long', 'Resumen / Bajada');
$ensure_field('noticia', 'field_imagen', 'image', 'Imagen de portada', [], [
  'file_directory' => 'newscms/portadas',
  'file_extensions' => 'png gif jpg jpeg webp',
  'alt_field' => TRUE,
  'alt_field_required' => FALSE,
]);
$ensure_field('noticia', 'field_categoria', 'entity_reference', 'Categoría', ['target_type' => 'taxonomy_term'], [
  'handler' => 'default:taxonomy_term',
  'handler_settings' => ['target_bundles' => ['categorias' => 'categorias']],
], 1, TRUE);
$ensure_field('noticia', 'field_etiquetas', 'entity_reference', 'Etiquetas', ['target_type' => 'taxonomy_term'], [
  'handler' => 'default:taxonomy_term',
  'handler_settings' => ['target_bundles' => ['etiquetas' => 'etiquetas'], 'auto_create' => TRUE],
], -1, FALSE);
$ensure_field('noticia', 'field_destacada', 'boolean', 'Noticia destacada en portada', [], ['on_label' => 'Sí', 'off_label' => 'No']);
$ensure_field('noticia', 'field_ultima_hora', 'boolean', 'Mostrar en Ticker de Última Hora', [], ['on_label' => 'Sí', 'off_label' => 'No']);
$ensure_field('noticia', 'field_fecha_publicacion', 'datetime', 'Fecha de publicación', ['datetime_type' => 'datetime']);
$ensure_field('noticia', 'field_comentarios', 'comment', 'Comentarios de lectores', ['comment_type' => 'comment'], [
  'default_mode' => 1,
  'per_page' => 25,
  'anonymous' => 2,
  'form_location' => TRUE,
  'preview' => 0,
], 1, FALSE, [['status' => CommentItemInterface::OPEN]]);

// Form & View display for noticia
$display_repo = \Drupal::service('entity_display.repository');
$form_display = $display_repo->getFormDisplay('node', 'noticia', 'default');
$form_display
  ->setComponent('title', ['type' => 'string_textfield', 'weight' => 0])
  ->setComponent('field_categoria', ['type' => 'options_select', 'weight' => 1])
  ->setComponent('field_resumen', ['type' => 'string_textarea', 'weight' => 2, 'settings' => ['rows' => 3]])
  ->setComponent('field_imagen', ['type' => 'image_image', 'weight' => 3])
  ->setComponent('body', ['type' => 'text_textarea_with_summary', 'weight' => 4])
  ->setComponent('field_etiquetas', ['type' => 'entity_reference_autocomplete_tags', 'weight' => 5])
  ->setComponent('field_destacada', ['type' => 'boolean_checkbox', 'weight' => 6])
  ->setComponent('field_ultima_hora', ['type' => 'boolean_checkbox', 'weight' => 7])
  ->setComponent('field_fecha_publicacion', ['type' => 'datetime_default', 'weight' => 8])
  ->setComponent('field_comentarios', ['type' => 'comment_default', 'weight' => 9])
  ->setComponent('moderation_state', ['type' => 'moderation_state_default', 'weight' => 10])
  ->save();

$view_display = $display_repo->getViewDisplay('node', 'noticia', 'default');
$view_display
  ->setComponent('body', ['label' => 'hidden', 'type' => 'text_default', 'weight' => 1])
  ->setComponent('field_comentarios', ['label' => 'above', 'type' => 'comment_default', 'weight' => 10])
  ->removeComponent('field_resumen')
  ->removeComponent('field_imagen')
  ->removeComponent('field_categoria')
  ->removeComponent('field_etiquetas')
  ->removeComponent('field_destacada')
  ->removeComponent('field_ultima_hora')
  ->removeComponent('field_fecha_publicacion')
  ->save();

// Content Type: anuncio
if (!NodeType::load('anuncio')) {
  NodeType::create([
    'type' => 'anuncio',
    'name' => 'Anuncio Publicitario',
    'description' => 'Banner promocional institucional gestionado por el bloque Gestor de Publicidad.',
  ])->save();
}
$ensure_field('anuncio', 'field_descripcion', 'string_long', 'Descripción');
$ensure_field('anuncio', 'field_imagen_anuncio', 'image', 'Banner / Imagen', [], [
  'file_directory' => 'newscms/publicidad',
  'file_extensions' => 'png gif jpg jpeg webp',
  'alt_field' => TRUE,
  'alt_field_required' => FALSE,
]);
$ensure_field('anuncio', 'field_enlace', 'link', 'Enlace de destino', [], ['link_type' => 16, 'title' => 0]);
$ensure_field('anuncio', 'field_visible', 'boolean', 'Visible en el portal', [], ['on_label' => 'Sí', 'off_label' => 'No'], 1, FALSE, [['value' => 1]]);

$ad_form = $display_repo->getFormDisplay('node', 'anuncio', 'default');
$ad_form
  ->setComponent('title', ['type' => 'string_textfield', 'weight' => 0])
  ->setComponent('field_descripcion', ['type' => 'string_textarea', 'weight' => 1, 'settings' => ['rows' => 2]])
  ->setComponent('field_imagen_anuncio', ['type' => 'image_image', 'weight' => 2])
  ->setComponent('field_enlace', ['type' => 'link_default', 'weight' => 3])
  ->setComponent('field_visible', ['type' => 'boolean_checkbox', 'weight' => 4])
  ->save();

echo "[OK] Tipos de contenido 'Noticia' y 'Anuncio Publicitario' configurados.\n";

// -----------------------------------------------------------------------------
// 4. Patrones Pathauto (URLs amigables)
// -----------------------------------------------------------------------------
if (!PathautoPattern::load('noticia_alias')) {
  PathautoPattern::create([
    'id' => 'noticia_alias',
    'label' => 'Noticias NewsCMS',
    'type' => 'canonical_entities:node',
    'pattern' => '/noticia/[node:title]',
    'selection_criteria' => [
      'noticia_bundle' => [
        'id' => 'entity_bundle:node',
        'negate' => FALSE,
        'context_mapping' => ['node' => 'node'],
        'bundles' => ['noticia' => 'noticia'],
      ],
    ],
  ])->save();
}
if (!PathautoPattern::load('categoria_alias')) {
  PathautoPattern::create([
    'id' => 'categoria_alias',
    'label' => 'Categorías NewsCMS',
    'type' => 'canonical_entities:taxonomy_term',
    'pattern' => '/categoria/[term:name]',
    'selection_criteria' => [
      'cat_bundle' => [
        'id' => 'entity_bundle:taxonomy_term',
        'negate' => FALSE,
        'context_mapping' => ['taxonomy_term' => 'taxonomy_term'],
        'bundles' => ['categorias' => 'categorias'],
      ],
    ],
  ])->save();
}
echo "[OK] Patrones Pathauto creados.\n";

// -----------------------------------------------------------------------------
// 5. Flujo Editorial (Workflows + Content Moderation)
// -----------------------------------------------------------------------------
$workflow = Workflow::load('flujo_editorial_newscms');
if (!$workflow) {
  $workflow = Workflow::create([
    'id' => 'flujo_editorial_newscms',
    'label' => 'Flujo Editorial NewsCMS',
    'type' => 'content_moderation',
    'type_settings' => [
      'states' => [
        'draft' => [
          'label' => 'Borrador',
          'published' => FALSE,
          'default_revision' => FALSE,
          'weight' => 0,
        ],
        'pendiente_revision' => [
          'label' => 'Pendiente de revisión',
          'published' => FALSE,
          'default_revision' => FALSE,
          'weight' => 1,
        ],
        'cambios_solicitados' => [
          'label' => 'Cambios solicitados',
          'published' => FALSE,
          'default_revision' => FALSE,
          'weight' => 2,
        ],
        'published' => [
          'label' => 'Publicada',
          'published' => TRUE,
          'default_revision' => TRUE,
          'weight' => 3,
        ],
        'archivada' => [
          'label' => 'Archivada',
          'published' => FALSE,
          'default_revision' => TRUE,
          'weight' => 4,
        ],
      ],
      'transitions' => [
        'guardar_borrador' => [
          'label' => 'Guardar borrador',
          'from' => ['draft', 'cambios_solicitados', 'published'],
          'to' => 'draft',
          'weight' => 0,
        ],
        'enviar_revision' => [
          'label' => 'Enviar a revisión editorial',
          'from' => ['draft', 'cambios_solicitados'],
          'to' => 'pendiente_revision',
          'weight' => 1,
        ],
        'solicitar_correcciones' => [
          'label' => 'Solicitar correcciones',
          'from' => ['pendiente_revision', 'published'],
          'to' => 'cambios_solicitados',
          'weight' => 2,
        ],
        'aprobar_publicar' => [
          'label' => 'Aprobar y publicar',
          'from' => ['draft', 'pendiente_revision', 'cambios_solicitados', 'published', 'archivada'],
          'to' => 'published',
          'weight' => 3,
        ],
        'archivar' => [
          'label' => 'Archivar noticia',
          'from' => ['published', 'draft'],
          'to' => 'archivada',
          'weight' => 4,
        ],
      ],
      'entity_types' => [
        'node' => ['noticia'],
      ],
      'default_moderation_state' => 'draft',
    ],
  ]);
  $workflow->save();
}
echo "[OK] Flujo editorial NewsCMS (5 estados) configurado.\n";

// -----------------------------------------------------------------------------
// 6. Roles, Permisos y Usuarios editoriales
// -----------------------------------------------------------------------------
$ensure_role = function (string $id, string $label, array $perms): void {
  $role = Role::load($id) ?: Role::create(['id' => $id, 'label' => $label]);
  foreach ($perms as $p) {
    $role->grantPermission($p);
  }
  $role->save();
};

$ensure_role('editor', 'Editor General', [
  'access content',
  'access content overview',
  'access toolbar',
  'view the administration theme',
  'create noticia content',
  'edit own noticia content',
  'edit any noticia content',
  'delete any noticia content',
  'create anuncio content',
  'edit any anuncio content',
  'view any unpublished content',
  'view latest version',
  'use flujo_editorial_newscms transition guardar_borrador',
  'use flujo_editorial_newscms transition enviar_revision',
  'use flujo_editorial_newscms transition solicitar_correcciones',
  'use flujo_editorial_newscms transition aprobar_publicar',
  'use flujo_editorial_newscms transition archivar',
  'create terms in categorias',
  'edit terms in categorias',
  'delete terms in categorias',
  'create terms in etiquetas',
  'edit terms in etiquetas',
  'delete terms in etiquetas',
  'administer comments',
  'post comments',
  'skip comment approval',
  'use text format full_html',
  'use text format basic_html',
  'administer newscms',
  'access ai content suggestion tools',
  'use ai ckeditor',
]);

$ensure_role('redactor', 'Redactor Universitario', [
  'access content',
  'access content overview',
  'access toolbar',
  'view the administration theme',
  'create noticia content',
  'edit own noticia content',
  'view own unpublished content',
  'view latest version',
  'use flujo_editorial_newscms transition guardar_borrador',
  'use flujo_editorial_newscms transition enviar_revision',
  'use text format full_html',
  'use text format basic_html',
  'post comments',
  'access ai content suggestion tools',
  'use ai ckeditor',
]);

// Allow anonymous & authenticated to read and post comments (moderated for anon).
$anon = Role::load('anonymous');
if ($anon) {
  $anon->grantPermission('access content');
  $anon->grantPermission('access comments');
  $anon->grantPermission('post comments');
  $anon->save();
}
$auth = Role::load('authenticated');
if ($auth) {
  $auth->grantPermission('access content');
  $auth->grantPermission('access comments');
  $auth->grantPermission('post comments');
  $auth->save();
}

// Users
$admin_user = User::load(1);
if ($admin_user) {
  $admin_user->setEmail('admin@newscms.test');
  $admin_user->save();
}

$ensure_user = function (string $name, string $mail, string $pass, string $role): int {
  $found = \Drupal::entityTypeManager()->getStorage('user')->loadByProperties(['name' => $name]);
  if ($found) {
    return (int) reset($found)->id();
  }
  $u = User::create([
    'name' => $name,
    'mail' => $mail,
    'pass' => $pass,
    'status' => 1,
    'roles' => [$role],
  ]);
  $u->save();
  return (int) $u->id();
};

$uid_admin = 1;
$uid_editor = $ensure_user('editor', 'editor@newscms.test', 'Editor2026!', 'editor');
$uid_redactor = $ensure_user('redactor', 'redactor@newscms.test', 'Redactor2026!', 'redactor');
$user_map = [1 => $uid_admin, 2 => $uid_editor, 3 => $uid_redactor];
echo "[OK] Roles y usuarios editoriales configurados (admin, editor, redactor).\n";

// -----------------------------------------------------------------------------
// 7. Migración de Archivos, 12 Noticias, 1 Comentario, 2 Anuncios, Newsletter
// -----------------------------------------------------------------------------
$ensure_file = function (string $uri): ?int {
  $existing = \Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['uri' => $uri]);
  if ($existing) {
    return (int) reset($existing)->id();
  }
  $real_path = \Drupal::service('file_system')->realpath($uri);
  if (!$real_path || !file_exists($real_path)) {
    return NULL;
  }
  $file = File::create([
    'uri' => $uri,
    'status' => 1,
    'uid' => 1,
  ]);
  $file->save();
  return (int) $file->id();
};

$noticias_data = [
  [
    'legacy_id' => 1,
    'titulo' => 'UNSM inaugura Laboratorio de Inteligencia Artificial y Cómputo Científico para proyectos amazónicos',
    'resumen' => 'El nuevo centro cuenta con servidores GPU de alto rendimiento para entrenar modelos de visión computacional aplicados al monitoreo ambiental, agricultura de precisión y salud pública en San Martín.',
    'contenido' => '<h2>Infraestructura de vanguardia para la investigación regional</h2><p>La <strong>Universidad Nacional de San Martín (UNSM)</strong> puso en marcha su nuevo Laboratorio de Inteligencia Artificial y Cómputo Científico, diseñado para impulsar tesis de pregrado, posgrado y proyectos multidisciplinarios con impacto directo en la Amazonía peruana.</p><p>El equipamiento incorpora estaciones de trabajo aceleradas por GPU y un clúster local configurado sobre <em>software libre</em>, lo que permite procesar imágenes satelitales, series climáticas y grandes volúmenes de datos genómicos sin depender de servicios externos costosos.</p><h3>Líneas prioritarias de trabajo</h3><ul><li>Detección temprana de plagas en cultivos de café, cacao y arroz mediante redes neuronales convolucionales.</li><li>Modelos predictivos de caudales e inundaciones en las cuencas del río Mayo y Huallaga.</li><li>Asistentes de procesamiento de lenguaje natural para lenguas originarias y documentación académica.</li></ul><p>Durante la ceremonia de apertura, la comisión académica anunció que los semilleros estudiantiles tendrán acceso programado a los nodos de cómputo desde este semestre.</p>',
    'cat' => 2, 'autor' => 1, 'img' => 'public://newscms/portadas/portada_ia_laboratorio.png',
    'estado' => 'published', 'destacada' => 1, 'ultima_hora' => 1, 'fecha' => '2026-11-19T09:30:00',
    'tags' => [1, 2, 3, 5, 14],
  ],
  [
    'legacy_id' => 2,
    'titulo' => 'Consejo Universitario aprueba programa de becas de movilidad e intercambio internacional 2026',
    'resumen' => 'Estudiantes de alto rendimiento podrán cursar un semestre académico en universidades aliadas de América Latina y Europa con cobertura integral de pasajes y manutención.',
    'contenido' => '<h2>Convocatoria abierta para todas las facultades</h2><p>El Consejo Universitario aprobó por unanimidad el reglamento y presupuesto del <strong>Programa de Movilidad Estudiantil e Investigación 2026</strong>, orientado a fortalecer la acreditación institucional y la presencia internacional de nuestros futuros profesionales.</p><p>La convocatoria contempla 35 plazas financiadas para estancias semestrales y pasantías cortas en laboratorios acreditados del extranjero.</p><h3>Requisitos principales de postulación</h3><ol><li>Pertenecer al quinto o tercio superior de su escuela profesional y haber completado al menos el sexto ciclo.</li><li>Presentar una carta de aval de un docente investigador y un plan de convalidación de asignaturas.</li><li>Acreditar competencia lectora en un segundo idioma según la universidad de destino.</li></ol><p>Las inscripciones digitales estarán habilitadas a través de la plataforma académica hasta el cierre del presente trimestre.</p>',
    'cat' => 1, 'autor' => 2, 'img' => 'public://newscms/portadas/portada_acreditacion_unsm.png',
    'estado' => 'published', 'destacada' => 1, 'ultima_hora' => 1, 'fecha' => '2026-11-19T08:45:00',
    'tags' => [2, 3, 6, 7],
  ],
  [
    'legacy_id' => 3,
    'titulo' => 'Equipo de Robótica Autónoma clasifica a la final nacional con prototipo de rescate forestal',
    'resumen' => 'El vehículo terrestre no tripulado, diseñado por alumnos de Ingeniería de Sistemas y Electrónica, navega terrenos agrestes usando sensores LiDAR y telemetría en tiempo real.',
    'contenido' => '<h2>Ingeniería aplicada a la conservación amazónica</h2><p>El equipo estudiantil de robótica consiguió el primer puesto en la etapa macroregional del <strong>Torneo Nacional de Robótica Autónoma</strong> gracias a un rover todo terreno capaz de operar en zonas boscosas de difícil acceso.</p><p>El prototipo integra navegación autónoma por sensores LiDAR, cámaras térmicas y un módulo de comunicación LoRa de largo alcance que transmite coordenadas de focos de calor sin requerir cobertura celular.</p><h3>Rumbo a la gran final en Lima</h3><p>Durante las pruebas de pista, el robot superó pendientes de 35 grados y obstáculos húmedos en menos de cuatro minutos, obteniendo la calificación técnica más alta del jurado evaluador.</p>',
    'cat' => 2, 'autor' => 3, 'img' => 'public://newscms/portadas/portada_robotica_nacional.png',
    'estado' => 'published', 'destacada' => 1, 'ultima_hora' => 0, 'fecha' => '2026-11-18T18:20:00',
    'tags' => [1, 2, 3, 8, 13],
  ],
  [
    'legacy_id' => 4,
    'titulo' => 'Selección universitaria conquista medalla de oro en los Juegos Regionales Interuniversitarios',
    'resumen' => 'Las delegaciones de atletismo, fútbol y voleibol sumaron catorce preseas para liderar el medallero general del campeonato disputado en Tarapoto.',
    'contenido' => '<h2>Histórica participación deportiva en casa</h2><p>Con un estadio universitario colmado de estudiantes y docentes, la delegación representativa cerró su participación en los <strong>Juegos Regionales Interuniversitarios 2026</strong> en lo más alto del podio general.</p><h3>Resultados destacados de la jornada final</h3><ul><li>Oro en relevos 4x100 metros planos masculino y femenino con nuevo récord regional.</li><li>Campeonato invicto en fútbol universitario tras vencer 2-1 en una intensa final.</li><li>Medalla de oro en voleibol mixto y tres preseas de plata en natación y ajedrez.</li></ul><p>El complejo deportivo universitario albergará el próximo mes el torneo clasificatorio nacional con la presencia de doce universidades invitadas.</p>',
    'cat' => 3, 'autor' => 3, 'img' => 'public://newscms/portadas/portada_deportes_juegos.png',
    'estado' => 'published', 'destacada' => 1, 'ultima_hora' => 1, 'fecha' => '2026-11-18T15:10:00',
    'tags' => [3, 9],
  ],
  [
    'legacy_id' => 5,
    'titulo' => 'Incubadora universitaria impulsa 18 startups de bioeconomía y agroexportación sostenible',
    'resumen' => 'Emprendimientos liderados por egresados y docentes lograron capital semilla para transformar cacao fino, vainilla y derivados amazónicos con trazabilidad digital.',
    'contenido' => '<h2>Innovación productiva con sello regional</h2><p>El programa de incubación de negocios de la universidad presentó los resultados de su cohorte 2026, en la que <strong>18 emprendimientos de base tecnológica y bioeconómica</strong> accedieron a fondos concursables y ruedas de articulación comercial.</p><p>Las iniciativas combinan biotecnología alimentaria, empaques biodegradables y plataformas de trazabilidad para certificar el origen libre de deforestación ante compradores europeos y norteamericanos.</p><h3>Impacto económico en productores locales</h3><p>Según el informe de la incubadora, los proyectos articulan a más de 420 familias productoras del Alto Mayo y Bajo Huallaga, incrementando el valor agregado de la materia prima local.</p>',
    'cat' => 4, 'autor' => 2, 'img' => 'public://newscms/portadas/portada_economia_amazonia.png',
    'estado' => 'published', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-11-17T11:40:00',
    'tags' => [3, 8, 10, 11, 14],
  ],
  [
    'legacy_id' => 6,
    'titulo' => 'Festival Universitario de Cine y Artes Amazónicas reúne más de treinta producciones audiovisuales',
    'resumen' => 'Durante cuatro días, el auditorio central proyectará cortometrajes documentales, muestras fotográficas y conciertos sinfónicos con ingreso libre para la comunidad.',
    'contenido' => '<h2>Identidad, memoria y creación contemporánea</h2><p>La Dirección de Proyección Social y Extensión Cultural inauguró la quinta edición del <strong>Festival Universitario de Cine y Artes Amazónicas</strong>, un espacio dedicado a difundir la producción audiovisual de jóvenes realizadores y colectivos culturales de la región.</p><h3>Programación abierta al público</h3><ul><li>Muestra oficial de cortometrajes documentales sobre biodiversidad, saberes ancestrales y vida urbana.</li><li>Exposición fotográfica interactiva y conversatorios sobre narrativa audiovisual y periodismo cultural.</li><li>Concierto de clausura a cargo del elenco sinfónico y coral universitario.</li></ul>',
    'cat' => 5, 'autor' => 2, 'img' => 'public://newscms/portadas/portada_cultura_sinfonica.png',
    'estado' => 'published', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-11-16T17:00:00',
    'tags' => [3, 12],
  ],
  [
    'legacy_id' => 7,
    'titulo' => 'Facultad de Ingeniería implementa arquitectura de ciberseguridad y autenticación unificada en el campus',
    'resumen' => 'La renovación tecnológica incorpora monitoreo preventivo de red, copias de respaldo cifradas y capacitación en higiene digital para docentes y estudiantes.',
    'contenido' => '<h2>Protección de datos académicos y servicios críticos</h2><p>El equipo técnico de tecnologías de la información completó el despliegue de la nueva arquitectura de <strong>ciberseguridad institucional</strong> que resguarda las aulas virtuales, repositorios de investigación y sistemas de matrícula.</p><p>El proyecto se apoya en herramientas de <em>software libre</em> para detección de intrusiones, segmentación de redes inalámbricas en pabellones y auditoría continua de vulnerabilidades web.</p>',
    'cat' => 2, 'autor' => 1, 'img' => 'public://newscms/portadas/portada_ciberseguridad.png',
    'estado' => 'published', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-11-15T10:15:00',
    'tags' => [3, 4, 5, 14],
  ],
  [
    'legacy_id' => 8,
    'titulo' => 'Instalan estaciones solares de carga y monitoreo ambiental en la ciudad universitaria',
    'resumen' => 'Los módulos fotovoltaicos diseñados por estudiantes brindan energía limpia para dispositivos móviles y registran indicadores de radiación UV y calidad del aire.',
    'contenido' => '<h2>Campus verde y energías renovables</h2><p>Tres nuevas estaciones solares autónomas entraron en funcionamiento en las áreas verdes de la ciudad universitaria como parte del plan de <strong>Campus Sostenible 2026</strong>.</p><p>Además de ofrecer puntos de carga USB y corriente alterna para laptops, cada módulo incorpora sensores IoT que publican en tiempo real el índice de radiación ultravioleta, temperatura y humedad relativa en el portal universitario.</p>',
    'cat' => 1, 'autor' => 3, 'img' => 'public://newscms/portadas/portada_movilidad_solar.png',
    'estado' => 'published', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-10-24T09:00:00',
    'tags' => [2, 3, 8, 14],
  ],
  [
    'legacy_id' => 9,
    'titulo' => 'Observatorio Económico Regional proyecta crecimiento del 6.4% en cadenas de café y cacao tecnificado',
    'resumen' => 'El boletín trimestral elaborado por la Facultad de Ciencias Económicas destaca el dinamismo de las cooperativas que adoptaron riego solar y fermentación controlada.',
    'contenido' => '<h2>Análisis económico del segundo semestre</h2><p>El <strong>Observatorio Económico Regional</strong> presentó su informe de coyuntura productiva, revelando una recuperación sostenida de las exportaciones agroindustriales de San Martín durante el presente año.</p><p>El estudio subraya que la articulación entre investigación universitaria y cooperativas agrarias permitió elevar los puntajes en taza y acceder a mercados especializados con precios diferenciados.</p>',
    'cat' => 4, 'autor' => 2, 'img' => 'public://newscms/portadas/portada_economia_amazonia.png',
    'estado' => 'published', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-09-18T14:30:00',
    'tags' => [2, 8, 10, 11],
  ],
  [
    'legacy_id' => 10,
    'titulo' => 'Complejo deportivo universitario inaugura pista atlética homologada e iluminación LED de bajo consumo',
    'resumen' => 'La renovada infraestructura permitirá entrenamientos nocturnos y competencias oficiales de atletismo, rugby siete y fútbol femenino.',
    'contenido' => '<h2>Impulso al deporte de alta competencia</h2><p>Con el objetivo de brindar condiciones óptimas a las selecciones estudiantiles, se inauguró la renovación integral de la pista atlética sintética y el sistema de iluminación LED de alta eficiencia.</p><p>La obra beneficia a más de cuatro mil estudiantes que participan en las ligas internas de interfacultades y talleres recreativos.</p>',
    'cat' => 3, 'autor' => 3, 'img' => 'public://newscms/portadas/portada_deportes_juegos.png',
    'estado' => 'published', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-08-12T16:45:00',
    'tags' => [3, 8, 9],
  ],
  [
    'legacy_id' => 11,
    'titulo' => 'Biblioteca Central digitaliza colección histórica de investigaciones sobre biodiversidad amazónica',
    'resumen' => 'Más de dos mil tesis y monografías científicas estarán disponibles en acceso abierto con búsqueda de texto completo y metadatos estandarizados.',
    'contenido' => '<h2>Repositorio institucional de acceso abierto</h2><p>El equipo de la Biblioteca Central culminó la primera fase de digitalización del archivo histórico de investigaciones regionales, integrando reconocimiento óptico de caracteres (OCR) y catalogación normalizada.</p><p>El proyecto facilitará la consulta remota para investigadores nacionales e internacionales interesados en la flora, fauna y suelos de la Amazonía alta.</p>',
    'cat' => 1, 'autor' => 3, 'img' => 'public://newscms/portadas/portada_acreditacion_unsm.png',
    'estado' => 'pendiente_revision', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-11-19T12:00:00',
    'tags' => [2, 3, 6, 14],
  ],
  [
    'legacy_id' => 12,
    'titulo' => 'Semillero de programación competitiva prepara maratón regional de algoritmos y estructuras de datos',
    'resumen' => 'El certamen reunirá a equipos de cinco universidades en una jornada intensiva de resolución de problemas con evaluación automatizada.',
    'contenido' => '<h2>Entrenamiento rumbo al circuito latinoamericano</h2><p>Los integrantes del club de algoritmos anunciaron las bases del torneo interuniversitario de programación que se disputará el próximo mes en los laboratorios de cómputo.</p>',
    'cat' => 2, 'autor' => 3, 'img' => 'public://newscms/portadas/portada_ciberseguridad.png',
    'estado' => 'cambios_solicitados', 'destacada' => 0, 'ultima_hora' => 0, 'fecha' => '2026-11-19T13:00:00',
    'tags' => [3, 5, 14],
  ],
];

$first_noticia_nid = NULL;
$migrated_count = 0;
foreach ($noticias_data as $item) {
  $existing = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties([
    'type' => 'noticia',
    'title' => $item['titulo'],
  ]);
  if ($existing) {
    $node = reset($existing);
    if ($item['legacy_id'] === 1) {
      $first_noticia_nid = (int) $node->id();
    }
    continue;
  }

  $fid = $ensure_file($item['img']);
  $tag_targets = [];
  foreach ($item['tags'] as $legacy_tid) {
    if (isset($tag_map[$legacy_tid])) {
      $tag_targets[] = ['target_id' => $tag_map[$legacy_tid]];
    }
  }

  $node = Node::create([
    'type' => 'noticia',
    'title' => $item['titulo'],
    'uid' => $user_map[$item['autor']] ?? 1,
    'status' => $item['estado'] === 'published' ? 1 : 0,
    'moderation_state' => $item['estado'],
    'created' => strtotime($item['fecha']) ?: time(),
    'body' => [
      'value' => $item['contenido'],
      'format' => 'full_html',
    ],
    'field_resumen' => $item['resumen'],
    'field_categoria' => ['target_id' => $cat_map[$item['cat']]],
    'field_etiquetas' => $tag_targets,
    'field_destacada' => $item['destacada'],
    'field_ultima_hora' => $item['ultima_hora'],
    'field_fecha_publicacion' => $item['fecha'],
    'field_comentarios' => [['status' => CommentItemInterface::OPEN]],
  ]);

  if ($fid) {
    $node->set('field_imagen', [
      'target_id' => $fid,
      'alt' => $item['titulo'],
    ]);
  }

  $node->save();
  if ($item['legacy_id'] === 1) {
    $first_noticia_nid = (int) $node->id();
  }
  $migrated_count++;
}
echo "[OK] Noticias migradas: {$migrated_count} nuevas (12 totales en catálogo editorial).\n";

// Seed comment on noticia #1
if ($first_noticia_nid) {
  $existing_comments = \Drupal::entityTypeManager()->getStorage('comment')->loadByProperties([
    'entity_id' => $first_noticia_nid,
    'entity_type' => 'node',
  ]);
  if (!$existing_comments) {
    Comment::create([
      'entity_type' => 'node',
      'entity_id' => $first_noticia_nid,
      'field_name' => 'field_comentarios',
      'comment_type' => 'comment',
      'uid' => 0,
      'name' => 'Lucas GR',
      'mail' => 'ramirezdreck@gmail.com',
      'subject' => 'Gran avance para nuestra facultad',
      'comment_body' => [
        'value' => 'Gran avance para nuestra facultad. El clúster GPU será clave para los proyectos de tesis en visión computacional y análisis ambiental.',
        'format' => 'basic_html',
      ],
      'status' => 1,
    ])->save();
  }
}

// Seed 2 Ad Banners
$anuncios_data = [
  [
    'titulo' => 'Admisión Posgrado UNSM 2026',
    'descripcion' => 'Maestrías en Ingeniería de Software, Ciencia de Datos y Gestión Pública. Inscripciones abiertas.',
    'imagen' => 'public://newscms/publicidad/banner_admision_posgrado.png',
    'enlace' => 'https://unsm.edu.pe',
  ],
  [
    'titulo' => 'Congreso Internacional de TI y Amazonía',
    'descripcion' => 'Ponencias magistrales, talleres de IA y feria de proyectos tecnológicos del 25 al 28 de noviembre.',
    'imagen' => 'public://newscms/publicidad/banner_congreso_ti.png',
    'enlace' => 'https://unsm.edu.pe',
  ],
];

foreach ($anuncios_data as $ad) {
  $existing = \Drupal::entityTypeManager()->getStorage('node')->loadByProperties([
    'type' => 'anuncio',
    'title' => $ad['titulo'],
  ]);
  if ($existing) {
    continue;
  }
  $fid = $ensure_file($ad['imagen']);
  $node = Node::create([
    'type' => 'anuncio',
    'title' => $ad['titulo'],
    'uid' => 1,
    'status' => 1,
    'field_descripcion' => $ad['descripcion'],
    'field_enlace' => ['uri' => $ad['enlace']],
    'field_visible' => 1,
  ]);
  if ($fid) {
    $node->set('field_imagen_anuncio', ['target_id' => $fid, 'alt' => $ad['titulo']]);
  }
  $node->save();
}

// Seed Newsletter subscriber & draft bulletin
$db = \Drupal::database();
$sub_exists = $db->select('newscms_newsletter_subscribers', 's')
  ->fields('s', ['id'])
  ->condition('correo', 'ramirezdreck@gmail.com')
  ->execute()
  ->fetchField();
if (!$sub_exists) {
  $db->insert('newscms_newsletter_subscribers')
    ->fields([
      'correo' => 'ramirezdreck@gmail.com',
      'estado' => 'activo',
      'token_baja' => 'a97cb578fa867658b5a437cb9d9e343079f156979c0b592d326f217ce3c03155',
      'fecha_registro' => strtotime('2026-11-19 14:34:14') ?: time(),
    ])
    ->execute();
}

$bul_exists = $db->select('newscms_newsletter_bulletins', 'b')
  ->fields('b', ['id'])
  ->execute()
  ->fetchField();
if (!$bul_exists) {
  $db->insert('newscms_newsletter_bulletins')
    ->fields([
      'asunto' => 'Resumen Semanal NewsCMS: Nuevo Laboratorio de IA, Becas 2026 y Oro en Juegos Regionales',
      'contenido' => "Bienvenido al boletín semanal de NewsCMS.\n\nEsta semana destacamos la inauguración del Laboratorio de Inteligencia Artificial y Cómputo Científico de la UNSM, la aprobación de 35 becas integrales de movilidad internacional y el campeonato obtenido por nuestra delegación en los Juegos Regionales Interuniversitarios.\n\nRevisa todas las crónicas y convocatorias en nuestro portal oficial.",
      'estado' => 'borrador',
      'fecha_creacion' => time(),
    ])
    ->execute();
}
echo "[OK] Comentario, anuncios publicitarios y newsletter migrados.\n";

// -----------------------------------------------------------------------------
// 8. Configuración completa de Drupal AI + Google Gemini
// -----------------------------------------------------------------------------
if (!Key::load('gemini_api_key')) {
  Key::create([
    'id' => 'gemini_api_key',
    'label' => 'Google Gemini API Key',
    'description' => 'Clave API gratuita de Google AI Studio (https://aistudio.google.com/apikey) para Drupal AI.',
    'key_type' => 'authentication',
    'key_provider' => 'config',
    'key_provider_settings' => [
      'key_value' => getenv('GEMINI_API_KEY') ?: 'PEGA_AQUI_TU_API_KEY_DE_GOOGLE_AI_STUDIO',
    ],
    'key_input' => 'text_field',
  ])->save();
}

\Drupal::configFactory()->getEditable('gemini_provider.settings')
  ->set('api_key', 'gemini_api_key')
  ->save();

$gemini_model = 'models/gemini-2.5-flash';
\Drupal::configFactory()->getEditable('ai.settings')
  ->set('default_providers', [
    'chat' => ['provider_id' => 'gemini', 'model_id' => $gemini_model],
    'chat_with_image_vision' => ['provider_id' => 'gemini', 'model_id' => $gemini_model],
    'chat_with_complex_json' => ['provider_id' => 'gemini', 'model_id' => $gemini_model],
    'chat_with_structured_response' => ['provider_id' => 'gemini', 'model_id' => $gemini_model],
    'chat_with_tools' => ['provider_id' => 'gemini', 'model_id' => $gemini_model],
  ])
  ->save();

// Configure AI Assistant in CKEditor 5 for full_html & basic_html
foreach (['full_html', 'basic_html'] as $format_id) {
  $editor = Editor::load($format_id);
  if ($editor && $editor->getEditor() === 'ckeditor5') {
    $settings = $editor->getSettings();
    $items = $settings['toolbar']['items'] ?? [];
    if (!in_array('aickeditor', $items, TRUE)) {
      $items[] = '|';
      $items[] = 'aickeditor';
      $settings['toolbar']['items'] = $items;
    }
    $settings['plugins']['ai_ckeditor_ai'] = [
      'dialog' => [
        'autoresize' => 'min-width: 600px',
        'height' => '750',
        'width' => '900',
        'dialog_class' => 'ai-ckeditor-modal',
      ],
      'plugins' => [
        'ai_ckeditor_completion' => [
          'enabled' => TRUE,
          'provider' => 'gemini__' . $gemini_model,
        ],
        'ai_ckeditor_summarize' => [
          'enabled' => TRUE,
          'provider' => 'gemini__' . $gemini_model,
        ],
        'ai_ckeditor_spellfix' => [
          'enabled' => TRUE,
          'provider' => 'gemini__' . $gemini_model,
        ],
        'ai_ckeditor_reformat_html' => [
          'enabled' => TRUE,
          'provider' => 'gemini__' . $gemini_model,
        ],
        'ai_ckeditor_modify_prompt' => [
          'enabled' => TRUE,
          'provider' => 'gemini__' . $gemini_model,
        ],
      ],
    ];
    $editor->setSettings($settings);
    $editor->save();
  }
}

// Configure AI Content Suggestions for 'noticia'
$suggestions_cfg = \Drupal::configFactory()->getEditable('ai_content_suggestions.settings');
$suggestions_cfg
  ->set('plugins.title_suggest.enabled', TRUE)
  ->set('plugins.title_suggest.model', 'gemini__' . $gemini_model)
  ->set('plugins.summarise.enabled', TRUE)
  ->set('plugins.summarise.model', 'gemini__' . $gemini_model)
  ->set('plugins.readability.enabled', TRUE)
  ->set('plugins.readability.model', 'gemini__' . $gemini_model)
  ->set('plugins.tone.enabled', TRUE)
  ->set('plugins.tone.model', 'gemini__' . $gemini_model)
  ->set('plugins.taxonomy_suggest.enabled', TRUE)
  ->set('plugins.taxonomy_suggest.model', 'gemini__' . $gemini_model)
  ->set('entity_types.node.bundles', ['noticia' => 'noticia'])
  ->save();

// Create AI Assistant entity for NewsCMS Chatbot
$assistant_storage = \Drupal::entityTypeManager()->getStorage('ai_assistant');
if (!$assistant_storage->load('asistente_newscms')) {
  $assistant = $assistant_storage->create([
    'id' => 'asistente_newscms',
    'label' => 'Asistente Editorial NewsCMS UNSM',
    'description' => 'Asistente virtual con Inteligencia Artificial (Google Gemini) para lectores y redactores del portal NewsCMS de la Universidad Nacional de San Martín.',
    'allow_history' => 'session',
    'instructions' => "Eres el Asistente Virtual de NewsCMS, el portal informativo universitario de la Universidad Nacional de San Martín (UNSM) en Tarapoto, Perú.\nResponde siempre en español claro, cordial y periodístico.\nAyuda a los visitantes a encontrar información sobre las secciones del portal (Actualidad, Tecnología, Deportes, Economía, Entretenimiento), resumir temas de actualidad universitaria, o guiar a los redactores en la redacción de noticias.\nSi no tienes un dato específico actualizado, indícalo con honestidad y sugiere usar el buscador en /noticias o el archivo en /archivo.",
    'system_prompt' => 'Eres el asistente de Inteligencia Artificial oficial del portal NewsCMS UNSM.',
    'assistant_message' => '¡Hola! Soy el Asistente IA de NewsCMS UNSM (impulsado por Google Gemini). ¿En qué te puedo ayudar hoy?',
    'no_results_message' => 'No encontré información exacta sobre eso, pero puedes consultar todas nuestras publicaciones en /noticias.',
    'error_message' => 'El asistente IA requiere configurar una Google Gemini API Key válida en Administración > Configuración > Sistema > Keys (/admin/config/system/keys).',
    'llm_provider' => 'gemini',
    'llm_model' => $gemini_model,
    'llm_configuration' => [],
    'actions_enabled' => [],
    'specific_error_messages' => [],
    'roles' => [],
    'use_function_calling' => FALSE,
  ]);
  $assistant->save();
}
echo "[OK] Drupal AI + Google Gemini + CKEditor 5 AI + Sugerencias IA + Asistente Chatbot configurados.\n";

// -----------------------------------------------------------------------------
// 9. Ubicación de Bloques en el tema 'newscms'
// -----------------------------------------------------------------------------
// Clean default blocks that might clutter our custom theme regions.
$existing_blocks = Block::loadMultiple();
foreach ($existing_blocks as $bid => $blk) {
  if ($blk->getTheme() === 'newscms') {
    $blk->delete();
  }
}

$place_block = function (string $id, string $plugin, string $region, int $weight = 0, array $settings = [], array $visibility = []): void {
  Block::create([
    'id' => $id,
    'theme' => 'newscms',
    'region' => $region,
    'weight' => $weight,
    'plugin' => $plugin,
    'settings' => array_merge([
      'id' => $plugin,
      'label_display' => '0',
    ], $settings),
    'visibility' => $visibility,
    'status' => TRUE,
  ])->save();
};

$place_block('newscms_theme_switcher_block', 'newscms_theme_switcher', 'top_bar', 0);
$place_block('newscms_ticker_block', 'newscms_ticker_ultima_hora', 'breaking_news', 0);
$place_block('newscms_messages', 'system_messages_block', 'highlighted', 0);
$place_block('newscms_local_tasks', 'local_tasks_block', 'highlighted', 1);
$place_block('newscms_main_content', 'system_main_block', 'content', 0);
$place_block('newscms_tag_cloud_block', 'newscms_nube_etiquetas', 'sidebar', 0);
$place_block('newscms_newsletter_block', 'newscms_newsletter', 'sidebar', 1);
$place_block('newscms_ai_chatbot_block', 'ai_deepchat_block', 'sidebar', 2, [
  'label' => 'Asistente IA NewsCMS',
  'label_display' => '0',
  'bot_name' => 'Asistente IA NewsCMS',
  'first_message' => '¡Hola! Soy el Asistente IA de NewsCMS UNSM (Google Gemini). Pregúntame sobre el portal o pídeme ayuda editorial.',
  'placement' => 'bottom-right',
  'width' => '390px',
  'height' => '480px',
  'toggle_state' => 'close',
  'stream' => FALSE,
  'show_copy_icon' => TRUE,
  'chat_processor_plugin' => 'ai_assistant_api_processor',
  'plugin_configuration' => [
    'assistant_id' => 'asistente_newscms',
    'stream_output' => FALSE,
    'verbose_mode' => FALSE,
    'show_structured_results' => FALSE,
  ],
]);
$place_block('newscms_ads_block', 'newscms_gestor_publicidad', 'footer_widgets', 0);
$place_block('newscms_social_block', 'newscms_feed_redes_sociales', 'footer_widgets', 1);

echo "[OK] Todos los bloques NewsCMS y el Chatbot IA fueron ubicados en el tema 'newscms'.\n";
echo "=== ¡Migración completada exitosamente! ===\n";
