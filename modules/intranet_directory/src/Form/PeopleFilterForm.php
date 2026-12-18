<?php

declare(strict_types=1);

namespace Drupal\intranet_directory\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * The search box and unit filter above the people directory.
 *
 * The form is sent with GET so that a search can be bookmarked and shared.
 */
class PeopleFilterForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'intranet_directory_people_filter';
  }

  /**
   * {@inheritdoc}
   *
   * @param array $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param array<int, string> $units
   *   The units that can be chosen, keyed by ID.
   * @param string $name
   *   The name that was searched for.
   * @param int|null $unit
   *   The unit that was chosen.
   */
  public function buildForm(array $form, FormStateInterface $form_state, array $units = [], string $name = '', ?int $unit = NULL): array {
    $form['#method'] = 'get';
    $form['#token'] = FALSE;
    $form['#after_build'][] = [static::class, 'removeInternals'];
    $form['name'] = [
      '#type' => 'search',
      '#title' => $this->t('Name'),
      '#default_value' => $name,
      '#maxlength' => 60,
      '#size' => 30,
    ];
    if ($units !== []) {
      $form['unit'] = [
        '#type' => 'select',
        '#title' => $this->t('Unit'),
        '#description' => $this->t('Includes the units below it.'),
        '#options' => $units,
        '#empty_option' => $this->t('- Any -'),
        '#default_value' => $unit,
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search'),
      // Keep the button out of the address.
      '#name' => '',
    ];
    return $form;
  }

  /**
   * Takes the form's own fields out, so they do not end up in the address.
   */
  public static function removeInternals(array $form): array {
    unset($form['form_id'], $form['form_build_id'], $form['form_token']);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // The page reads the values from the address.
  }

}
