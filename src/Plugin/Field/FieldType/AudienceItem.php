<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemBase;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\intranet_core\AudienceRule;

/**
 * Stores one audience rule per field value.
 *
 * Rules are stored as plain indexed columns, not as serialized plugin
 * configuration, so they can be joined and filtered in SQL.
 *
 * @property string $plugin_id
 * @property string|null $target_id
 * @property bool $include_descendants
 */
#[FieldType(
  id: 'intranet_audience',
  label: new TranslatableMarkup('Audience'),
  description: new TranslatableMarkup('Who something is meant for: units, roles or named people.'),
  default_widget: 'intranet_audience_default',
  default_formatter: 'intranet_audience_summary',
  list_class: AudienceItemList::class,
)]
class AudienceItem extends FieldItemBase {

  /**
   * The longest plugin ID and target ID that can be stored.
   */
  public const MAX_PLUGIN_ID = 64;
  public const MAX_TARGET_ID = 128;

  /**
   * {@inheritdoc}
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    // The list as a whole is checked by the IntranetAudienceRules
    // constraint; these only keep values within what the columns can hold.
    $properties['plugin_id'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Audience type'))
      ->setRequired(TRUE)
      ->addConstraint('Length', ['max' => self::MAX_PLUGIN_ID]);
    $properties['target_id'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Target'))
      ->addConstraint('Length', ['max' => self::MAX_TARGET_ID]);
    $properties['include_descendants'] = DataDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Include units below'));
    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    return [
      'columns' => [
        'plugin_id' => [
          'type' => 'varchar_ascii',
          'length' => self::MAX_PLUGIN_ID,
        ],
        'target_id' => [
          'type' => 'varchar_ascii',
          'length' => self::MAX_TARGET_ID,
        ],
        'include_descendants' => [
          'type' => 'int',
          'size' => 'tiny',
        ],
      ],
      'indexes' => [
        'rule' => ['plugin_id', 'target_id'],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function generateSampleValue(FieldDefinitionInterface $field_definition): array {
    return ['plugin_id' => 'authenticated', 'target_id' => NULL, 'include_descendants' => FALSE];
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(): void {
    parent::preSave();
    // Store one form of "no target" and of "not including what is below".
    $target_id = $this->get('target_id')->getValue();
    $this->set('target_id', $target_id === NULL || $target_id === '' ? NULL : (string) $target_id);
    $this->set('include_descendants', (bool) $this->get('include_descendants')->getValue());
  }

  /**
   * {@inheritdoc}
   */
  public static function mainPropertyName(): string {
    return 'plugin_id';
  }

  /**
   * {@inheritdoc}
   */
  public function isEmpty(): bool {
    $plugin_id = $this->get('plugin_id')->getValue();
    return $plugin_id === NULL || $plugin_id === '';
  }

  /**
   * Gets this value as an audience rule.
   */
  public function toRule(): AudienceRule {
    $target_id = $this->get('target_id')->getValue();
    return new AudienceRule(
      (string) $this->get('plugin_id')->getValue(),
      $target_id === NULL || $target_id === '' ? NULL : (string) $target_id,
      (bool) $this->get('include_descendants')->getValue(),
    );
  }

}
