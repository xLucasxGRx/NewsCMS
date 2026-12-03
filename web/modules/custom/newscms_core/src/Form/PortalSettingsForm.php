<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Portal institutional & visual theme configuration form.
 */
class PortalSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['newscms_core.settings', 'system.site'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'newscms_portal_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('newscms_core.settings');
    $site = $this->config('system.site');

    $form['nombre_portal'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre del portal'),
      '#default_value' => $site->get('name') ?: 'NewsCMS',
      '#required' => TRUE,
    ];

    $form['subtitulo_portal'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subtítulo / Lema institucional'),
      '#default_value' => $site->get('slogan') ?: 'Portal Informativo Universitario — UNSM',
    ];

    $form['correo_contacto'] = [
      '#type' => 'email',
      '#title' => $this->t('Correo de redacción / contacto'),
      '#default_value' => $site->get('mail') ?: 'redaccion@newscms.edu.pe',
      '#required' => TRUE,
    ];

    $form['descripcion_portal'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Descripción del portal'),
      '#default_value' => $config->get('descripcion_portal') ?: '',
    ];

    $form['texto_pie_pagina'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Texto institucional del pie de página'),
      '#default_value' => $config->get('texto_pie_pagina') ?: '',
    ];

    $form['tema_visual'] = [
      '#type' => 'select',
      '#title' => $this->t('Tema visual por defecto del portal'),
      '#description' => $this->t('Define el diseño visual predeterminado de NewsCMS (los usuarios también pueden alternar en vivo desde la barra superior).'),
      '#options' => [
        'default' => $this->t('Institucional NewsCMS (Azul marino y rojo editorial)'),
        'newspaper' => $this->t('Newspaper — Periódico Tradicional (Serif clásico)'),
        'digital_magazine' => $this->t('Digital Magazine — Revista Digital (Editorial cálido)'),
        'tech_blog' => $this->t('Tech Blog — Blog Tecnológico (Modo oscuro cian)'),
        'sports_news' => $this->t('Sports News — Noticias Deportivas (Rojo y negro)'),
      ],
      '#default_value' => $config->get('tema_visual') ?: 'default',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('system.site')
      ->set('name', $form_state->getValue('nombre_portal'))
      ->set('slogan', $form_state->getValue('subtitulo_portal'))
      ->set('mail', $form_state->getValue('correo_contacto'))
      ->save();

    $this->config('newscms_core.settings')
      ->set('descripcion_portal', $form_state->getValue('descripcion_portal'))
      ->set('texto_pie_pagina', $form_state->getValue('texto_pie_pagina'))
      ->set('tema_visual', $form_state->getValue('tema_visual'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
