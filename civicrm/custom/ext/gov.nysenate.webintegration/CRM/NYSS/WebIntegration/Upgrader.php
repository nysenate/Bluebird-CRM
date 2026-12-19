<?php

/**
 * Collection of upgrade steps.
 */
class CRM_NYSS_WebIntegration_Upgrader extends CRM_Extension_Upgrader_Base {

  // By convention, functions that look like "function upgrade_NNNN()" are
  // upgrade tasks. They are executed in order (like Drupal's hook_update_N).

  /**
   * Example: Run an external SQL script when the module is installed.
   */
  public function install() {
    $this->executeSqlFile('../sql/install.sql');

    //create activity types: Website Direct/Contextual Message
    try {
      $at = civicrm_api3('option_value', 'get', [
        'option_group_name' => 'activity_type',
        'name' => 'website_direct_message',
      ]);
      if (empty($at['count'])) {
        civicrm_api3('option_value', 'create', [
          'option_group_id' => 'activity_type',
          'name' => 'website_direct_message',
          'label' => 'Website Direct Message',
          'is_reserved' => true,
          'is_active' => true,
        ]);
      }

      $at = civicrm_api3('option_value', 'get', [
        'option_group_name' => 'activity_type',
        'name' => 'website_contextual_message',
      ]);
      if (empty($at['count'])) {
        civicrm_api3('option_value', 'create', [
          'option_group_id' => 'activity_type',
          'name' => 'website_contextual_message',
          'label' => 'Website Contextual Message',
          'is_reserved' => true,
          'is_active' => true,
        ]);
      }
    }
    catch (CRM_Core_Exception $e) {
      Civi::log()->debug('install', ['$e' => $e]);
    }
  }

  /**
   * Upgrade from version 1.0 to 1.1
   *
   */
  public function upgrade_1001() {
    $this->ctx->log->info('Applying upgrade step 1001 in CRM_NYSS_WebIntegration_Upgrader');
    // NYSS #16799 New field to store survey field data as JSON
    $results = \Civi\Api4\CustomField::create(FALSE)
      ->addValue('custom_group_id.name', 'Website_Survey')
      ->addValue('name', 'survey_data')
      ->addValue('data_type', 'Memo')
      ->addValue('is_searchable', FALSE)
      ->addValue('is_required', FALSE)
      ->addValue('label', 'Survey Data')
      ->addValue('html_type', 'TextArea')
      ->addValue('is_active', TRUE)
      ->addValue('is_view', TRUE)
      ->execute();

    $this->ctx->log->debug($results);
    if ($results->first()) {
      return TRUE;
    }
  }

  /**
   * Upgrade from version 1.1 to 1.2
   *
   * Website form IDs are no longer numeric (e.g. "senator_contact_webform"),
   * so Website_Survey.Survey_ID changes from Int to String. Updating through
   * the API lets core ALTER the value table, the log table, and the triggers.
   * Existing numeric IDs are kept as strings.
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public function upgrade_1002() {
    $this->ctx->log->info('Applying upgrade step 1002 in CRM_NYSS_WebIntegration_Upgrader');

    $field = \Civi\Api4\CustomField::get(FALSE)
      ->addSelect('id', 'data_type')
      ->addWhere('custom_group_id.name', '=', 'Website_Survey')
      ->addWhere('name', '=', 'Survey_ID')
      ->execute()
      ->single();

    if ($field['data_type'] === 'String') {
      $this->ctx->log->info('Website_Survey.Survey_ID is already a String field; nothing to do');
      return TRUE;
    }

    \Civi\Api4\CustomField::update(FALSE)
      ->addWhere('id', '=', $field['id'])
      ->addValue('data_type', 'String')
      ->addValue('html_type', 'Text')
      ->addValue('text_length', 255)
      ->execute()
      ->single();

    return TRUE;
  }

  /**
   * Upgrade from version 1.2 to 1.3
   *
   * Contact form submissions get their own activity type, "Website Contact
   * Form" (see CRM_NYSS_BAO_Integration_WebsiteEvent_ContactFormEvent), and
   * the Website_Survey custom data, which both activity types use, gets
   * generic "Website Form" / "Web Form ..." labels. Machine names, tables and
   * columns are unchanged, and the "Website Survey" activity type keeps its
   * label (it is used for questionnaires). Safe to run more than once.
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  public function upgrade_1003() {
    $this->ctx->log->info('Applying upgrade step 1003 in CRM_NYSS_WebIntegration_Upgrader');

    // 1. "Website Contact Form" activity type. It's a managed entity
    // (managed/OptionValue_activity_type_website_contact_form.mgd.php), but
    // managed entities are reconciled after extension upgrade steps run, so
    // reconcile this extension's now: step 2 needs the type's value.
    \Civi\Api4\Managed::reconcile(FALSE)
      ->addModule(CRM_NYSS_WebIntegration_ExtensionUtil::LONG_NAME)
      ->execute();
    $activity_type_value = \Civi\Api4\OptionValue::get(FALSE)
      ->addSelect('value')
      ->addWhere('option_group_id:name', '=', 'activity_type')
      ->addWhere('name', '=', 'website_contact_form')
      ->execute()
      ->single()['value'];

    // 2. Website_Survey custom group: generic title, and its fields also
    // apply to the new activity type
    $group = \Civi\Api4\CustomGroup::get(FALSE)
      ->addSelect('id', 'extends_entity_column_value')
      ->addWhere('name', '=', 'Website_Survey')
      ->execute()
      ->single();
    $activity_types = (array) ($group['extends_entity_column_value'] ?? []);
    if (!in_array((string) $activity_type_value, array_map('strval', $activity_types), TRUE)) {
      $activity_types[] = $activity_type_value;
    }
    \Civi\Api4\CustomGroup::update(FALSE)
      ->addWhere('id', '=', $group['id'])
      ->addValue('title', 'Website Form')
      // core reads 'extends' whenever extends_entity_column_value is saved
      ->addValue('extends', 'Activity')
      ->addValue('extends_entity_column_value', array_values($activity_types))
      ->execute();

    // 3. Field labels
    $labels = [
      'Survey_Name' => 'Web Form Name',
      'Survey_ID' => 'Web Form ID',
      'survey_data' => 'Web Form Data',
    ];
    foreach ($labels as $field_name => $label) {
      \Civi\Api4\CustomField::update(FALSE)
        ->addWhere('custom_group_id', '=', $group['id'])
        ->addWhere('name', '=', $field_name)
        ->addValue('label', $label)
        ->execute()
        ->single();
    }

    return TRUE;
  }

  /**
   * Replace legacy websiteActivityStream dashlet with the Afform SearchDisplay
   * dashlet (afsearchNYSSWebsiteActivityDashlet).
   */
  #[CRM_NYSS_Attribute_IssueRef('19482')]
  public function upgrade_1004() {
    $this->ctx->log->info('Applying upgrade step 1004 in CRM_NYSS_WebIntegration_Upgrader');

    $oldDashlet = \Civi\Api4\Dashboard::get(FALSE)
      ->addSelect('id')
      ->addWhere('name', '=', 'websiteActivityStream')
      ->execute()
      ->first();

    if (!$oldDashlet) {
      return TRUE;
    }

    // Clear AfformScanner's cache and reconcile managed entities so the new
    // Afform dashlet exists in civicrm_dashboard during this upgrade step.
    Civi::cache('long')->clear();
    \Civi\Api4\Managed::reconcile(FALSE)
      ->addModule(CRM_NYSS_WebIntegration_ExtensionUtil::LONG_NAME)
      ->addModule('org.civicrm.afform')
      ->execute();

    $newDashlet = \Civi\Api4\Dashboard::get(FALSE)
      ->addSelect('id')
      ->addWhere('name', '=', 'afsearchNYSSWebsiteActivityDashlet')
      ->execute()
      ->first();

    if (!$newDashlet) {
      throw new \CRM_Core_Exception('New dashlet afsearchNYSSWebsiteActivityDashlet not found after managed entity reconciliation.');
    }

    $oldId = (int) $oldDashlet['id'];
    $newId = (int) $newDashlet['id'];

    // Remove legacy assignments for contacts that already have the new dashlet,
    // then point remaining legacy assignments to the new dashlet.
    CRM_Core_DAO::executeQuery("
      DELETE dc_old
      FROM civicrm_dashboard_contact dc_old
      INNER JOIN civicrm_dashboard_contact dc_new
        ON dc_new.contact_id = dc_old.contact_id AND dc_new.dashboard_id = %2
      WHERE dc_old.dashboard_id = %1
    ", [
      1 => [$oldId, 'Integer'],
      2 => [$newId, 'Integer'],
    ]);

    CRM_Core_DAO::executeQuery("
      UPDATE civicrm_dashboard_contact
      SET dashboard_id = %2
      WHERE dashboard_id = %1
    ", [
      1 => [$oldId, 'Integer'],
      2 => [$newId, 'Integer'],
    ]);

    \Civi\Api4\Dashboard::delete(FALSE)
      ->addWhere('id', '=', $oldId)
      ->execute();

    return TRUE;
  }


  /**
   * Example: Run an external SQL script when the module is uninstalled.
   *
  public function uninstall() {
   $this->executeSqlFile('sql/myuninstall.sql');
  }

  /**
   * Example: Run a simple query when a module is enabled.
   *
  public function enable() {
    CRM_Core_DAO::executeQuery('UPDATE foo SET is_active = 1 WHERE bar = "whiz"');
  }

  /**
   * Example: Run a simple query when a module is disabled.
   *
  public function disable() {
    CRM_Core_DAO::executeQuery('UPDATE foo SET is_active = 0 WHERE bar = "whiz"');
  }

  /**
   * Example: Run a couple simple queries.
   *
   * @return TRUE on success
   * @throws Exception
   *
  public function upgrade_4200() {
    $this->ctx->log->info('Applying update 4200');
    CRM_Core_DAO::executeQuery('UPDATE foo SET bar = "whiz"');
    CRM_Core_DAO::executeQuery('DELETE FROM bang WHERE willy = wonka(2)');
    return TRUE;
  } // */


  /**
   * Example: Run an external SQL script.
   *
   * @return TRUE on success
   * @throws Exception
  public function upgrade_4201() {
    $this->ctx->log->info('Applying update 4201');
    // this path is relative to the extension base dir
    $this->executeSqlFile('sql/upgrade_4201.sql');
    return TRUE;
  } // */


  /**
   * Example: Run a slow upgrade process by breaking it up into smaller chunk.
   *
   * @return TRUE on success
   * @throws Exception
  public function upgrade_4202() {
    $this->ctx->log->info('Planning update 4202'); // PEAR Log interface

    $this->addTask(ts('Process first step'), 'processPart1', $arg1, $arg2);
    $this->addTask(ts('Process second step'), 'processPart2', $arg3, $arg4);
    $this->addTask(ts('Process second step'), 'processPart3', $arg5);
    return TRUE;
  }
  public function processPart1($arg1, $arg2) { sleep(10); return TRUE; }
  public function processPart2($arg3, $arg4) { sleep(10); return TRUE; }
  public function processPart3($arg5) { sleep(10); return TRUE; }
  // */


  /**
   * Example: Run an upgrade with a query that touches many (potentially
   * millions) of records by breaking it up into smaller chunks.
   *
   * @return TRUE on success
   * @throws Exception
  public function upgrade_4203() {
    $this->ctx->log->info('Planning update 4203'); // PEAR Log interface

    $minId = CRM_Core_DAO::singleValueQuery('SELECT coalesce(min(id),0) FROM civicrm_contribution');
    $maxId = CRM_Core_DAO::singleValueQuery('SELECT coalesce(max(id),0) FROM civicrm_contribution');
    for ($startId = $minId; $startId <= $maxId; $startId += self::BATCH_SIZE) {
      $endId = $startId + self::BATCH_SIZE - 1;
      $title = ts('Upgrade Batch (%1 => %2)', array(
        1 => $startId,
        2 => $endId,
      ));
      $sql = '
        UPDATE civicrm_contribution SET foobar = whiz(wonky()+wanker)
        WHERE id BETWEEN %1 and %2
      ';
      $params = array(
        1 => array($startId, 'Integer'),
        2 => array($endId, 'Integer'),
      );
      $this->addTask($title, 'executeSql', $sql, $params);
    }
    return TRUE;
  } // */

}
