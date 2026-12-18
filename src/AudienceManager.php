<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\intranet_core\Attribute\IntranetAudience;
use Drupal\intranet_core\Plugin\AudienceInterface;

/**
 * Plugin manager for audience plugins.
 */
class AudienceManager extends DefaultPluginManager {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    parent::__construct('Plugin/IntranetAudience', $namespaces, $module_handler, AudienceInterface::class, IntranetAudience::class);
    $this->alterInfo('intranet_audience_info');
    $this->setCacheBackend($cache_backend, 'intranet_audience_plugins');
  }

  /**
   * Gets every audience plugin, ordered by weight.
   *
   * @return \Drupal\intranet_core\Plugin\AudienceInterface[]
   *   Plugin instances keyed by plugin ID.
   */
  public function getAll(): array {
    $definitions = $this->getDefinitions();
    uasort($definitions, static fn (array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));
    $plugins = [];
    foreach (array_keys($definitions) as $id) {
      $plugins[$id] = $this->createInstance($id);
    }
    return $plugins;
  }

}
