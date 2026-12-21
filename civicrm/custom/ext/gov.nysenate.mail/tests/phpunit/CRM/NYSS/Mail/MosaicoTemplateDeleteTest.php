<?php
declare(strict_types = 1);

use Civi\Test\EndToEndInterface;

/**
 * NYSS #13780, #17542 - who may delete Mosaico templates.
 *
 * The 'delete Mosaico templates' permission (declared and enforced by the
 * mosaicoextras extension) is the only thing that grants this to non-admins
 * such as Office Administrators and Office Managers. These tests guard against
 * that permission path breaking, since gov.nysenate.mail no longer has its own
 * role-based override.
 *
 * Permissions are faked via CRM_NYSS_Mail_TestPermission.
 *
 * Run from the extension directory:
 *   INSTANCE=<instance> HTTP_HOST=<instance> phpunit
 *
 * @group e2e
 */
class CRM_NYSS_Mail_MosaicoTemplateDeleteTest extends \PHPUnit\Framework\TestCase implements EndToEndInterface {

  private CRM_NYSS_Mail_TestPermission $permission;

  private $original_permission_class;

  public static function setUpBeforeClass(): void {
    \Civi\Test::e2e()->installMe(__DIR__)->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->assertTrue(
      CRM_Extension_System::singleton()->getMapper()->isActiveModule('mosaicoextras'),
      'mosaicoextras is not enabled on this instance; it provides the "delete Mosaico templates" permission.'
    );

    $config = CRM_Core_Config::singleton();
    $this->original_permission_class = $config->userPermissionClass;
    $this->permission = new CRM_NYSS_Mail_TestPermission();
    $config->userPermissionClass = $this->permission;
  }

  public function tearDown(): void {
    CRM_Core_Config::singleton()->userPermissionClass = $this->original_permission_class;
    parent::tearDown();
  }

  public function testDeletePermissionAllowsDelete(): void {
    $this->permission->granted_permissions = ['access CiviCRM', 'delete Mosaico templates'];

    $this->assertTrue($this->canDeleteViaApi());
    $this->assertTrue(CRM_Mosaico_Utils::getAngularSettings()['canDelete']);
  }

  public function testWithoutDeletePermissionDeleteIsDenied(): void {
    $this->permission->granted_permissions = ['access CiviCRM'];

    $this->assertFalse($this->canDeleteViaApi());
    $this->assertFalse(CRM_Mosaico_Utils::getAngularSettings()['canDelete']);
  }

  private function canDeleteViaApi(): bool {
    return Civi::service('civi_api_kernel')->runAuthorize('MosaicoTemplate', 'delete', [
      'version' => 3,
      'check_permissions' => 1,
    ]);
  }

}
