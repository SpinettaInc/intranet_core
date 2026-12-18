<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\IntranetAudience;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\Attribute\IntranetAudience;
use Drupal\intranet_core\AudienceRule;
use Drupal\intranet_core\Plugin\AudienceBase;

/**
 * Everyone who is logged in.
 */
#[IntranetAudience(
  id: 'authenticated',
  label: new TranslatableMarkup('Everyone'),
  weight: -10,
)]
class Authenticated extends AudienceBase {

  /**
   * {@inheritdoc}
   */
  public function matches(AccountInterface $account, AudienceRule $rule): bool {
    return $account->isAuthenticated();
  }

  /**
   * {@inheritdoc}
   */
  public function recipientQuery(AudienceRule $rule): ?SelectInterface {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function cacheability(AudienceRule $rule): CacheableMetadata {
    return (new CacheableMetadata())->setCacheContexts(['user.roles:authenticated']);
  }

}
