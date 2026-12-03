<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Public newsletter subscription form.
 */
class NewsletterSubscribeForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'newscms_newsletter_subscribe_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['correo'] = [
      '#type' => 'email',
      '#title' => $this->t('Correo electrónico'),
      '#title_display' => 'invisible',
      '#placeholder' => $this->t('tu.correo@ejemplo.com'),
      '#required' => TRUE,
      '#attributes' => ['class' => ['newsletter-input']],
    ];

    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Suscribirme'),
      '#attributes' => ['class' => ['boton-buscar', 'newsletter-btn']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $correo = mb_strtolower(trim((string) $form_state->getValue('correo')));
    $db = \Drupal::database();

    $existing = $db->select('newscms_newsletter_subscribers', 's')
      ->fields('s', ['id', 'estado'])
      ->condition('correo', $correo)
      ->execute()
      ->fetchAssoc();

    if ($existing) {
      if ($existing['estado'] === 'activo') {
        $this->messenger()->addStatus($this->t('El correo @mail ya se encuentra suscrito al boletín.', ['@mail' => $correo]));
        return;
      }
      $db->update('newscms_newsletter_subscribers')
        ->fields([
          'estado' => 'activo',
          'fecha_baja' => NULL,
        ])
        ->condition('id', $existing['id'])
        ->execute();
      $this->messenger()->addStatus($this->t('¡Suscripción reactivada correctamente para @mail!', ['@mail' => $correo]));
      return;
    }

    $token = bin2hex(random_bytes(32));
    $db->insert('newscms_newsletter_subscribers')
      ->fields([
        'correo' => $correo,
        'estado' => 'activo',
        'token_baja' => $token,
        'fecha_registro' => time(),
      ])
      ->execute();

    $this->messenger()->addStatus($this->t('¡Gracias por suscribirte! Recibirás nuestros próximos boletines en @mail.', ['@mail' => $correo]));
  }

}
