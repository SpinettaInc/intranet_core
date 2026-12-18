<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Plugin\PluginBase;
use Drupal\intranet_core\AudienceRule;

/**
 * Base class for audience plugins.
 *
 * Constructor arguments after the three plugin arguments are autowired by
 * type, so a plugin that needs services only has to implement
 * ContainerFactoryPluginInterface and declare them in its constructor.
 */
abstract class AudienceBase extends PluginBase implements AudienceInterface {

  /**
   * {@inheritdoc}
   */
  public function label(): string|\Stringable {
    return $this->pluginDefinition['label'];
  }

  /**
   * {@inheritdoc}
   */
  public function requiresTarget(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function targetElement(?string $target_id): ?array {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function targetExists(AudienceRule $rule): bool {
    return !$this->requiresTarget();
  }

  /**
   * {@inheritdoc}
   */
  public function targetAccess(AudienceRule $rule): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function supportsDescendants(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function summary(AudienceRule $rule): string|\Stringable {
    return $this->label();
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(AudienceRule $rule): CacheableMetadata {
    return (new CacheableMetadata())->setCacheContexts(['user']);
  }

}
