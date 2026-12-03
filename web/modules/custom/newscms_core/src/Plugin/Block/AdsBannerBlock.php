<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\Entity\Node;

/**
 * Provides the 'Gestor de Publicidad' block (up to 3 active ad banners).
 */
#[Block(
  id: 'newscms_gestor_publicidad',
  admin_label: new TranslatableMarkup('NewsCMS: Gestor de Publicidad'),
  category: new TranslatableMarkup('NewsCMS'),
)]
class AdsBannerBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $nids = \Drupal::entityQuery('node')
      ->condition('type', 'anuncio')
      ->condition('status', 1)
      ->condition('field_visible', 1)
      ->accessCheck(TRUE)
      ->sort('created', 'DESC')
      ->range(0, 3)
      ->execute();

    $file_url_gen = \Drupal::service('file_url_generator');
    $ads = [];
    if ($nids) {
      foreach (Node::loadMultiple($nids) as $node) {
        $img_url = '';
        if ($node->hasField('field_imagen_anuncio') && !$node->get('field_imagen_anuncio')->isEmpty()) {
          $file = $node->get('field_imagen_anuncio')->entity;
          if ($file) {
            $img_url = $file_url_gen->generateString($file->getFileUri());
          }
        }
        $enlace = 'https://unsm.edu.pe';
        if ($node->hasField('field_enlace') && !$node->get('field_enlace')->isEmpty()) {
          $enlace = (string) $node->get('field_enlace')->uri;
        }
        $descripcion = '';
        if ($node->hasField('field_descripcion') && !$node->get('field_descripcion')->isEmpty()) {
          $descripcion = (string) $node->get('field_descripcion')->value;
        }
        $ads[] = [
          'titulo' => $node->label(),
          'descripcion' => $descripcion,
          'imagen' => $img_url,
          'enlace' => $enlace,
        ];
      }
    }

    return [
      '#theme' => 'newscms_ads_banner',
      '#ads' => $ads,
      '#cache' => [
        'tags' => ['node_list:anuncio'],
      ],
    ];
  }

}
