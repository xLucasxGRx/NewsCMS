<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides the 'Feed de Redes Sociales' block.
 */
#[Block(
  id: 'newscms_feed_redes_sociales',
  admin_label: new TranslatableMarkup('NewsCMS: Feed de Redes Sociales'),
  category: new TranslatableMarkup('NewsCMS'),
)]
class SocialFeedBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $config = \Drupal::config('newscms_core.social');
    $links = $config->get('links') ?: [];
    $visible_links = array_values(array_filter($links, fn($l) => !empty($l['visible']) && !empty($l['url'])));

    return [
      '#theme' => 'newscms_social_feed',
      '#links' => $visible_links,
      '#cache' => [
        'tags' => ['config:newscms_core.social'],
      ],
    ];
  }

}
