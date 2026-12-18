<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * Add and edit form shared by units, positions and assignments.
 */
class OrganizationEntityForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    // Lets validation notice that somebody else saved in the meantime, so
    // that this form does not put their change back.
    if ($this->entity instanceof EntityChangedInterface && !$this->entity->isNew()) {
      $form['changed'] = ['#type' => 'hidden', '#default_value' => $this->entity->getChangedTime()];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * Units and positions record every change made here as a new revision,
   * unless the person clears the checkbox.
   */
  protected function getNewRevisionDefault(): bool {
    return $this->entity->getEntityType()->isRevisionable();
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int|false {
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('%label has been saved.', ['%label' => $this->entity->label()]));
    $form_state->setRedirectUrl($this->entity->toUrl('collection'));
    return $status;
  }

}
