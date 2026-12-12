<?php
declare(strict_types = 1);

use CRM_NYSS_WebIntegration_ExtensionUtil as E;

final class CRM_NYSS_WebIntegration_BAO_NyssWebAccount extends CRM_NYSS_WebIntegration_DAO_NyssWebAccount {

  public static function accountActions(): array {
    return [
      'account created' => E::ts('Account Created'),
      'created' => E::ts('Created'),
      'account deleted' => E::ts('Account Deleted'),
      'login' => E::ts('Login'),
      'logout' => E::ts('Logout'),
    ];
  }

}
