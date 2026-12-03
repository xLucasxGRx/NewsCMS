<?php

declare(strict_types=1);

namespace Drupal\newscms_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Admin form to inspect newsletter subscribers and send bulletins.
 */
class NewsletterAdminForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'newscms_newsletter_admin_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $db = \Drupal::database();
    $subscribers = $db->select('newscms_newsletter_subscribers', 's')
      ->fields('s')
      ->orderBy('fecha_registro', 'DESC')
      ->execute()
      ->fetchAll();

    $active_count = count(array_filter($subscribers, fn($s) => $s->estado === 'activo'));

    $form['stats'] = [
      '#markup' => '<p><strong>Suscriptores activos:</strong> ' . $active_count . ' de ' . count($subscribers) . ' registrados. <em>(Los correos enviados en entorno local DDEV se capturan en <a href="https://newscms.ddev.site:8026" target="_blank">Mailpit</a>).</em></p>',
    ];

    $form['compose'] = [
      '#type' => 'details',
      '#title' => $this->t('Redactar y enviar boletín informativo'),
      '#open' => TRUE,
    ];

    $latest_draft = $db->select('newscms_newsletter_bulletins', 'b')
      ->fields('b')
      ->condition('estado', 'borrador')
      ->orderBy('id', 'DESC')
      ->range(0, 1)
      ->execute()
      ->fetchAssoc();

    $form['compose']['asunto'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Asunto del boletín'),
      '#default_value' => $latest_draft['asunto'] ?? '',
      '#required' => TRUE,
    ];

    $form['compose']['contenido'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Contenido del boletín'),
      '#rows' => 8,
      '#default_value' => $latest_draft['contenido'] ?? '',
      '#required' => TRUE,
    ];

    $form['compose']['send'] = [
      '#type' => 'submit',
      '#value' => $this->t('Enviar boletín a suscriptores activos (@n)', ['@n' => $active_count]),
      '#button_type' => 'primary',
    ];

    $rows = [];
    foreach ($subscribers as $sub) {
      $rows[] = [
        $sub->id,
        $sub->correo,
        $sub->estado,
        \Drupal::service('date.formatter')->format((int) $sub->fecha_registro, 'short'),
      ];
    }

    $form['subscribers_table'] = [
      '#type' => 'table',
      '#caption' => $this->t('Lista de suscriptores'),
      '#header' => ['ID', 'Correo', 'Estado', 'Fecha de registro'],
      '#rows' => $rows,
      '#empty' => $this->t('No hay suscriptores registrados aún.'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $asunto = trim((string) $form_state->getValue('asunto'));
    $contenido = trim((string) $form_state->getValue('contenido'));
    $db = \Drupal::database();

    $subscribers = $db->select('newscms_newsletter_subscribers', 's')
      ->fields('s')
      ->condition('estado', 'activo')
      ->execute()
      ->fetchAll();

    $mailManager = \Drupal::service('plugin.manager.mail');
    $langcode = \Drupal::languageManager()->getDefaultLanguage()->getId();
    $sent = 0;

    foreach ($subscribers as $sub) {
      $unsub_url = Url::fromRoute('newscms_core.newsletter_unsubscribe', ['token' => $sub->token_baja], ['absolute' => TRUE])->toString();
      $result = $mailManager->mail('newscms_core', 'newsletter_bulletin', $sub->correo, $langcode, [
        'subject' => $asunto,
        'body' => $contenido,
        'unsubscribe_url' => $unsub_url,
      ]);
      if (!empty($result['result'])) {
        $sent++;
      }
    }

    $db->insert('newscms_newsletter_bulletins')
      ->fields([
        'asunto' => $asunto,
        'contenido' => $contenido,
        'estado' => 'enviado',
        'fecha_creacion' => time(),
        'fecha_envio' => time(),
      ])
      ->execute();

    $this->messenger()->addStatus($this->t('Boletín "@sub" procesado y enviado a @n suscriptores activos.', [
      '@sub' => $asunto,
      '@n' => $sent,
    ]));
  }

}
