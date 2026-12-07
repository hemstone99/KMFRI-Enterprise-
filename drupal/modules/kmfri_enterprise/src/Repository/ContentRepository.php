<?php

declare(strict_types=1);

namespace Drupal\kmfri_enterprise\Repository;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Database;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Menu\MenuLinkManagerInterface;

/**
 * Reads and writes hub content in kmfri_services_db for the dashboard.
 *
 * Writes use a separate connection (default key "kmfri_services_admin") for an
 * editor account that may change content tables only. The public site keeps its
 * read-only account, and inquiries still change only through the workflow
 * procedure. Without the editor connection the content pages are read-only.
 */
final class ContentRepository {

  public function __construct(
    private readonly HubRepository $hub,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly MenuLinkManagerInterface $menuLinks,
    private readonly Catalogue $catalogue,
  ) {}

  /**
   * Connection key of the editor account.
   */
  public function editorKey(): string {
    return $this->configFactory->get('kmfri_enterprise.settings')->get('editor_database_key') ?: 'kmfri_services_admin';
  }

  /**
   * Whether settings.php declares the editor connection.
   */
  public function canWrite(): bool {
    return (bool) Database::getConnectionInfo($this->editorKey());
  }

  private function reader(): Connection {
    return $this->hub->connection();
  }

  private function writer(): Connection {
    if (!$this->canWrite()) {
      throw new \RuntimeException('No editor connection for kmfri_services_db is configured.');
    }
    return Database::getConnection('default', $this->editorKey());
  }

  /* ------------------------------------------------------------------ */
  /* Reads                                                               */
  /* ------------------------------------------------------------------ */

  /**
   * One page of rows.
   *
   * @param array $filters
   *   q (search text) and parent (id of the parent record).
   */
  public function list(array $def, array $filters, int $perPage = 50): array {
    $query = $this->reader()->select($def['table'], 't')->fields('t');
    $this->filter($query, $def, $filters);
    foreach (array_map('trim', explode(',', $def['order'])) as $part) {
      [$column, $dir] = array_pad(explode(' ', $part), 2, 'ASC');
      $query->orderBy("t.$column", $dir);
    }
    return $query->extend(PagerSelectExtender::class)->limit($perPage)->execute()->fetchAll(\PDO::FETCH_ASSOC);
  }

  public function count(array $def, array $filters = []): int {
    $query = $this->reader()->select($def['table'], 't');
    $this->filter($query, $def, $filters);
    return (int) $query->countQuery()->execute()->fetchField();
  }

  private function filter(SelectInterface $query, array $def, array $filters): void {
    if (!empty($filters['parent']) && isset($def['parent'])) {
      $query->condition('t.' . $def['parent']['field'], (int) $filters['parent']);
    }
    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '' && $def['search']) {
      $or = $query->orConditionGroup();
      foreach ($def['search'] as $column) {
        $or->condition("t.$column", '%' . $this->reader()->escapeLike($q) . '%', 'LIKE');
      }
      $query->condition($or);
    }
  }

  public function load(array $def, array $key): ?array {
    $query = $this->reader()->select($def['table'], 't')->fields('t');
    foreach ($key as $column => $value) {
      $query->condition("t.$column", $value);
    }
    return $query->execute()->fetchAssoc() ?: NULL;
  }

  /**
   * Options for a reference field: id => label.
   */
  public function options(string $entity): array {
    $def = ContentSchema::get($entity);
    $label = $def['title'];
    $rows = $this->reader()->query("SELECT id, $label AS label FROM {$def['table']} ORDER BY $label")->fetchAllKeyed();
    return array_map('strval', $rows);
  }

  /**
   * Labels for every reference column a definition lists.
   *
   * @return array<string, array<int|string, string>>
   */
  public function referenceLabels(array $def): array {
    $out = [];
    foreach ($def['fields'] as $name => $field) {
      if ($field['type'] === 'ref') {
        $out[$name] = $this->options($field['ref']);
      }
    }
    return $out;
  }

  /**
   * Record counts per content section (for the overview).
   */
  public function totals(): array {
    $out = [];
    foreach (ContentSchema::ENTITIES as $key => $def) {
      try {
        $out[$key] = $this->count($def + ['key' => $key]);
      }
      catch (\Throwable) {
        $out[$key] = NULL;
      }
    }
    return $out;
  }

  /* ------------------------------------------------------------------ */
  /* Writes                                                              */
  /* ------------------------------------------------------------------ */

  /**
   * Inserts a row and returns its key.
   */
  public function create(array $def, array $values): array {
    $values = $this->only($def, $values);
    $db = $this->writer();
    $id = $db->insert($def['table'])->fields($values)->execute();
    $key = $def['pk'] === ['id'] ? ['id' => (int) $id] : array_intersect_key($values, array_flip($def['pk']));
    $this->changed($def);
    return $key;
  }

  /**
   * Updates a row; returns the (possibly changed) key.
   */
  public function update(array $def, array $key, array $values): array {
    $values = $this->only($def, $values);
    $db = $this->writer();
    $tx = $db->startTransaction();
    try {
      $query = $db->update($def['table'])->fields($values);
      foreach ($key as $column => $value) {
        $query->condition($column, $value);
      }
      $query->execute();
      if ($def['table'] === 'catalogue_items') {
        $this->syncTier($db, (int) $key['register_no'], $values);
      }
    }
    catch (\Throwable $e) {
      $tx->rollBack();
      throw $e;
    }
    unset($tx);
    $this->changed($def);
    foreach ($def['pk'] as $column) {
      if (array_key_exists($column, $values)) {
        $key[$column] = $values[$column];
      }
    }
    return $key;
  }

  /**
   * Quotation requests that point at each deletable table, as table => column.
   *
   * The foreign keys from service_inquiries to tiers and stations are SET NULL, so
   * the database alone would silently strip them from existing requests.
   */
  private const IN_USE = [
    'services' => 'service_id',
    'pricing_tiers' => 'pricing_tier_id',
    'research_stations' => 'preferred_station_id',
  ];

  /**
   * Number of quotation requests that refer to a record (0 when none or not tracked).
   */
  public function usage(array $def, array $key): int {
    $column = self::IN_USE[$def['table']] ?? NULL;
    if ($column === NULL || !isset($key['id'])) {
      return 0;
    }
    return (int) $this->reader()->query("SELECT COUNT(*) FROM service_inquiries WHERE $column = :id", [':id' => $key['id']])->fetchField();
  }

  /**
   * @throws \Drupal\Core\Database\IntegrityConstraintViolationException
   *   When quotation requests (or, via foreign keys, other records) still use it.
   */
  public function delete(array $def, array $key): void {
    if ($this->usage($def, $key) > 0) {
      throw new IntegrityConstraintViolationException('Record is referenced by quotation requests.');
    }
    $query = $this->writer()->delete($def['table']);
    foreach ($key as $column => $value) {
      $query->condition($column, $value);
    }
    $query->execute();
    $this->changed($def);
  }

  /**
   * Keeps the quotable tier of a register row at the register fee.
   */
  private function syncTier(Connection $db, int $registerNo, array $values): void {
    if (!array_key_exists('fee_kes', $values) || $values['fee_kes'] === NULL) {
      return;
    }
    $db->update('pricing_tiers')
      ->fields(['cost_kes' => $values['fee_kes']])
      ->condition('register_no', $registerNo)
      ->execute();
  }

  /**
   * Columns a definition allows (never anything else from user input).
   */
  private function only(array $def, array $values): array {
    $allowed = array_keys($def['fields']);
    return array_intersect_key($values, array_flip($allowed));
  }

  /**
   * Republishes the hub after a change: pages, cached catalogue and menu links.
   */
  private function changed(array $def): void {
    Cache::invalidateTags([HubRepository::CACHE_TAG]);
    $this->hub->reset();
    $this->catalogue->reset();
    if (in_array($def['table'], ['services', 'research_stations', 'catalogue_nodes'], TRUE)) {
      $this->menuLinks->rebuild();
    }
  }

}
