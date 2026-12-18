<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Entity\Handlers;

use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Storage schema for units and positions.
 */
class OrganizationStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getSharedTableFieldSchema(FieldStorageDefinitionInterface $storage_definition, $table_name, array $column_mapping): array {
    $schema = parent::getSharedTableFieldSchema($storage_definition, $table_name, $column_mapping);
    // Synchronization looks records up by the ID they have at the source.
    if ($storage_definition->getName() === 'external_id' && $table_name === $this->storage->getDataTable()) {
      $this->addSharedTableFieldIndex($storage_definition, $schema);
    }
    return $schema;
  }

}
