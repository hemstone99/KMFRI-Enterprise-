<?php

declare(strict_types=1);

namespace Drupal\kmfri_enterprise\Form;

use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\kmfri_enterprise\Repository\ContentRepository;
use Drupal\kmfri_enterprise\Repository\ContentSchema;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirms and deletes one content record.
 */
final class ContentDeleteForm extends ConfirmFormBase {

  private array $def = [];

  private array $row = [];

  public function __construct(private readonly ContentRepository $repository) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('kmfri_enterprise.content_repository'));
  }

  public function getFormId(): string {
    return 'kmfri_enterprise_content_delete_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?array $def = NULL, ?array $row = NULL): array {
    $this->def = $def;
    $this->row = $row;
    $form_state->set('def_key', $def['key']);
    $form_state->set('key', array_intersect_key($row, array_flip($def['pk'])));
    $form = parent::buildForm($form, $form_state);
    $form['#attributes']['class'][] = 'k-form';
    $form['actions']['submit']['#attributes']['class'] = ['btn', 'btn-primary', 'kd-danger'];
    $form['actions']['cancel']['#attributes']['class'] = ['btn', 'btn-outline'];
    if (!$this->repository->canWrite()) {
      $form['actions']['submit']['#disabled'] = TRUE;
    }
    return $form;
  }

  public function getQuestion() {
    return $this->t('Delete @thing %label?', ['@thing' => $this->t($this->def['singular']), '%label' => $this->label()]);
  }

  public function getDescription() {
    $notes = [
      'services' => $this->t('Its tariffs, capabilities, requirements, centre links, charter entries and client feedback are deleted with it. A service with quotation requests cannot be deleted: set its status instead.'),
      'categories' => $this->t('A category that still has service portfolios cannot be deleted.'),
      'stations' => $this->t('Its facilities and service links are deleted with it. A centre chosen on quotation requests cannot be deleted.'),
      'tiers' => $this->t('A tier that has been quoted cannot be deleted: untick “Offered on the quotation form” instead.'),
    ];
    return ($notes[$this->def['key']] ?? '') . ' ' . $this->t('The change is published immediately and cannot be undone.');
  }

  public function getConfirmText() {
    return $this->t('Delete');
  }

  public function getCancelUrl(): Url {
    $parent = isset($this->def['parent']) ? ($this->row[$this->def['parent']['field']] ?? NULL) : NULL;
    return Url::fromRoute('kmfri_enterprise.admin.content_list', ['type' => $this->def['key']], ['query' => array_filter(['parent' => $parent])]);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $def = ContentSchema::get($form_state->get('def_key'));
    $this->def = $def;
    $key = $form_state->get('key');
    $this->row = $this->repository->load($def, $key) ?? $key;
    $label = $this->label();
    try {
      $this->repository->delete($def, $key);
    }
    catch (IntegrityConstraintViolationException) {
      $this->messenger()->addError($this->t('%label is still used by quotation requests or other records, so it was not deleted.', ['%label' => $label]));
      $form_state->setRedirectUrl($this->getCancelUrl());
      return;
    }
    catch (\Throwable $e) {
      $this->logger('kmfri_enterprise')->error('Deleting @type failed: @m', ['@type' => $def['key'], '@m' => $e->getMessage()]);
      $this->messenger()->addError($this->t('%label could not be deleted. Please try again.', ['%label' => $label]));
      $form_state->setRedirectUrl($this->getCancelUrl());
      return;
    }
    $this->logger('kmfri_enterprise')->notice('@user deleted @thing “@label”.', [
      '@user' => $this->currentUser()->getDisplayName(),
      '@thing' => $def['singular'],
      '@label' => $label,
    ]);
    $this->messenger()->addStatus($this->t('Deleted @thing %label.', ['@thing' => $this->t($def['singular']), '%label' => $label]));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

  private function label(): string {
    $value = $this->row[$this->def['title']] ?? NULL;
    if ($value !== NULL && ($this->def['fields'][$this->def['title']]['type'] ?? '') === 'ref') {
      $value = $this->repository->options($this->def['fields'][$this->def['title']]['ref'])[$value] ?? $value;
    }
    return (string) ($value ?? ContentSchema::encodeId($this->def, $this->row));
  }

}
