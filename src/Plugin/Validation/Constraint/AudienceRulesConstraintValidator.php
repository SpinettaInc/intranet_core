<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Entity\TranslatableInterface;
use Drupal\intranet_core\AudienceManager;
use Drupal\intranet_core\AudienceRule;
use Drupal\intranet_core\Plugin\Field\FieldType\AudienceItem;
use Drupal\intranet_core\Plugin\Field\FieldType\AudienceItemList;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the IntranetAudienceRules constraint.
 */
class AudienceRulesConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(
    protected readonly AudienceManager $audienceManager,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(AudienceManager::class),
      $container->get('entity_type.manager'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof AudienceItemList || !$constraint instanceof AudienceRulesConstraint) {
      return;
    }
    // A rule that is stored already and comes back unchanged is accepted as
    // it is: its plugin may be gone, or its target hidden from this user.
    $stored = [];
    $new_translation = FALSE;
    foreach ($this->storedRules($value, $new_translation) as $rule) {
      $stored[$this->key($rule)] = $rule;
    }

    $submitted = [];
    foreach ($value as $delta => $item) {
      if (!$item instanceof AudienceItem || $item->isEmpty()) {
        continue;
      }
      $rule = $item->toRule();
      $submitted[$this->key($rule)] = TRUE;
      if (isset($stored[$this->key($rule)])) {
        continue;
      }
      $message = $this->check($rule, $constraint);
      if ($message !== NULL) {
        $this->context->buildViolation($message, ['%type' => $rule->pluginId])
          ->atPath((string) $delta)
          ->addViolation();
      }
    }

    if ($new_translation) {
      // The rules came over from the language the translation was made
      // from. Leaving one out of a new translation takes nothing away.
      return;
    }
    foreach ($stored as $key => $rule) {
      if (isset($submitted[$key])) {
        continue;
      }
      // A rule can be taken away by somebody who could have added it. One
      // whose type is gone cannot be judged, so that is for administrators.
      $removable = $this->audienceManager->hasDefinition($rule->pluginId)
        ? $this->audienceManager->createInstance($rule->pluginId)->targetAccess($rule)
        : $this->currentUser->hasPermission('administer intranet');
      if (!$removable) {
        $this->context->addViolation($constraint->restrictedChanged);
        return;
      }
    }
  }

  /**
   * Checks one new or changed rule.
   *
   * @return string|null
   *   The violation message, or NULL when the rule is fine.
   */
  protected function check(AudienceRule $rule, AudienceRulesConstraint $constraint): ?string {
    if (strlen($rule->pluginId) > AudienceItem::MAX_PLUGIN_ID || !$this->audienceManager->hasDefinition($rule->pluginId)) {
      return $constraint->unknownType;
    }
    $plugin = $this->audienceManager->createInstance($rule->pluginId);
    if ($plugin->requiresTarget() !== ($rule->targetId !== NULL)) {
      return $constraint->targetMismatch;
    }
    if ($rule->includeDescendants && !$plugin->supportsDescendants()) {
      return $constraint->noDescendants;
    }
    if ($rule->targetId !== NULL && (strlen($rule->targetId) > AudienceItem::MAX_TARGET_ID || !$plugin->targetExists($rule) || !$plugin->targetAccess($rule))) {
      return $constraint->unavailableTarget;
    }
    return NULL;
  }

  /**
   * Gets the rules the field holds in storage.
   *
   * @param \Drupal\intranet_core\Plugin\Field\FieldType\AudienceItemList $items
   *   The submitted field.
   * @param bool $new_translation
   *   Set to TRUE when the field belongs to a translation that is being
   *   added. The rules returned are then those of the language it was made
   *   from, which the form copies into it.
   *
   * @return \Drupal\intranet_core\AudienceRule[]
   *   The stored rules, empty for a new entity.
   */
  protected function storedRules(AudienceItemList $items, bool &$new_translation = FALSE): array {
    $entity = $items->getEntity();
    if ($entity->isNew()) {
      return [];
    }
    $storage = $this->entityTypeManager->getStorage($entity->getEntityTypeId());
    // Compare with the revision that was edited. A draft can hold rules that
    // the default revision does not have yet.
    $revision_id = $entity instanceof RevisionableInterface && $entity->getEntityType()->isRevisionable()
      ? $entity->getLoadedRevisionId()
      : NULL;
    $unchanged = $revision_id && $storage instanceof RevisionableStorageInterface
      ? $storage->loadRevisionUnchanged($revision_id)
      : $storage->loadUnchanged($entity->id());
    if (!$unchanged instanceof FieldableEntityInterface) {
      return [];
    }
    $langcode = $entity->language()->getId();
    if ($unchanged instanceof TranslatableInterface && $unchanged->language()->getId() !== $langcode) {
      if ($unchanged->hasTranslation($langcode)) {
        $unchanged = $unchanged->getTranslation($langcode);
      }
      elseif ($items->getFieldDefinition()->isTranslatable()
        && !($entity instanceof TranslatableInterface && $entity->isDefaultTranslation())) {
        // A translation that is being added. When instead the language of
        // the entity itself was changed, what is stored under the former
        // language is still what the field held.
        // It can be made from any of the existing languages, and the form
        // copies the rules of that one into it.
        $new_translation = TRUE;
        $rules = [];
        foreach (array_keys($unchanged->getTranslationLanguages()) as $existing) {
          $list = $unchanged->getTranslation($existing)->get($items->getName());
          if ($list instanceof AudienceItemList) {
            $rules = array_merge($rules, $list->rules());
          }
        }
        return $rules;
      }
    }
    $stored = $unchanged->get($items->getName());
    return $stored instanceof AudienceItemList ? $stored->rules() : [];
  }

  /**
   * Gets a string that identifies a rule.
   */
  protected function key(AudienceRule $rule): string {
    return implode("\x1f", [$rule->pluginId, $rule->targetId ?? '', (int) $rule->includeDescendants]);
  }

}
