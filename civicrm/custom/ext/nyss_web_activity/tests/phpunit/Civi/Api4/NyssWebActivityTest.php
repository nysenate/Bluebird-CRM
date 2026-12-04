<?php
declare(strict_types = 1);
namespace Civi\Api4;

use Civi\Test\Api4TestTrait;
use Civi\Test\EndToEndInterface;
use Civi\Test\TransactionalInterface;

/**
 * CRUD tests for the NyssWebActivity APIv4 entity.
 *
 * Run from the extension directory:
 *   HTTP_HOST=bluebird.crm.nysenate.gov phpunit9 tests/phpunit/Civi/Api4/NyssWebActivityTest.php
 *
 * @group e2e
 */
class NyssWebActivityTest extends \PHPUnit\Framework\TestCase implements EndToEndInterface, TransactionalInterface {

  use Api4TestTrait;

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
  }

  public function tearDown(): void {
    parent::tearDown();
  }

  public function testCrud(): void {
    $contact = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Test')
      ->addValue('last_name', 'Constituent')
      ->execute()
      ->single();

    // Create
    $created = NyssWebActivity::create(FALSE)
      ->addValue('contact_id', $contact['id'])
      ->addValue('type', 'Bill')
      ->addValue('created_date', '2026-12-01 10:30:00')
      ->addValue('details', 'follow :: S1234-2025 (Krueger)')
      ->addValue('data', '{"bill_id": 1234}')
      ->execute()
      ->single();

    $this->assertNotEmpty($created['id']);
    $this->assertSame((int) $contact['id'], $created['contact_id']);
    $this->assertSame('Bill', $created['type']);
    $this->assertSame('follow :: S1234-2025 (Krueger)', $created['details']);
    $this->assertSame('{"bill_id": 1234}', $created['data']);

    // Read (including FK join to Contact)
    $fetched = NyssWebActivity::get(FALSE)
      ->addSelect('*', 'contact_id.sort_name')
      ->addWhere('id', '=', $created['id'])
      ->execute()
      ->single();

    $this->assertSame($created['id'], $fetched['id']);
    $this->assertSame('2026-12-01 10:30:00', $fetched['created_date']);
    $this->assertSame('Constituent, Test', $fetched['contact_id.sort_name']);

    // Update
    $updated = NyssWebActivity::update(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->addValue('type', 'Issue')
      ->addValue('details', 'follow :: Clean Energy')
      ->addValue('data', '')
      ->execute()
      ->single();

    $this->assertSame('Issue', $updated['type']);
    $this->assertSame('follow :: Clean Energy', $updated['details']);
    $this->assertNull($updated['data']);

    // Delete
    NyssWebActivity::delete(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute();

    $afterDelete = NyssWebActivity::get(FALSE)
      ->addWhere('id', '=', $created['id'])
      ->execute();

    $this->assertCount(0, $afterDelete);
  }

}
