<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

/**
 * Thrown when the unit hierarchy stays locked by another process.
 */
class HierarchyLockedException extends \RuntimeException {}
