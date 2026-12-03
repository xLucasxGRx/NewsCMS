<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides the interactive Visual Theme Switcher block.
 */
#[Block(
  id: 'newscms_theme_switcher',
  admin_label: new TranslatableMarkup('NewsCMS: Selector de Temas Visuales'),
  category: new TranslatableMarkup('NewsCMS'),
)]
class ThemeSwitcherBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $default_theme = \Drupal::config('newscms_core.settings')->get('tema_visual') ?: 'default';
    $themes = [
      'default' => 'Institucional NewsCMS',
      'newspaper' => 'Newspaper — Periódico',
      'digital_magazine' => 'Digital Magazine',
      'tech_blog' => 'Tech Blog (Oscuro)',
      'sports_news' => 'Sports News',
    ];

    return [
      '#theme' => 'newscms_theme_switcher',
      '#themes' => $themes,
      '#default_theme' => $default_theme,
      '#cache' => [
        'tags' => ['config:newscms_core.settings'],
      ],
    ];
  }

}
