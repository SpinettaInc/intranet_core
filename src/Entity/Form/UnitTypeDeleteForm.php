<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Form;

use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Delete form for unit types that refuses while units of the type exist.
 */
class UnitTypeDeleteForm extends EntityDeleteForm {

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $count = (int) $this->entityTypeManager->getStorage('intranet_unit')->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', $this->entity->id())
      ->count()
      ->execute();
    if ($count === 0) {
      return parent::buildForm($form, $form_state);
    }
    $form['#title'] = $this->getQuestion();
    $form['description'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->formatPlural(
        $count,
        '%type is used by 1 unit. Delete or change that unit first.',
        '%type is used by @count units. Delete or change those units first.',
        ['%type' => $this->entity->label()],
      ),
    ];
    $form['back'] = [
      '#type' => 'link',
      '#title' => $this->t('Back to the unit types'),
      '#url' => $this->entity->toUrl('collection'),
    ];
    return $form;
  }

}
