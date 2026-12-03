<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides the 'Newsletter' subscription block.
 */
#[Block(
  id: 'newscms_newsletter',
  admin_label: new TranslatableMarkup('NewsCMS: Newsletter'),
  category: new TranslatableMarkup('NewsCMS'),
)]
class NewsletterBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['newsletter-bloque']],
      'header' => [
        '#markup' => '<div class="newsletter-cabecera"><span class="nube-etiquetas-eyebrow">Boletín Informativo</span><h3 class="nube-etiquetas-titulo">Suscríbete al Newsletter</h3><p class="newsletter-desc">Recibe el resumen semanal de noticias de la UNSM directo en tu correo.</p></div>',
      ],
      'form' => \Drupal::formBuilder()->getForm('\Drupal\newscms_core\Form\NewsletterSubscribeForm'),
    ];
  }

}
