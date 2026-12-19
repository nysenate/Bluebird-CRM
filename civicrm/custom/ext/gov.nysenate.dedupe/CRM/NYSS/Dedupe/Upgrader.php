<?php
declare(strict_types = 1);
use CRM_NYSS_Dedupe_ExtensionUtil as E;

/**
 * Collection of upgrade steps.
 */
final class CRM_NYSS_Dedupe_Upgrader extends \CRM_Extension_Upgrader_Base {

  /**
   * Ensure schema compatibility and seed address abbreviations on install.
   */
  public function install(): void {
    $this->ensureSchema();
    self::seedAddressAbbreviations();
  }

  /**
   * Migrate legacy address_abbreviations table to APIv4 entity schema and seed missing rows.
   *
   * @return bool
   */
  public function upgrade_1001(): bool {
    $this->ctx->log->info('Applying update 1001 in CRM_NYSS_Dedupe_Upgrader');
    $this->ensureSchema();
    self::seedAddressAbbreviations();
    return TRUE;
  }

  /**
   * Ensure address_abbreviations has the surrogate `id` primary key and expected indices.
   */
  private function ensureSchema(): void {
    $schema = E::schema();
    $table = $schema->getTableName('AddressAbbreviation');

    if (!$schema->tableExists($table)) {
      $schema->createEntityTable('schema/AddressAbbreviation.entityType.php');
    }

    if (!$schema->schemaFieldExists('AddressAbbreviation', 'id')) {
      $hasPk = (int) CRM_Core_DAO::singleValueQuery(
        "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = %1
           AND CONSTRAINT_TYPE = 'PRIMARY KEY'",
        [1 => [$table, 'String']]
      );

      $dropPk = $hasPk ? 'DROP PRIMARY KEY, ' : '';
      CRM_Core_DAO::executeQuery(
        "ALTER TABLE `{$table}` {$dropPk}ADD COLUMN `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST"
      );
    }

    $entity = include E::path('schema/AddressAbbreviation.entityType.php');
    foreach ($entity['getIndices']() as $indexName => $indexDef) {
      if (!$schema->indexExists($table, $indexName)) {
        $schema->createIndex($table, $indexName, $indexDef);
      }
    }
    $schema->dropIndex($table, 'long_form');

    // Clear metadata/table caches so AddressAbbreviation APIv4 calls see the updated schema.
    CRM_Core_DAO_AllCoreTables::flush();
    Civi::cache('metadata')->clear();
  }

  /**
   * Seed USPS address abbreviations from data/address_abbreviations.json via APIv4.
   *
   * @param bool $overwrite
   *   Whether to update existing rows whose long_form or normalized value differs.
   * @return int
   *   Number of records created or updated.
   */
  public static function seedAddressAbbreviations(bool $overwrite = FALSE): int {
    $dataPath = E::path('data/address_abbreviations.json');
    $records = json_decode((string) file_get_contents($dataPath), TRUE, 512, JSON_THROW_ON_ERROR);

    $existing = [];
    $result = \Civi\Api4\AddressAbbreviation::get(FALSE)
      ->addSelect('id', 'raw_value', 'long_form', 'normalized')
      ->execute();
    foreach ($result as $row) {
      $existing[$row['raw_value']] = $row;
    }

    $changed = 0;
    foreach ($records as $record) {
      $raw = $record['raw_value'];
      if (!isset($existing[$raw])) {
        \Civi\Api4\AddressAbbreviation::create(FALSE)
          ->addValue('raw_value', $raw)
          ->addValue('long_form', $record['long_form'])
          ->addValue('normalized', $record['normalized'])
          ->execute();
        $changed++;
      }
      elseif ($overwrite && (
        $existing[$raw]['long_form'] !== $record['long_form'] ||
        $existing[$raw]['normalized'] !== $record['normalized']
      )) {
        \Civi\Api4\AddressAbbreviation::update(FALSE)
          ->addWhere('id', '=', $existing[$raw]['id'])
          ->addValue('long_form', $record['long_form'])
          ->addValue('normalized', $record['normalized'])
          ->execute();
        $changed++;
      }
    }

    return $changed;
  }

}
