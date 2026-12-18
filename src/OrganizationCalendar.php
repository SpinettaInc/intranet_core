<?php

declare(strict_types=1);

namespace Drupal\intranet_core;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Knows what day it is for the organization.
 *
 * Assignments start and end on whole days, so "now" is a date, and it has to
 * be the same date for every user whatever their own timezone is. The site's
 * default timezone decides.
 *
 * @internal
 *   Other modules use OrganizationManagerInterface and
 *   AudienceResolverInterface. This class may change in a minor release.
 */
class OrganizationCalendar {

  public function __construct(
    protected readonly TimeInterface $time,
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Gets today's date in the site's timezone.
   *
   * @return string
   *   The date in Y-m-d format.
   */
  public function today(): string {
    return $this->now($this->time->getRequestTime())->format('Y-m-d');
  }

  /**
   * Gets the number of seconds until the date changes in the site timezone.
   */
  public function secondsUntilTomorrow(): int {
    $now = $this->now($this->time->getCurrentTime());
    return max(1, $now->modify('tomorrow')->getTimestamp() - $now->getTimestamp());
  }

  /**
   * Gets the cacheability of anything that depends on today's date.
   *
   * Assignments start and end without anything being saved. Such results
   * vary by the date, so they are built again on a new day, and they expire
   * at midnight. Cron also invalidates the assignment list tag when the
   * date changes, for caches that know neither contexts nor max-age.
   */
  public function cacheability(): CacheableMetadata {
    return (new CacheableMetadata())
      ->setCacheContexts(['intranet_date'])
      ->setCacheTags(['intranet_assignment_list', 'config:system.date'])
      ->setCacheMaxAge($this->secondsUntilTomorrow());
  }

  /**
   * Converts a timestamp to a date and time in the site's timezone.
   */
  protected function now(int $timestamp): \DateTimeImmutable {
    $timezone = $this->configFactory->get('system.date')->get('timezone.default') ?: 'UTC';
    return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone($timezone));
  }

}
