<?php

declare(strict_types=1);

namespace Drupal\kmfri_enterprise\Repository;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Editorial content shipped with the module (data/*.yml).
 *
 * - hub.yml: hero slides, homepage sections, filters, contacts.
 * - laboratories.yml: Laboratory Services content from kmfri.go.ke.
 * - fallback.yml: read-only catalogue used when the database is unreachable.
 *
 * hub.yml and laboratories.yml can be edited on the dashboard (Site content). The
 * edited YAML is stored in the kmfri_enterprise.content configuration and replaces
 * the shipped file until it is reset.
 */
final class HubContent {

  /**
   * Parsed files, keyed by name.
   *
   * @var array<string, array>
   */
  private array $files = [];

  /**
   * Files that may be overridden from the dashboard.
   */
  public const EDITABLE = ['hub', 'laboratories'];

  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly ?ConfigFactoryInterface $configFactory = NULL,
  ) {}

  /**
   * The shipped YAML text of a file.
   */
  public function shipped(string $name): string {
    return (string) file_get_contents($this->moduleList->getPath('kmfri_enterprise') . "/data/$name.yml");
  }

  /**
   * The dashboard override of a file, or NULL when the shipped file is used.
   */
  public function override(string $name): ?string {
    if (!$this->configFactory || !in_array($name, self::EDITABLE, TRUE)) {
      return NULL;
    }
    $yaml = $this->configFactory->get('kmfri_enterprise.content')->get($name);
    return is_string($yaml) && trim($yaml) !== '' ? $yaml : NULL;
  }

  /**
   * Forgets parsed files (after an edit).
   */
  public function reset(): void {
    $this->files = [];
  }

  /**
   * Returns hub.yml, or one top-level key of it.
   */
  public function hub(?string $key = NULL): array|string {
    $data = $this->load('hub');
    return $key === NULL ? $data : ($data[$key] ?? []);
  }

  public function laboratories(): array {
    return $this->load('laboratories');
  }

  /**
   * One laboratory network (ocean-coastal, freshwater, aquaculture) or NULL.
   */
  public function laboratoryGroup(string $id): ?array {
    foreach ($this->laboratories()['groups'] as $group) {
      if ($group['id'] === $id) {
        return $group;
      }
    }
    return NULL;
  }

  public function fallback(): array {
    return $this->load('fallback');
  }

  private function load(string $name): array {
    if (!isset($this->files[$name])) {
      $yaml = $this->override($name) ?? $this->shipped($name);
      try {
        $this->files[$name] = Yaml::decode($yaml) ?? [];
      }
      catch (\Throwable) {
        // A broken override must never take the site down: use the shipped file.
        $this->files[$name] = Yaml::decode($this->shipped($name)) ?? [];
      }
    }
    return $this->files[$name];
  }

}
