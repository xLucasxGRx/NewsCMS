<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\Entity\Node;

/**
 * Provides the 'Ticker de Última Hora' block.
 */
#[Block(
  id: 'newscms_ticker_ultima_hora',
  admin_label: new TranslatableMarkup('NewsCMS: Ticker de Última Hora'),
  category: new TranslatableMarkup('NewsCMS'),
)]
class BreakingNewsTickerBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $nids = \Drupal::entityQuery('node')
      ->condition('type', 'noticia')
      ->condition('status', 1)
      ->condition('field_ultima_hora', 1)
      ->accessCheck(TRUE)
      ->sort('field_fecha_publicacion', 'DESC')
      ->range(0, 8)
      ->execute();

    $items = [];
    if ($nids) {
      foreach (Node::loadMultiple($nids) as $node) {
        $items[] = [
          'titulo' => $node->label(),
          'url' => $node->toUrl()->toString(),
        ];
      }
    }

    return [
      '#theme' => 'newscms_ticker',
      '#items' => $items,
      '#cache' => [
        'tags' => ['node_list:noticia'],
      ],
    ];
  }

}
