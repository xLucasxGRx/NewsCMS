<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for NewsCMS public portal pages (Portada, Noticias, Archivo, Baja).
 */
class NewsPortalController extends ControllerBase {

  /**
   * Database connection.
   */
  protected Connection $database;

  /**
   * Constructor.
   */
  public function __construct(Connection $database) {
    $this->database = $database;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
    );
  }

  /**
   * Editorial Front Page (/portada).
   */
  public function portada(): array {
    $nids = \Drupal::entityQuery('node')
      ->condition('type', 'noticia')
      ->condition('status', 1)
      ->accessCheck(TRUE)
      ->sort('field_fecha_publicacion', 'DESC')
      ->sort('created', 'DESC')
      ->execute();

    $nodes = $nids ? Node::loadMultiple($nids) : [];
    $all = [];
    foreach ($nodes as $node) {
      $all[] = newscms_core_format_noticia($node);
    }

    // Separate featured vs regular.
    $featured = array_values(array_filter($all, fn($item) => $item['es_destacada']));
    $hero = $featured[0] ?? ($all[0] ?? NULL);
    $hero_id = $hero['id'] ?? 0;

    $destacadas = array_values(array_filter($featured, fn($item) => $item['id'] !== $hero_id));
    if (count($destacadas) < 3) {
      foreach ($all as $item) {
        if ($item['id'] !== $hero_id && !in_array($item['id'], array_column($destacadas, 'id'), TRUE)) {
          $destacadas[] = $item;
        }
        if (count($destacadas) >= 3) {
          break;
        }
      }
    }
    $destacadas = array_slice($destacadas, 0, 3);

    // Latest chronological news (up to 6).
    $ultimas = array_slice($all, 0, 6);

    // Sections by Category taxonomy.
    $cat_tids = \Drupal::entityQuery('taxonomy_term')
      ->condition('vid', 'categorias')
      ->accessCheck(TRUE)
      ->sort('weight', 'ASC')
      ->sort('name', 'ASC')
      ->execute();

    $secciones = [];
    if ($cat_tids) {
      $terms = Term::loadMultiple($cat_tids);
      foreach ($terms as $term) {
        $tid = (int) $term->id();
        $cat_news = array_values(array_filter($all, fn($item) => $item['categoria_id'] === $tid));
        $secciones[] = [
          'id' => $tid,
          'nombre' => $term->label(),
          'descripcion' => strip_tags((string) $term->getDescription()),
          'url' => $term->toUrl()->toString(),
          'noticias' => array_slice($cat_news, 0, 3),
        ];
      }
    }

    return [
      '#theme' => 'newscms_portada',
      '#hero' => $hero,
      '#destacadas' => $destacadas,
      '#secciones' => $secciones,
      '#ultimas' => $ultimas,
      '#cache' => [
        'tags' => ['node_list:noticia', 'taxonomy_term_list:categorias'],
      ],
    ];
  }

  /**
   * Searchable catalog of all news (/noticias).
   */
  public function noticias(Request $request): array {
    $q = trim((string) $request->query->get('q', ''));
    $cat_id = (string) $request->query->get('categoria', '');
    $tag_id = (string) $request->query->get('etiqueta', '');

    $query = \Drupal::entityQuery('node')
      ->condition('type', 'noticia')
      ->condition('status', 1)
      ->accessCheck(TRUE)
      ->sort('field_fecha_publicacion', 'DESC')
      ->sort('created', 'DESC');

    if ($cat_id !== '' && is_numeric($cat_id)) {
      $query->condition('field_categoria', (int) $cat_id);
    }
    if ($tag_id !== '' && is_numeric($tag_id)) {
      $query->condition('field_etiquetas', (int) $tag_id);
    }

    $nids = $query->execute();
    $nodes = $nids ? Node::loadMultiple($nids) : [];

    $items = [];
    foreach ($nodes as $node) {
      $formatted = newscms_core_format_noticia($node);
      if ($q !== '') {
        $haystack = mb_strtolower($formatted['titulo'] . ' ' . $formatted['resumen'] . ' ' . $formatted['categoria']);
        if (!str_contains($haystack, mb_strtolower($q))) {
          continue;
        }
      }
      $items[] = $formatted;
    }

    $categorias = $this->loadVocabularyOptions('categorias');
    $etiquetas = $this->loadVocabularyOptions('etiquetas');

    return [
      '#theme' => 'newscms_noticias',
      '#items' => $items,
      '#categorias' => $categorias,
      '#etiquetas' => $etiquetas,
      '#filtro_q' => $q,
      '#filtro_categoria' => $cat_id,
      '#filtro_etiqueta' => $tag_id,
      '#total' => count($items),
      '#cache' => [
        'contexts' => ['url.query_args'],
        'tags' => ['node_list:noticia'],
      ],
    ];
  }

  /**
   * Historical Archive (/archivo).
   */
  public function archivo(Request $request): array {
    $anio = trim((string) $request->query->get('anio', ''));
    $mes = trim((string) $request->query->get('mes', ''));
    $cat_id = trim((string) $request->query->get('categoria', ''));

    $query = \Drupal::entityQuery('node')
      ->condition('type', 'noticia')
      ->condition('status', 1)
      ->accessCheck(TRUE)
      ->sort('field_fecha_publicacion', 'DESC')
      ->sort('created', 'DESC');

    if ($cat_id !== '' && is_numeric($cat_id)) {
      $query->condition('field_categoria', (int) $cat_id);
    }

    $nids = $query->execute();
    $nodes = $nids ? Node::loadMultiple($nids) : [];

    $items = [];
    $anios_set = [];
    foreach ($nodes as $node) {
      $formatted = newscms_core_format_noticia($node);
      $y = date('Y', $formatted['timestamp']);
      $m = date('m', $formatted['timestamp']);
      $anios_set[$y] = $y;

      if ($anio !== '' && $y !== $anio) {
        continue;
      }
      if ($mes !== '' && $m !== str_pad($mes, 2, '0', STR_PAD_LEFT)) {
        continue;
      }
      $items[] = $formatted;
    }

    rsort($anios_set);

    $meses = [
      '01' => 'Enero',
      '02' => 'Febrero',
      '03' => 'Marzo',
      '04' => 'Abril',
      '05' => 'Mayo',
      '06' => 'Junio',
      '07' => 'Julio',
      '08' => 'Agosto',
      '09' => 'Septiembre',
      '10' => 'Octubre',
      '11' => 'Noviembre',
      '12' => 'Diciembre',
    ];

    return [
      '#theme' => 'newscms_archivo',
      '#items' => $items,
      '#anios' => $anios_set,
      '#meses' => $meses,
      '#categorias' => $this->loadVocabularyOptions('categorias'),
      '#filtro_anio' => $anio,
      '#filtro_mes' => $mes,
      '#filtro_categoria' => $cat_id,
      '#total' => count($items),
      '#cache' => [
        'contexts' => ['url.query_args'],
        'tags' => ['node_list:noticia'],
      ],
    ];
  }

  /**
   * Unsubscribe from Newsletter via token (/newsletter/baja/{token}).
   */
  public function unsubscribe(string $token): array {
    $record = $this->database->select('newscms_newsletter_subscribers', 's')
      ->fields('s', ['id', 'correo', 'estado'])
      ->condition('token_baja', $token)
      ->execute()
      ->fetchAssoc();

    if (!$record) {
      return [
        '#markup' => '<div class="articulo-detalle"><h1>Enlace inválido</h1><p>El token de cancelación no corresponde a ninguna suscripción registrada.</p><p><a href="/" class="boton-buscar">Volver al portal</a></p></div>',
      ];
    }

    if ($record['estado'] !== 'inactivo') {
      $this->database->update('newscms_newsletter_subscribers')
        ->fields([
          'estado' => 'inactivo',
          'fecha_baja' => time(),
        ])
        ->condition('id', $record['id'])
        ->execute();
    }

    $correo = htmlspecialchars($record['correo'], ENT_QUOTES, 'UTF-8');
    return [
      '#markup' => '<div class="articulo-detalle"><h1>Suscripción cancelada</h1><p>El correo <strong>' . $correo . '</strong> ha sido dado de baja del boletín informativo de NewsCMS.</p><p style="margin-top:1.2rem;"><a href="/" class="boton-buscar">Volver a la portada</a></p></div>',
    ];
  }

  /**
   * Helper to load taxonomy terms as id => name array.
   */
  protected function loadVocabularyOptions(string $vid): array {
    $tids = \Drupal::entityQuery('taxonomy_term')
      ->condition('vid', $vid)
      ->accessCheck(TRUE)
      ->sort('weight', 'ASC')
      ->sort('name', 'ASC')
      ->execute();
    if (!$tids) {
      return [];
    }
    $options = [];
    foreach (Term::loadMultiple($tids) as $term) {
      $options[(int) $term->id()] = $term->label();
    }
    return $options;
  }

}
