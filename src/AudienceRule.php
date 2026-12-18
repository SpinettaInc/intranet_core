<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

/**
 * One audience rule: a plugin, what it points at, and its scope.
 */
final class AudienceRule {

  /**
   * Constructs an audience rule.
   *
   * @param string $pluginId
   *   The audience plugin ID, for example "unit" or "role".
   * @param string|null $targetId
   *   What the plugin points at (a unit ID, a role ID, a user ID), or NULL
   *   for plugins that need no target.
   * @param bool $includeDescendants
   *   For hierarchical targets, whether everything below is included.
   */
  public function __construct(
    public readonly string $pluginId,
    public readonly ?string $targetId = NULL,
    public readonly bool $includeDescendants = FALSE,
  ) {}

}
