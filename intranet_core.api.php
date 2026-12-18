<?php

/**
 * @file
 * Hooks provided by the Intranet Core module.
 */

declare(strict_types=1);

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alters the definitions of the audience plugins.
 *
 * An audience plugin is one way of saying who something is for: everyone in
 * a unit, everyone with a role, one person. Plugins are classes in the
 * Plugin\IntranetAudience namespace of a module, carry the
 * \Drupal\intranet_core\Attribute\IntranetAudience attribute and implement
 * \Drupal\intranet_core\Plugin\AudienceInterface.
 *
 * Removing a definition does not remove the rules already stored with it.
 * Those rules match nobody and are shown as no longer available.
 *
 * @param array $definitions
 *   The plugin definitions, keyed by plugin ID. Each one has the keys id,
 *   label, weight, class and provider.
 *
 * @see \Drupal\intranet_core\AudienceManager
 */
function hook_intranet_audience_info_alter(array &$definitions): void {
  // List named people before roles when choosing an audience type.
  if (isset($definitions['user'])) {
    $definitions['user']['weight'] = 5;
  }
}

/**
 * @} End of "addtogroup hooks".
 */
