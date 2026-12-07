<?php

declare(strict_types=1);

namespace Drupal\kmfri_enterprise\Form;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\kmfri_enterprise\Repository\HubContent;
use Drupal\kmfri_enterprise\Repository\HubRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Edits the editorial YAML (hub.yml, laboratories.yml) behind the public pages.
 *
 * The edited text is stored in the kmfri_enterprise.content configuration; the
 * shipped file stays untouched and is used again after "Restore shipped text".
 */
final class SiteContentForm extends FormBase {

  public function __construct(private readonly HubContent $content) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('kmfri_enterprise.content'));
  }

  public function getFormId(): string {
    return 'kmfri_enterprise_site_content_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?string $file = NULL): array {
    $form_state->set('file', $file);
    $override = $this->content->override($file);
    $form['#attributes']['class'][] = 'k-form';
    $form['state'] = [
      '#markup' => '<p class="kd-tip">' . ($override
        ? $this->t('This page uses text edited on the dashboard.')
        : $this->t('This page uses the text shipped with the module.')) . '</p>',
    ];
    $form['yaml'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Page text (YAML)'),
      '#default_value' => $override ?? $this->content->shipped($file),
      '#rows' => 28,
      '#required' => TRUE,
      '#attributes' => ['class' => ['k-input', 'kd-code'], 'spellcheck' => 'false'],
      '#label_attributes' => ['class' => ['k-label']],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save and publish'),
      '#attributes' => ['class' => ['btn', 'btn-primary']],
    ];
    if ($override) {
      $form['actions']['reset'] = [
        '#type' => 'submit',
        '#value' => $this->t('Restore shipped text'),
        '#submit' => ['::restore'],
        '#limit_validation_errors' => [],
        '#attributes' => ['class' => ['btn', 'btn-outline']],
      ];
    }
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $file = $form_state->get('file');
    try {
      $data = Yaml::decode((string) $form_state->getValue('yaml'));
    }
    catch (\Throwable $e) {
      $form_state->setErrorByName('yaml', $this->t('The text is not valid YAML: @message', ['@message' => $e->getMessage()]));
      return;
    }
    if (!is_array($data)) {
      $form_state->setErrorByName('yaml', $this->t('The text must be a YAML mapping, like the shipped file.'));
      return;
    }
    // Every top-level section the pages read must still be there.
    $shipped = Yaml::decode($this->content->shipped($file)) ?? [];
    $missing = array_diff(array_keys($shipped), array_keys($data));
    if ($missing) {
      $form_state->setErrorByName('yaml', $this->t('These sections are missing: @keys. Restore them before saving.', ['@keys' => implode(', ', $missing)]));
    }
    foreach ($shipped as $key => $value) {
      if (isset($data[$key]) && is_array($value) !== is_array($data[$key])) {
        $form_state->setErrorByName('yaml', $this->t('Section %key changed shape (list or text). Keep it as in the shipped file.', ['%key' => $key]));
      }
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $file = $form_state->get('file');
    $this->configFactory()->getEditable('kmfri_enterprise.content')->set($file, (string) $form_state->getValue('yaml'))->save();
    $this->published($file, 'updated');
    $this->messenger()->addStatus($this->t('Saved. The public pages now show the new text.'));
  }

  public function restore(array &$form, FormStateInterface $form_state): void {
    $file = $form_state->get('file');
    $this->configFactory()->getEditable('kmfri_enterprise.content')->clear($file)->save();
    $this->published($file, 'restored to the shipped text');
    $this->messenger()->addStatus($this->t('Restored the text shipped with the module.'));
  }

  private function published(string $file, string $what): void {
    $this->content->reset();
    Cache::invalidateTags([HubRepository::CACHE_TAG, 'rendered']);
    $this->logger('kmfri_enterprise')->notice('@user @what the @file page text.', [
      '@user' => $this->currentUser()->getDisplayName(),
      '@what' => $what,
      '@file' => $file,
    ]);
  }

}
