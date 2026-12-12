<?php

/**
 * @property int|string|null $id
 * @property int|string $contact_id
 * @property string|null $action
 * @property string|null $created_date
 */
class CRM_NYSS_WebIntegration_DAO_NyssWebAccount extends CRM_NYSS_WebIntegration_DAO_Base {

  /**
   * Required by older versions of CiviCRM (<5.74).
   * @var string
   */
  public static $_tableName = 'nyss_web_account';

}
