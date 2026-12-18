<?php

declare(strict_types=1);

namespace Drupal\intranet_import\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\intranet_import\CsvImporter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Imports a CSV file from the browser.
 */
class ImportForm extends FormBase {

  /**
   * The importer.
   */
  protected CsvImporter $importer;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = parent::create($container);
    $form->importer = $container->get(CsvImporter::class);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'intranet_import_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['help'] = [
      '#type' => 'details',
      '#title' => $this->t('What the file should look like'),
      'text' => [
        '#markup' => '<p>' . $this->t('A CSV file with commas, and the names of the columns on the first line. Import units first, then positions, then assignments. Importing a file again updates what was imported before.') . '</p>',
      ],
      'columns' => [
        '#theme' => 'item_list',
        '#items' => [],
      ],
    ];
    $labels = $this->kinds();
    foreach (CsvImporter::COLUMNS as $kind => $columns) {
      $form['help']['columns']['#items'][] = $this->t('@kind: @columns. Required: @required.', [
        '@kind' => $labels[$kind],
        '@columns' => implode(', ', $columns),
        '@required' => implode(', ', CsvImporter::REQUIRED[$kind]),
      ]);
    }
    $form['kind'] = [
      '#type' => 'radios',
      '#title' => $this->t('What the file contains'),
      '#options' => $labels,
      '#required' => TRUE,
    ];
    $form['file'] = [
      '#type' => 'file',
      '#title' => $this->t('CSV file'),
      '#description' => $this->t('For a large file use the Drush command intranet:import, which has no time limit.'),
    ];
    $form['dry_run'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Only check the file'),
      '#description' => $this->t('Reports what would happen and saves nothing.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Import'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $upload = $this->upload();
    if ($upload === NULL || !$upload->isValid()) {
      $form_state->setErrorByName('file', $this->t('Choose a CSV file.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $upload = $this->upload();
    if ($upload === NULL) {
      return;
    }
    $dry_run = (bool) $form_state->getValue('dry_run');
    $result = $this->importer->import((string) $form_state->getValue('kind'), $upload->getRealPath(), $dry_run);
    $arguments = [
      '@created' => $result->created,
      '@updated' => $result->updated,
      '@unchanged' => $result->unchanged,
    ];
    $this->messenger()->addStatus($dry_run
      ? $this->t('Nothing was saved. The file would create @created, update @updated and leave @unchanged as they are.', $arguments)
      : $this->t('Created @created, updated @updated, left @unchanged as they were.', $arguments));
    foreach ($result->errors as $line => $messages) {
      foreach ($messages as $message) {
        $arguments = ['@line' => $line, '@message' => $message];
        $this->messenger()->addError($line === 0 ? $message : $this->t('Line @line: @message', $arguments));
      }
    }
  }

  /**
   * Gets the labels of the kinds of file.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The labels.
   */
  protected function kinds(): array {
    return [
      'units' => $this->t('Units'),
      'positions' => $this->t('Positions'),
      'assignments' => $this->t('Assignments'),
    ];
  }

  /**
   * Gets the uploaded file.
   */
  protected function upload(): ?UploadedFile {
    $files = $this->getRequest()->files->get('files', []);
    $upload = $files['file'] ?? NULL;
    return $upload instanceof UploadedFile ? $upload : NULL;
  }

}
