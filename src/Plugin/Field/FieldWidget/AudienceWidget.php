<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Element;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\AudienceManager;
use Drupal\intranet_core\AudienceRule;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Widget to pick an audience type and its target.
 *
 * Each value is a fieldset that carries the field label, so the controls in
 * it are announced as belonging to the field. The target control of every
 * audience type is in the form; only the one of the chosen type is shown and
 * validated.
 */
#[FieldWidget(
  id: 'intranet_audience_default',
  label: new TranslatableMarkup('Audience'),
  field_types: ['intranet_audience'],
)]
class AudienceWidget extends WidgetBase {

  /**
   * The audience plugin manager.
   */
  protected AudienceManager $audienceManager;

  /**
   * The current user.
   */
  protected AccountInterface $currentUser;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->audienceManager = $container->get(AudienceManager::class);
    $instance->currentUser = $container->get('current_user');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function formMultipleElements(FieldItemListInterface $items, array &$form, FormStateInterface $form_state): array {
    $elements = parent::formMultipleElements($items, $form, $form_state);
    foreach (Element::children($elements) as $delta) {
      // A rule that is kept as it is cannot be removed either.
      if (isset($elements[$delta]['locked'])) {
        unset($elements[$delta]['_actions']);
      }
    }
    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state): array {
    $item = $items[$delta];
    $current_plugin = $item->plugin_id ?? NULL;
    $current_target = $item->target_id ?? NULL;
    $element['#type'] = 'fieldset';

    $plugins = $this->audienceManager->getAll();
    if ($current_plugin !== NULL && $current_plugin !== '') {
      $plugin = $plugins[$current_plugin] ?? NULL;
      $rule = new AudienceRule($current_plugin, $current_target === NULL ? NULL : (string) $current_target);
      if ($plugin === NULL || !$plugin->targetAccess($rule)) {
        // Either the module that provided this kind of audience is gone, or
        // it points at something this editor may not see. The rule is kept
        // exactly as it is, so that saving the form neither reveals the
        // target nor quietly widens who the content is for.
        $element['locked'] = ['#type' => 'value', '#value' => TRUE];
        $element['plugin_id'] = ['#type' => 'value', '#value' => $current_plugin];
        $element['locked_target'] = ['#type' => 'value', '#value' => $current_target];
        $element['locked_descendants'] = [
          '#type' => 'value',
          '#value' => (bool) $item->get('include_descendants')->getValue(),
        ];
        $element['notice'] = [
          '#type' => 'item',
          '#markup' => $plugin === NULL
            ? $this->t('This audience is of a type that is no longer available. It stays the same when you save.')
            : $this->t('This audience is restricted and you cannot change it. It stays the same when you save.'),
        ];
        if ($plugin === NULL && $this->currentUser->hasPermission('administer intranet')) {
          // Nothing can say what this rule meant, so an administrator is
          // the one to decide that it can go.
          $element['locked_remove'] = [
            '#type' => 'checkbox',
            '#title' => $this->t('Remove this audience'),
          ];
        }
        return $element;
      }
    }

    $parents = array_merge($element['#field_parents'], [$items->getName(), $delta, 'plugin_id']);
    $selector = ':input[name="' . array_shift($parents) . '[' . implode('][', $parents) . ']"]';

    $options = [];
    $hierarchical = [];
    foreach ($plugins as $id => $plugin) {
      $options[$id] = $plugin->label();
      if ($plugin->supportsDescendants()) {
        $hierarchical[] = [$selector => ['value' => $id]];
        $hierarchical[] = 'or';
      }
    }
    array_pop($hierarchical);

    $element['plugin_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Audience type'),
      '#options' => $options,
      '#empty_option' => $this->t('- None -'),
      '#default_value' => $current_plugin,
      // On a field with several values an empty first row is fine as long as
      // another row is filled in, which the field itself checks.
      '#required' => !empty($element['#required']) && $this->isSingleValue(),
    ];
    foreach ($plugins as $id => $plugin) {
      $target = $plugin->targetElement($current_plugin === $id && $current_target !== NULL ? (string) $current_target : NULL);
      if ($target !== NULL) {
        $chosen = [$selector => ['value' => $id]];
        $element['target_' . $id] = $target + [
          '#states' => ['visible' => $chosen, 'required' => $chosen],
        ];
      }
    }
    $element['include_descendants'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Include the units below the chosen unit'),
      '#default_value' => (bool) ($item->include_descendants ?? FALSE),
      '#access' => $hierarchical !== [],
      '#states' => ['visible' => $hierarchical],
    ];
    $element['#after_build'][] = [static::class, 'ignoreUnusedTargets'];
    $element['#element_validate'][] = [static::class, 'validateRule'];
    return $element;
  }

  /**
   * Whether the field holds one value only.
   */
  protected function isSingleValue(): bool {
    return $this->fieldDefinition->getFieldStorageDefinition()->getCardinality() === 1;
  }

  /**
   * Leaves the targets of the audience types that were not chosen alone.
   *
   * Whatever was typed into a control that is now hidden must not raise an
   * error that the person cannot see or reach.
   */
  public static function ignoreUnusedTargets(array $element, FormStateInterface $form_state): array {
    $plugin_id = $element['plugin_id']['#value'] ?? '';
    foreach ($element as $key => &$child) {
      if (is_string($key) && str_starts_with($key, 'target_') && is_array($child) && $key !== 'target_' . $plugin_id) {
        static::skipValidation($child);
        $form_state->setValueForElement($child, NULL);
      }
    }
    return $element;
  }

  /**
   * Empties an element and everything in it, and marks it as validated.
   *
   * Children are validated before their parent, so marking the parent alone
   * would not do for a target made of several controls.
   */
  protected static function skipValidation(array &$element): void {
    $element['#value'] = is_array($element['#value'] ?? NULL) ? [] : '';
    $element['#validated'] = TRUE;
    foreach (Element::children($element) as $key) {
      static::skipValidation($element[$key]);
    }
  }

  /**
   * Requires a target when the chosen kind of audience needs one.
   */
  public static function validateRule(array &$element, FormStateInterface $form_state): void {
    $plugin_id = $element['plugin_id']['#value'] ?? '';
    $target_key = 'target_' . $plugin_id;
    if ($plugin_id === '' || !isset($element[$target_key])) {
      return;
    }
    $target = $form_state->getValue($element[$target_key]['#parents']);
    if ($target === NULL || $target === '') {
      $form_state->setError($element[$target_key], new TranslatableMarkup('@field: the @target field is required for this audience type.', [
        '@field' => $element['#title'] ?? '',
        '@target' => $element[$target_key]['#title'] ?? '',
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function massageFormValues(array $values, array $form, FormStateInterface $form_state): array {
    $massaged = [];
    foreach ($values as $delta => $value) {
      $plugin_id = $value['plugin_id'] ?? '';
      if ($plugin_id === '') {
        continue;
      }
      $extra = [
        '_weight' => $value['_weight'] ?? $delta,
        '_original_delta' => $value['_original_delta'] ?? $delta,
      ];
      if (!empty($value['locked_remove'])) {
        continue;
      }
      if (!empty($value['locked']) || !$this->audienceManager->hasDefinition($plugin_id)) {
        $massaged[] = [
          'plugin_id' => $plugin_id,
          'target_id' => $value['locked_target'] ?? NULL,
          'include_descendants' => !empty($value['locked_descendants']),
        ] + $extra;
        continue;
      }
      $plugin = $this->audienceManager->createInstance($plugin_id);
      $target = $value['target_' . $plugin_id] ?? NULL;
      if ($plugin->requiresTarget() && ($target === NULL || $target === '')) {
        // Reported by validateRule(); nothing to store.
        continue;
      }
      $massaged[] = [
        'plugin_id' => $plugin_id,
        'target_id' => $plugin->requiresTarget() ? (string) $target : NULL,
        'include_descendants' => $plugin->supportsDescendants() && !empty($value['include_descendants']),
      ] + $extra;
    }
    return $massaged;
  }

}
