<?php
declare(strict_types = 1);
namespace Civi\Api4;

use Civi\Test\Api4TestTrait;
use Civi\Test\EndToEndInterface;
use Civi\Test\TransactionalInterface;

/**
 * CRUD tests for the NyssWebAccount APIv4 entity.
 *
 * Run from the extension directory:
 *   INSTANCE=<instance> HTTP_HOST=bluebird.crm.nysenate.gov phpunit9 tests/phpunit/Civi/Api4/NyssWebAccountTest.php
 *
 * @group e2e
 */
class NyssWebAccountTest extends \PHPUnit\Framework\TestCase implements EndToEndInterface, TransactionalInterface {

  use Api4TestTrait;

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->installMe(__DIR__)
      ->apply();
  }

  public function testCrud(): void {
    $contact = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Test')
      ->addValue('last_name', 'Constituent')
      ->execute()
      ->single();

    // Create
    $created = NyssWebAccount::create(FALSE)
      ->addValue('contact_id', $contact['id'])
      ->addValue('action', 'created')
      ->addValue('created_date', '2026-12-01 10:30:00')
      ->execute()
      ->single();

    $this->assertNotEmpty($created['id']);
    $this->assertSame((int) $contact['id'], $created['contact_id']);
    $this->assertSame('created', $created['action']);

    // Read (including FK join to Contact)
    $fetched = NyssWebAccount::get(FALSE)
      ->addSelect('*', 'contact_id.sort_name')
      ->addWhere('id', '=', $created['id'])
      ->execute()
      ->single();

    $this->assertSame($created['id'], $fetched['id']);
    $this->assertSame('2026-12-01 10:30:00', $fetched['created_date']);
    $this->assertSame('Constituent, Test', $fetched['contact_id.sort_name']);

    // Update
    $updated = NyssWebAccount::update(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->addValue('action', 'login')
      ->execute()
      ->single();

    $this->assertSame('login', $updated['action']);

    // Delete
    NyssWebAccount::delete(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute();

    $afterDelete = NyssWebAccount::get(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute();

    $this->assertCount(0, $afterDelete);
  }

}
