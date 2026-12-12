<?php

/**
 * @property int|string|null $id
 * @property int|string $contact_id
 * @property string $type
 * @property string $created_date
 * @property string|null $details
 * @property string|null $data
 */
class CRM_NYSS_WebIntegration_DAO_NyssWebActivity extends CRM_NYSS_WebIntegration_DAO_Base {

  /**
   * Required by older versions of CiviCRM (<5.74).
   * @var string
   */
  public static $_tableName = 'nyss_web_activity';

}
