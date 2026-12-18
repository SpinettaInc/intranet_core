<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Cache\Context;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextInterface;
use Drupal\intranet_core\OrganizationCalendar;

/**
 * Varies by today's date in the site timezone.
 *
 * Assignments start and end by date without anything being saved. Whatever
 * is rendered from them carries this context, so that it is built again on
 * the first request of a new day, also when it sits inside something else
 * that was cached with a longer life.
 *
 * Cache context ID: 'intranet_date'.
 */
class OrganizationDateCacheContext implements CacheContextInterface {

  public function __construct(
    protected readonly OrganizationCalendar $calendar,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getLabel(): string {
    return (string) t("Today's date");
  }

  /**
   * {@inheritdoc}
   */
  public function getContext(): string {
    return $this->calendar->today();
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheableMetadata(): CacheableMetadata {
    return new CacheableMetadata();
  }

}
