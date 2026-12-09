<?php
declare(strict_types = 1);
namespace Civi\Api4;

use Civi\Test\Api4TestTrait;
use Civi\Test\EndToEndInterface;
use Civi\Test\TransactionalInterface;

/**
 * CRUD and integration tests for the AddressAbbreviation APIv4 entity.
 *
 * Run from the extension directory:
 *   INSTANCE=<instance> HTTP_HOST=<instance> phpunit tests/phpunit/Civi/Api4/AddressAbbreviationTest.php
 *
 * @group e2e
 */
class AddressAbbreviationTest extends \PHPUnit\Framework\TestCase implements EndToEndInterface, TransactionalInterface {

  use Api4TestTrait;

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->installMe(__DIR__)
      ->apply();
  }

  public function testSeededRecordsPresent(): void {
    $street = AddressAbbreviation::get(FALSE)
      ->addWhere('raw_value', '=', 'street')
      ->execute()
      ->single();

    $this->assertSame('street', $street['raw_value']);
    $this->assertSame('street', $street['long_form']);
    $this->assertSame('st', $street['normalized']);
    $this->assertNotEmpty($street['id']);
  }

  public function testReadOnlyPermissions(): void {
    $permissions = AddressAbbreviation::permissions();
    $this->assertSame(\CRM_Core_Permission::ALWAYS_DENY_PERMISSION, $permissions['create']);
    $this->assertSame(\CRM_Core_Permission::ALWAYS_DENY_PERMISSION, $permissions['update']);
    $this->assertSame(\CRM_Core_Permission::ALWAYS_DENY_PERMISSION, $permissions['delete']);

    $this->expectException(\Civi\API\Exception\UnauthorizedException::class);
    AddressAbbreviation::create(TRUE)
      ->addValue('raw_value', 'unauthorized' . uniqid())
      ->addValue('long_form', 'unauthorized')
      ->addValue('normalized', 'unauth')
      ->execute();
  }

  public function testCrud(): void {
    $rawValue = 'testway' . uniqid();

    // Create
    $created = AddressAbbreviation::create(FALSE)
      ->addValue('raw_value', $rawValue)
      ->addValue('long_form', 'testway')
      ->addValue('normalized', 'twy')
      ->execute()
      ->single();

    $this->assertNotEmpty($created['id']);
    $this->assertSame($rawValue, $created['raw_value']);
    $this->assertSame('testway', $created['long_form']);
    $this->assertSame('twy', $created['normalized']);

    // Read
    $fetched = AddressAbbreviation::get(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute()
      ->single();

    $this->assertSame($created['id'], $fetched['id']);
    $this->assertSame('twy', $fetched['normalized']);

    // Update
    $updated = AddressAbbreviation::update(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->addValue('normalized', 'tw')
      ->execute()
      ->single();

    $this->assertSame('tw', $updated['normalized']);

    // Delete
    AddressAbbreviation::delete(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute();

    $afterDelete = AddressAbbreviation::get(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute();

    $this->assertCount(0, $afterDelete);
  }

  public function testNormalizerCacheInvalidatesOnEntityChange(): void {
    $rawValue = 'testpike' . uniqid();
    $normalizer = \Civi::service('nyssdedupe.normalizer');

    // Prime cache before creating the new abbreviation.
    $this->assertSame("100 $rawValue", $normalizer->normalize_addr("100 $rawValue"));

    $created = AddressAbbreviation::create(FALSE)
      ->addValue('raw_value', $rawValue)
      ->addValue('long_form', 'testpike')
      ->addValue('normalized', 'tpk')
      ->execute()
      ->single();

    // Creating via APIv4 should invalidate the cached map.
    $this->assertSame('100 tpk', $normalizer->normalize_addr("100 $rawValue"));

    AddressAbbreviation::update(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->addValue('normalized', 'tpke')
      ->execute();

    $this->assertSame('100 tpke', $normalizer->normalize_addr("100 $rawValue"));

    AddressAbbreviation::delete(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute();

    $this->assertSame("100 $rawValue", $normalizer->normalize_addr("100 $rawValue"));
  }

}
