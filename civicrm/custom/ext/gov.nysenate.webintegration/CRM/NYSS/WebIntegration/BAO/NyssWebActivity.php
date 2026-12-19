<?php

/**
 */
class CRM_NYSS_WebIntegration_BAO_NyssWebActivity extends CRM_NYSS_WebIntegration_DAO_NyssWebActivity {

  public static function webActivityTypes(): array {
    return [
      'Bill' => 'Bill',
      'Issue' => 'Issue',
      'Committee' => 'Committee',
      'Direct Message' => 'Direct Message',
      'Context Message' => 'Context Message',
      'Survey' => 'Survey',
      'Contact Form' => 'Contact Form',
      'Petition' => 'Petition',
      'Account' => 'Account',
      'Profile' => 'Profile',
    ];
  }

}
