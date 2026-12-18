<?php

declare(strict_types=1);

namespace Drupal\intranet_core\Plugin\Field\FieldFormatter;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\intranet_core\AudienceResolverInterface;
use Drupal\intranet_core\Plugin\Field\FieldType\AudienceItem;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows each audience rule in plain words.
 */
#[FieldFormatter(
  id: 'intranet_audience_summary',
  label: new TranslatableMarkup('Summary'),
  field_types: ['intranet_audience'],
)]
class AudienceSummaryFormatter extends FormatterBase {

  /**
   * The audience resolver.
   */
  protected AudienceResolverInterface $audienceResolver;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->audienceResolver = $container->get(AudienceResolverInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    foreach ($items as $delta => $item) {
      if (!$item instanceof AudienceItem || $item->isEmpty()) {
        continue;
      }
      $rule = $item->toRule();
      $summary = $this->audienceResolver->summaries([$rule])[0];
      // Markup from a plugin has escaped its own placeholders. Anything else
      // is plain text.
      $elements[$delta] = $summary instanceof MarkupInterface
        ? ['#markup' => $summary]
        : ['#plain_text' => (string) $summary];
      // The summary names units, roles and people, and hides the ones the
      // reader may not see.
      $this->audienceResolver->cacheability([$rule])
        ->addCacheContexts(['user.permissions', 'languages:language_interface'])
        ->applyTo($elements[$delta]);
    }
    return $elements;
  }

}
