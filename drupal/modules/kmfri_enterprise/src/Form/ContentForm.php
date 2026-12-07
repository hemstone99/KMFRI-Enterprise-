<?php

declare(strict_types=1);

namespace Drupal\kmfri_enterprise\Form;

use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\kmfri_enterprise\Repository\ContentRepository;
use Drupal\kmfri_enterprise\Repository\ContentSchema;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Add / edit form for any content type described in ContentSchema.
 */
final class ContentForm extends FormBase {

  public function __construct(private readonly ContentRepository $repository) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('kmfri_enterprise.content_repository'));
  }

  public function getFormId(): string {
    return 'kmfri_enterprise_content_form';
  }

  /**
   * @param array|null $def
   *   ContentSchema definition.
   * @param array|null $row
   *   Existing record, or NULL to add one.
   * @param int|null $parent
   *   Parent record id preselected when adding from a parent's list.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?array $def = NULL, ?array $row = NULL, ?int $parent = NULL): array {
    $form_state->set('def_key', $def['key']);
    $form_state->set('key', $row ? array_intersect_key($row, array_flip($def['pk'])) : NULL);
    $form['#attributes']['class'][] = 'k-form';
    $form['#attributes']['class'][] = 'kd-contentform';

    foreach ($def['fields'] as $name => $field) {
      $default = $row[$name] ?? ($field['parent'] ?? FALSE ? $parent : NULL) ?? ($field['default'] ?? NULL);
      $element = [
        '#title' => $this->t($field['label']),
        '#required' => !empty($field['required']) && $field['type'] !== 'bool',
        '#description' => isset($field['help']) ? $this->t($field['help']) : NULL,
        '#default_value' => $default,
        '#attributes' => ['class' => ['k-input']],
        '#label_attributes' => ['class' => ['k-label']],
      ];
      switch ($field['type']) {
        case 'textarea':
          $element += ['#type' => 'textarea', '#rows' => $field['rows'] ?? 4];
          break;

        case 'email':
          $element += ['#type' => 'email', '#maxlength' => $field['max'] ?? 150];
          break;

        case 'int':
          $element += ['#type' => 'number', '#step' => 1, '#min' => $field['min'] ?? NULL, '#max' => $field['max'] ?? NULL];
          break;

        case 'decimal':
          $element += ['#type' => 'number', '#step' => $field['step'] ?? '0.01', '#min' => $field['min'] ?? NULL, '#max' => $field['max'] ?? NULL];
          break;

        case 'bool':
          $element['#type'] = 'checkbox';
          $element['#default_value'] = (int) ($default ?? 0);
          $element['#attributes'] = [];
          $element['#label_attributes'] = [];
          break;

        case 'enum':
          $element += ['#type' => 'select', '#options' => array_map(fn ($l) => $this->t($l), $field['options'])];
          if (empty($field['required']) && !isset($field['default'])) {
            $element['#empty_option'] = $this->t('- None -');
          }
          break;

        case 'ref':
          $element += ['#type' => 'select', '#options' => $this->repository->options($field['ref']), '#empty_option' => $this->t('- Select -')];
          break;

        default:
          $element += ['#type' => 'textfield', '#maxlength' => $field['max'] ?? 255];
      }
      $form['fields'][$name] = $element;
    }
    $form['fields']['#tree'] = TRUE;

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $row ? $this->t('Save changes') : $this->t('Add @thing', ['@thing' => $this->t($def['singular'])]),
      '#attributes' => ['class' => ['btn', 'btn-primary']],
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => $this->listUrl($def, $row, $parent),
      '#attributes' => ['class' => ['btn', 'btn-outline']],
    ];
    if (!$this->repository->canWrite()) {
      $form['actions']['submit']['#disabled'] = TRUE;
      $form['readonly'] = [
        '#markup' => '<p class="kd-tip">' . $this->t('Editing is disabled: settings.php has no editor connection for kmfri_services_db (see Settings).') . '</p>',
        '#weight' => -10,
      ];
    }
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $def = ContentSchema::get($form_state->get('def_key'));
    $values = (array) $form_state->getValue('fields');
    foreach ($def['fields'] as $name => $field) {
      $value = $values[$name] ?? NULL;
      $element = "fields][$name";
      if (is_string($value)) {
        $value = trim($value);
      }
      if ($value === '' || $value === NULL) {
        continue;
      }
      switch ($field['type']) {
        case 'slug':
          if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value)) {
            $form_state->setErrorByName($element, $this->t('%field: use lower-case letters, digits and single hyphens only.', ['%field' => $this->t($field['label'])]));
          }
          break;

        case 'email':
          if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $form_state->setErrorByName($element, $this->t('%field must be a valid email address.', ['%field' => $this->t($field['label'])]));
          }
          break;

        case 'int':
        case 'decimal':
          if (!is_numeric($value)) {
            $form_state->setErrorByName($element, $this->t('%field must be a number.', ['%field' => $this->t($field['label'])]));
          }
          break;

        case 'enum':
          if (!isset($field['options'][$value])) {
            $form_state->setErrorByName($element, $this->t('Choose a valid %field.', ['%field' => $this->t($field['label'])]));
          }
          break;
      }
      if (isset($field['max']) && in_array($field['type'], ['text', 'slug', 'email'], TRUE) && mb_strlen((string) $value) > $field['max']) {
        $form_state->setErrorByName($element, $this->t('%field cannot be longer than @max characters.', ['%field' => $this->t($field['label']), '@max' => $field['max']]));
      }
    }
    // A register fee without a unit reads oddly on the public catalogue.
    if ($def['table'] === 'catalogue_items' && ($values['fee_kes'] ?? '') !== '' && trim((string) ($values['fee_note'] ?? '')) !== '') {
      $form_state->setErrorByName('fields][fee_note', $this->t('Give either a fee or a fee note, not both.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $def = ContentSchema::get($form_state->get('def_key'));
    $key = $form_state->get('key');
    $values = [];
    foreach ($def['fields'] as $name => $field) {
      $value = $form_state->getValue(['fields', $name]);
      $values[$name] = match ($field['type']) {
        'bool' => $value ? 1 : 0,
        'int', 'ref' => $value === '' || $value === NULL ? NULL : (int) $value,
        'decimal' => $value === '' || $value === NULL ? NULL : (string) $value,
        default => ($v = trim((string) $value)) === '' ? NULL : $v,
      };
      if ($values[$name] === NULL && isset($field['default'])) {
        $values[$name] = $field['default'];
      }
    }
    try {
      $key = $key ? $this->repository->update($def, $key, $values) : $this->repository->create($def, $values);
    }
    catch (IntegrityConstraintViolationException $e) {
      $form_state->setRebuild();
      $this->messenger()->addError($this->duplicateMessage($def, $e));
      return;
    }
    catch (\Throwable $e) {
      $this->logger('kmfri_enterprise')->error('Saving @type failed: @m', ['@type' => $def['key'], '@m' => $e->getMessage()]);
      $form_state->setRebuild();
      $this->messenger()->addError($this->t('The change could not be saved. Please try again.'));
      return;
    }
    $label = (string) ($values[$def['title']] ?? ContentSchema::encodeId($def, $key));
    $this->logger('kmfri_enterprise')->notice('@user saved @thing “@label”.', [
      '@user' => $this->currentUser()->getDisplayName(),
      '@thing' => $def['singular'],
      '@label' => $label,
    ]);
    $this->messenger()->addStatus($this->t('Saved @thing %label. The public hub now shows the change.', ['@thing' => $this->t($def['singular']), '%label' => $label]));
    $parent = isset($def['parent']) ? ($values[$def['parent']['field']] ?? NULL) : NULL;
    $form_state->setRedirectUrl($this->listUrl($def, NULL, $parent ? (int) $parent : NULL));
  }

  /**
   * The list the form returns to (filtered to the parent record, if any).
   */
  private function listUrl(array $def, ?array $row, ?int $parent): Url {
    $parent ??= isset($def['parent'], $row[$def['parent']['field']]) ? (int) $row[$def['parent']['field']] : NULL;
    return Url::fromRoute('kmfri_enterprise.admin.content_list', ['type' => $def['key']], ['query' => array_filter(['parent' => $parent])]);
  }

  private function duplicateMessage(array $def, \Throwable $e): string {
    $message = $e->getMessage();
    if (str_contains($message, 'Duplicate')) {
      $unique = [];
      foreach ($def['fields'] as $name => $field) {
        if (str_contains($message, "'$name'") || str_contains($message, ".$name'") || str_contains($message, "$name'")) {
          $unique[] = $this->t($field['label']);
        }
      }
      return (string) ($unique
        ? $this->t('Another record already uses this @fields. Choose a different value.', ['@fields' => implode(', ', array_map('strval', $unique))])
        : $this->t('Another record already has these values (for example the same code, web address or combination).'));
    }
    return (string) $this->t('This change refers to a record that does not exist. Check the selected values.');
  }

}
