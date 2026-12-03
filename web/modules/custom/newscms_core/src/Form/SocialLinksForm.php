<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Admin form to manage Social Feed links.
 */
class SocialLinksForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['newscms_core.social'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'newscms_social_links_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $links = $this->config('newscms_core.social')->get('links') ?: [];
    $platforms = ['Facebook', 'Instagram', 'X', 'TikTok'];

    $form['intro'] = [
      '#markup' => '<p>' . $this->t('Configura las redes sociales oficiales que aparecen en el bloque <strong>Feed de Redes Sociales</strong> de NewsCMS.') . '</p>',
    ];

    $form['links'] = ['#tree' => TRUE];

    foreach ($platforms as $idx => $platform) {
      $current = $links[$idx] ?? [
        'plataforma' => $platform,
        'titulo' => '',
        'descripcion' => '',
        'url' => '',
        'visible' => TRUE,
      ];

      $form['links'][$idx] = [
        '#type' => 'details',
        '#title' => $platform,
        '#open' => TRUE,
      ];
      $form['links'][$idx]['plataforma'] = [
        '#type' => 'hidden',
        '#value' => $platform,
      ];
      $form['links'][$idx]['titulo'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Título / Cuenta'),
        '#default_value' => $current['titulo'] ?? '',
      ];
      $form['links'][$idx]['descripcion'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Descripción breve'),
        '#default_value' => $current['descripcion'] ?? '',
      ];
      $form['links'][$idx]['url'] = [
        '#type' => 'url',
        '#title' => $this->t('URL oficial'),
        '#default_value' => $current['url'] ?? '',
      ];
      $form['links'][$idx]['visible'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Visible en el portal'),
        '#default_value' => !empty($current['visible']),
      ];
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $links = array_values($form_state->getValue('links') ?: []);
    $this->config('newscms_core.social')
      ->set('links', $links)
      ->save();

    parent::submitForm($form, $form_state);
  }

}
