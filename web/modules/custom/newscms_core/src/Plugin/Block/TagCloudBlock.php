<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\taxonomy\Entity\Term;

/**
 * Provides the 'Nube de Etiquetas' block with proportional weights.
 */
#[Block(
  id: 'newscms_nube_etiquetas',
  admin_label: new TranslatableMarkup('NewsCMS: Nube de Etiquetas'),
  category: new TranslatableMarkup('NewsCMS'),
)]
class TagCloudBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $db = \Drupal::database();
    $query = $db->select('node__field_etiquetas', 'fe');
    $query->join('node_field_data', 'n', 'n.nid = fe.entity_id');
    $query->addField('fe', 'field_etiquetas_target_id', 'tid');
    $query->addExpression('COUNT(DISTINCT fe.entity_id)', 'total');
    $query->condition('n.status', 1);
    $query->condition('n.type', 'noticia');
    $query->groupBy('fe.field_etiquetas_target_id');
    $query->orderBy('total', 'DESC');
    $rows = $query->execute()->fetchAllKeyed();

    $tags = [];
    if ($rows) {
      $max = max($rows);
      $min = min($rows);
      $terms = Term::loadMultiple(array_keys($rows));
      foreach ($rows as $tid => $count) {
        if (!isset($terms[$tid])) {
          continue;
        }
        $term = $terms[$tid];
        $ratio = ($max === $min) ? 0.5 : (($count - $min) / ($max - $min));
        $nivel = (int) min(4, max(1, ceil($ratio * 4) ?: 1));
        $tags[] = [
          'id' => (int) $tid,
          'nombre' => $term->label(),
          'url' => '/noticias?etiqueta=' . $tid,
          'conteo' => (int) $count,
          'nivel' => $nivel,
        ];
      }
    }

    return [
      '#theme' => 'newscms_tag_cloud',
      '#tags' => $tags,
      '#cache' => [
        'tags' => ['node_list:noticia', 'taxonomy_term_list:etiquetas'],
      ],
    ];
  }

}
