<?php

declare(strict_types=1);

namespace Drupal\kmfri_enterprise\Controller;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Url;
use Drupal\kmfri_enterprise\Form\ContentDeleteForm;
use Drupal\kmfri_enterprise\Form\ContentForm;
use Drupal\kmfri_enterprise\Form\SiteContentForm;
use Drupal\kmfri_enterprise\Repository\ContentRepository;
use Drupal\kmfri_enterprise\Repository\ContentSchema;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Website content pages of the dashboard: overview, lists, add / edit / delete.
 */
final class ContentController extends AdminController {

  private ContentRepository $contentRepository;

  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->contentRepository = $container->get('kmfri_enterprise.content_repository');
    return $instance;
  }

  /* ------------------------------------------------------------------ */
  /* Pages                                                               */
  /* ------------------------------------------------------------------ */

  public function overview(): array {
    if ($offline = $this->offline('content', 'Website content')) {
      return $offline;
    }
    $totals = $this->contentRepository->totals();
    $sections = [];
    foreach (ContentSchema::sections() as $key => $def) {
      $sections[] = [
        'label' => $this->t($def['label']),
        'icon' => $def['icon'],
        'description' => $this->t($def['description']),
        'count' => $totals[$key],
        'url' => Url::fromRoute('kmfri_enterprise.admin.content_list', ['type' => $key])->toString(),
        'children' => array_map(fn (string $child) => [
          'label' => $this->t(ContentSchema::ENTITIES[$child]['label']),
          'count' => $totals[$child],
          'url' => Url::fromRoute('kmfri_enterprise.admin.content_list', ['type' => $child])->toString(),
        ], array_filter($def['children'] ?? [], fn ($c) => empty(ContentSchema::ENTITIES[$c]['hidden']) && $c !== 'charter')),
      ];
    }
    $canEdit = $this->currentUser()->hasPermission('edit kmfri content');
    $content = [
      '#theme' => 'kmfri_enterprise_admin_content_overview',
      '#sections' => $sections,
      '#site_text' => $canEdit ? [
        ['label' => $this->t('Home page & navigation text'), 'url' => Url::fromRoute('kmfri_enterprise.admin.site_content', ['file' => 'hub'])->toString(), 'custom' => (bool) $this->content()->override('hub')],
        ['label' => $this->t('Laboratory services pages'), 'url' => Url::fromRoute('kmfri_enterprise.admin.site_content', ['file' => 'laboratories'])->toString(), 'custom' => (bool) $this->content()->override('laboratories')],
      ] : [],
      '#can_edit' => $canEdit,
      '#can_write' => $this->contentRepository->canWrite(),
    ];
    return $this->shell('content', $this->t('Website content'), $content, $this->t('Everything the public hub publishes from kmfri_services_db, plus the editorial page text.'));
  }

  public function list(string $type, Request $request): array {
    $def = $this->definition($type);
    $section = $this->sectionOf($def);
    if ($offline = $this->offline($section, $def['label'])) {
      return $offline;
    }
    $filters = [
      'q' => mb_substr(trim((string) $request->query->get('q', '')), 0, 100),
      'parent' => ctype_digit((string) $request->query->get('parent', '')) ? (int) $request->query->get('parent') : NULL,
    ];
    $labels = $this->contentRepository->referenceLabels($def);
    $rows = $this->contentRepository->list($def, $filters);
    $total = $this->contentRepository->count($def, $filters);
    $canEdit = $this->canEdit();

    $parent = NULL;
    $parentOptions = [];
    if (isset($def['parent'])) {
      $parentOptions = $labels[$def['parent']['field']] ?? [];
      if ($filters['parent'] && isset($parentOptions[$filters['parent']])) {
        $parent = [
          'id' => $filters['parent'],
          'label' => $parentOptions[$filters['parent']],
          'entity' => $this->t(ContentSchema::ENTITIES[$def['parent']['entity']]['singular']),
          'url' => $this->canEdit() ? Url::fromRoute('kmfri_enterprise.admin.content_edit', ['type' => $def['parent']['entity'], 'id' => $filters['parent']])->toString() : NULL,
        ];
      }
    }

    $columns = [];
    foreach ($def['columns'] as $column => $label) {
      $columns[$column] = ['label' => $this->t($label), 'numeric' => in_array($def['fields'][$column]['type'] ?? 'text', ['int', 'decimal'], TRUE) || $column === 'register_no'];
    }
    $out = [];
    foreach ($rows as $row) {
      $id = ContentSchema::encodeId($def, $row);
      $cells = [];
      foreach ($def['columns'] as $column => $label) {
        $cells[$column] = $this->format($def, $column, $row[$column] ?? NULL, $labels);
      }
      $out[] = [
        'cells' => $cells,
        'edit_url' => $canEdit ? Url::fromRoute('kmfri_enterprise.admin.content_edit', ['type' => $def['key'], 'id' => $id])->toString() : NULL,
        'delete_url' => $canEdit && empty($def['no_delete']) ? Url::fromRoute('kmfri_enterprise.admin.content_delete', ['type' => $def['key'], 'id' => $id])->toString() : NULL,
      ];
    }

    $actions = [];
    if ($canEdit && empty($def['no_add'])) {
      $actions[] = $this->action('Add ' . $def['singular'], Url::fromRoute('kmfri_enterprise.admin.content_add', ['type' => $def['key']], ['query' => array_filter(['parent' => $filters['parent']])]), 'plus', 'btn-primary');
    }
    if ($type === 'catalogue' || $type === 'catalogue_groups') {
      $actions[] = $this->action('Public catalogue', Url::fromRoute('kmfri_enterprise.catalogue'), 'external-link', 'btn-outline');
    }

    $content = [
      '#theme' => 'kmfri_enterprise_admin_content',
      '#def' => ['key' => $def['key'], 'label' => $this->t($def['label']), 'singular' => $this->t($def['singular']), 'searchable' => (bool) $def['search'], 'has_parent' => isset($def['parent'])],
      '#columns' => $columns,
      '#rows' => $out,
      '#total' => $total,
      '#filters' => $filters,
      '#parent' => $parent,
      '#parent_options' => $parentOptions,
      '#pager' => ['#type' => 'pager'],
      '#can_add' => $canEdit && empty($def['no_add']),
      '#can_edit' => $canEdit,
      '#list_url' => Url::fromRoute('kmfri_enterprise.admin.content_list', ['type' => $def['key']])->toString(),
    ];
    $title = $parent ? $this->t('@section: @parent', ['@section' => $this->t($def['label']), '@parent' => $parent['label']]) : $this->t($def['label']);
    return $this->shell($section, $title, $content, $this->t($def['description']) . $this->readOnlyNote(), $actions);
  }

  public function add(string $type, Request $request): array {
    $def = $this->definition($type);
    if (!empty($def['no_add'])) {
      throw new NotFoundHttpException();
    }
    if ($offline = $this->offline($this->sectionOf($def), $def['label'])) {
      return $offline;
    }
    $parent = ctype_digit((string) $request->query->get('parent', '')) ? (int) $request->query->get('parent') : NULL;
    $form = $this->formBuilder()->getForm(ContentForm::class, $def, NULL, $parent);
    return $this->formPage($def, $form, $this->t('Add @thing', ['@thing' => $this->t($def['singular'])]), NULL);
  }

  public function edit(string $type, string $id): array {
    $def = $this->definition($type);
    if ($offline = $this->offline($this->sectionOf($def), $def['label'])) {
      return $offline;
    }
    [$key, $row] = $this->record($def, $id);
    $form = $this->formBuilder()->getForm(ContentForm::class, $def, $row, NULL);
    $title = $this->t('Edit @thing', ['@thing' => $this->t($def['singular'])]);
    return $this->formPage($def, $form, $title, $row);
  }

  public function delete(string $type, string $id): array {
    $def = $this->definition($type);
    if (!empty($def['no_delete'])) {
      throw new NotFoundHttpException();
    }
    if ($offline = $this->offline($this->sectionOf($def), $def['label'])) {
      return $offline;
    }
    [$key, $row] = $this->record($def, $id);
    $form = $this->formBuilder()->getForm(ContentDeleteForm::class, $def, $row);
    return $this->shell($this->sectionOf($def), $this->t('Delete @thing', ['@thing' => $this->t($def['singular'])]), [
      '#theme' => 'kmfri_enterprise_admin_content_form',
      '#form' => $form,
    ]);
  }

  public function siteContent(string $file): array {
    $form = $this->formBuilder()->getForm(SiteContentForm::class, $file);
    $other = $file === 'hub' ? 'laboratories' : 'hub';
    $labels = ['hub' => $this->t('Home page & navigation text'), 'laboratories' => $this->t('Laboratory services pages')];
    return $this->shell('site_content', $this->t('Site text: @file', ['@file' => $labels[$file]]), [
      '#theme' => 'kmfri_enterprise_admin_content_form',
      '#form' => $form,
      '#related' => [[
        'label' => $this->t('Edit @other instead', ['@other' => $labels[$other]]),
        'url' => Url::fromRoute('kmfri_enterprise.admin.site_content', ['file' => $other])->toString(),
      ]],
      '#notes' => [
        $this->t('This is the YAML that drives the page text: hero slides, section headings, audiences, steps, contacts and the laboratory networks.'),
        $this->t('Keep the indentation and keys as they are; change only the text between quotes. The YAML is checked before it is saved.'),
        $this->t('“Restore shipped text” discards your changes and goes back to the text that came with the module.'),
      ],
      '#public_url' => Url::fromRoute($file === 'hub' ? 'kmfri_enterprise.home' : 'kmfri_enterprise.laboratories')->toString(),
    ], $this->t('Editorial text of the public pages, stored in site configuration.'));
  }

  /* ------------------------------------------------------------------ */
  /* Helpers                                                             */
  /* ------------------------------------------------------------------ */

  private function definition(string $type): array {
    $def = ContentSchema::get($type);
    if (!$def) {
      throw new NotFoundHttpException();
    }
    return $def;
  }

  /**
   * Sidebar section a content type belongs to (children highlight their parent).
   */
  private function sectionOf(array $def): string {
    $sections = ContentSchema::sections();
    if (isset($sections[$def['key']])) {
      return 'content:' . $def['key'];
    }
    return isset($def['parent']) ? 'content:' . $def['parent']['entity'] : 'content';
  }

  /**
   * @return array{0: array, 1: array}
   */
  private function record(array $def, string $id): array {
    $key = ContentSchema::decodeId($def, $id);
    $row = $key ? $this->contentRepository->load($def, $key) : NULL;
    if (!$row) {
      throw new NotFoundHttpException();
    }
    return [$key, $row];
  }

  private function canEdit(): bool {
    return $this->currentUser()->hasPermission('edit kmfri content') && $this->contentRepository->canWrite();
  }

  private function readOnlyNote(): string {
    if (!$this->currentUser()->hasPermission('edit kmfri content') || $this->contentRepository->canWrite()) {
      return '';
    }
    return ' ' . $this->t('(Read-only: no editor database connection is configured.)');
  }

  /**
   * Form page with the record's related lists and its public page.
   */
  private function formPage(array $def, array $form, $title, ?array $row): array {
    $related = [];
    $public = NULL;
    if ($row) {
      $id = ContentSchema::encodeId($def, $row);
      foreach ($def['children'] ?? [] as $child) {
        $childDef = ContentSchema::get($child);
        $count = $this->contentRepository->count($childDef, ['parent' => (int) $id]);
        $related[] = [
          'label' => $this->t('@label (@count)', ['@label' => $this->t($childDef['label']), '@count' => $count]),
          'url' => Url::fromRoute('kmfri_enterprise.admin.content_list', ['type' => $child], ['query' => ['parent' => $id]])->toString(),
          'add_url' => empty($childDef['no_add']) ? Url::fromRoute('kmfri_enterprise.admin.content_add', ['type' => $child], ['query' => ['parent' => $id]])->toString() : NULL,
        ];
      }
      if (isset($def['parent']) && !empty($row[$def['parent']['field']])) {
        $parentDef = ContentSchema::get($def['parent']['entity']);
        $related[] = [
          'label' => $this->t('Back to the @thing', ['@thing' => $this->t($parentDef['singular'])]),
          'url' => Url::fromRoute('kmfri_enterprise.admin.content_edit', ['type' => $parentDef['key'], 'id' => $row[$def['parent']['field']]])->toString(),
          'add_url' => NULL,
        ];
      }
      if (isset($def['public']) && !empty($row[$def['public']['field']])) {
        $public = Url::fromRoute($def['public']['route'], [$def['public']['param'] => $row[$def['public']['field']]])->toString();
      }
      elseif ($def['table'] === 'research_stations') {
        $public = Url::fromRoute('kmfri_enterprise.stations')->toString();
      }
      elseif ($def['table'] === 'catalogue_nodes' && !empty($row['url_path'])) {
        $public = \Drupal\kmfri_enterprise\Repository\Catalogue::url($row['url_path']);
      }
    }
    $notes = [];
    if ($def['table'] === 'catalogue_items' && $row) {
      $notes[] = $this->t('Register no. @no, group %group.', ['@no' => $row['register_no'], '%group' => $row['node_id']]);
    }
    if ($def['table'] === 'catalogue_nodes' && $row) {
      $notes[] = $this->t('Web address: /enterprise/catalogue/@path', ['@path' => $row['url_path']]);
    }
    $notes[] = $this->t('Changes are published on the public hub as soon as you save.');
    return $this->shell($this->sectionOf($def), $title, [
      '#theme' => 'kmfri_enterprise_admin_content_form',
      '#form' => $form,
      '#related' => $related,
      '#notes' => $notes,
      '#public_url' => $public,
    ]);
  }

  /**
   * A cell value as shown in a list.
   */
  private function format(array $def, string $column, $value, array $labels): string {
    if ($value === NULL || $value === '') {
      return '—';
    }
    $field = $def['fields'][$column] ?? ['type' => 'text'];
    return match ($field['type']) {
      'ref' => (string) ($labels[$column][$value] ?? "#$value"),
      'bool' => $value ? (string) $this->t('Yes') : (string) $this->t('No'),
      'enum' => (string) ($field['options'][$value] ?? $value),
      'decimal' => number_format((float) $value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2),
      default => Unicode::truncate((string) $value, 80, TRUE, TRUE),
    };
  }

  private function content(): \Drupal\kmfri_enterprise\Repository\HubContent {
    return \Drupal::service('kmfri_enterprise.content');
  }

}
