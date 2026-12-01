<?php
declare(strict_types = 1);

use CRM_NYSS_WebIntegration_Accumulator_Settings as Settings;

/**
 * Unit tests for the local accumulator's settings table (max_eventid and
 * last_update). The local database is an in-memory SQLite database, so no
 * MySQL server is needed.
 */
class CRM_NYSS_WebIntegration_Accumulator_SettingsTest extends \PHPUnit\Framework\TestCase {

  private const SEEDED_LAST_UPDATE = '2026-01-01 00:00:00';

  private PDO $db;

  protected function setUp(): void {
    parent::setUp();
    $options = [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
    ];
    // Settings::touchLastUpdate() uses MySQL's NOW(), which SQLite lacks.
    $now = fn() => date('Y-m-d H:i:s');
    if (class_exists(\Pdo\Sqlite::class)) {
      // PHP 8.4+
      $this->db = new \Pdo\Sqlite('sqlite::memory:', NULL, NULL, $options);
      $this->db->createFunction('NOW', $now, 0);
    }
    else {
      $this->db = new PDO('sqlite::memory:', NULL, NULL, $options);
      $this->db->sqliteCreateFunction('NOW', $now, 0);
    }
    $this->db->exec('CREATE TABLE settings (option_name TEXT PRIMARY KEY, option_value TEXT)');
    $this->db->exec("INSERT INTO settings VALUES ('last_update', '" . self::SEEDED_LAST_UPDATE . "'), ('max_eventid', '100')");
  }

  public function testEmptyBeforeLoad(): void {
    $settings = new Settings($this->db);

    $this->assertSame([], $settings->getSettings());
    $this->assertSame(0, $settings->getMaxEventId());
    $this->assertNull($settings->getLastUpdate());
  }

  public function testLoadReadsTrackerSettings(): void {
    $settings = new Settings($this->db);
    $loaded = $settings->load();

    $expected = ['last_update' => self::SEEDED_LAST_UPDATE, 'max_eventid' => '100'];
    $this->assertEquals($expected, $loaded);
    $this->assertEquals($expected, $settings->getSettings());
    $this->assertSame(100, $settings->getMaxEventId());
    $this->assertSame(self::SEEDED_LAST_UPDATE, $settings->getLastUpdate());
  }

  public function testLoadIgnoresOtherSettings(): void {
    $this->db->exec("INSERT INTO settings VALUES ('something_else', 'x')");

    $settings = new Settings($this->db);
    $settings->load();

    $this->assertArrayNotHasKey('something_else', $settings->getSettings());
  }

  /**
   * @dataProvider missingSettingsProvider
   */
  public function testMissingSettingThrows(array $deleted): void {
    foreach ($deleted as $name) {
      $this->db->exec("DELETE FROM settings WHERE option_name = '$name'");
    }

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('The local settings table must contain both max_eventid and last_update');
    (new Settings($this->db))->load();
  }

  public static function missingSettingsProvider(): array {
    return [
      'max_eventid missing' => [['max_eventid']],
      'last_update missing' => [['last_update']],
      'both missing' => [['max_eventid', 'last_update']],
    ];
  }

  public function testSaveMaxEventIdWritesOnlyMaxEventId(): void {
    $settings = new Settings($this->db);
    $settings->load();
    $settings->saveMaxEventId(250);

    $this->assertSame('250', $this->storedValue('max_eventid'));
    $this->assertSame(self::SEEDED_LAST_UPDATE, $this->storedValue('last_update'));
    // The loaded value is refreshed by a save.
    $this->assertSame(250, $settings->getMaxEventId());
  }

  public function testTouchLastUpdateWritesOnlyLastUpdate(): void {
    $settings = new Settings($this->db);
    $settings->load();
    $settings->touchLastUpdate();

    $this->assertNotSame(self::SEEDED_LAST_UPDATE, $this->storedValue('last_update'));
    $this->assertSame('100', $this->storedValue('max_eventid'));
    // The loaded value is refreshed to exactly what was stored.
    $this->assertSame($this->storedValue('last_update'), $settings->getLastUpdate());
    $this->assertSame(100, $settings->getMaxEventId());
  }

  public function testLoadFailureThrows(): void {
    $this->db->exec('DROP TABLE settings');

    $this->expectException(PDOException::class);
    (new Settings($this->db))->load();
  }

  public function testSaveFailureThrows(): void {
    $this->db->exec("CREATE TRIGGER no_settings_update BEFORE UPDATE ON settings BEGIN SELECT RAISE(ABORT, 'read only'); END");

    $this->expectException(PDOException::class);
    (new Settings($this->db))->saveMaxEventId(250);
  }

  /**
   * Reads a value straight from the settings table.
   */
  private function storedValue(string $name): ?string {
    $stmt = $this->db->prepare('SELECT option_value FROM settings WHERE option_name = ?');
    $stmt->execute([$name]);
    $value = $stmt->fetchColumn();
    return ($value === FALSE) ? NULL : $value;
  }

}
