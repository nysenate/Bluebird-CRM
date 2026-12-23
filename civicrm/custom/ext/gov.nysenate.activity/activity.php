<?php

require_once 'activity.civix.php';

/**
 * Implements hook_civicrm_config().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_config
 */
function activity_civicrm_config(&$config) {
  _activity_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_install
 */
function activity_civicrm_install() {
  _activity_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_enable
 */
function activity_civicrm_enable() {
  _activity_civix_civicrm_enable();
}

function activity_civicrm_pageRun(&$page) {
  // Added - NYSS 11385 / Removed (deprecated) - NYSS 17345
  // See managed/SavedSearch_NYSS_My_Activities.mgd.php
  /*
  if ($pagename == 'CRM_Dashlet_Page_Activity') {
    CRM_Core_Resources::singleton()->addScript("
      CRM.$(function($) {
        $('li.widget-activity h3.widget-header').text('My Activities');
        $('th.crm-contact-activity-activity_date').html('Activity Date');
      });
    ");
  }
  */
}

function activity_civicrm_buildForm($formName, &$form) {
  /*Civi::log()->debug('activity_civicrm_buildForm', array(
    'formName' => $formName,
    'form' => $form,
  ));*/

  if ($formName == 'CRM_Activity_Form_Activity') {
      // NYSS 13050 assignee filter
    if ($form->elementExists('assignee_contact_id')) {
      $ele =& $form->getElement('assignee_contact_id');
      $apiParams = json_decode($ele->_attributes['data-api-params'], TRUE);
      $staffGroupID = civicrm_api3('group', 'getvalue',
        ['name' => 'Office_Staff', 'return' => 'id']);
      $apiParams['params']['group'] = $staffGroupID;
      $ele->_attributes['data-api-params'] = json_encode($apiParams);
      $ele->_attributes['data-create-links'] = FALSE;
    }

      // NYSS 3153
      // NYSS 6567
      // NYSS 17735
      _activity_buildForm_unfreeze_activity_type($form);

      // NYSS 6567
      _activity_buildForm_fix_activity_type($form);

  }
}

/** NYSS 6567
 * If inbound email, add "Inbound Email" to select list (which will be readonly) so that it appears on screen
 * This probably won't be needed after PR https://github.com/civicrm/civicrm-core/pull/34431 has been
 * merged into CiviCore.
 */
#[CRM_NYSS_Attribute_IssueRef(6567)]
function _activity_buildForm_fix_activity_type(&$form) {
    if ($form->_activityTypeName == 'Inbound Email') {
        if ($form->elementExists('activity_type_id')) {
            $ele = $form->getElement('activity_type_id');
            $ele->addOption($form->_activityTypeName, $form->_activityTypeId);
        }
    }
}

#[CRM_NYSS_Attribute_IssueRef(17735,3153,6567,18128)]
function _activity_buildForm_unfreeze_activity_type(&$form) {
    if ($form->_activityTypeId && ($form->_action & CRM_Core_Action::UPDATE)) {
        $option_values = \Civi\Api4\OptionValue::get(FALSE)
            ->addSelect('id', 'is_reserved', 'is_active', 'name', 'option_group_id:name')
            ->addWhere('option_group_id:name', '=', 'activity_type')
            ->addWhere('is_reserved', '=', FALSE)
            ->addWhere('is_active', '=', TRUE)
            ->addWhere('component_id', 'IS NULL')
            ->addWhere('value', '=', $form->_activityTypeId)
            ->setLimit(1)
            ->execute();

        // If the activity type was returned in the above API query, then
        // it is reasonably ok to change. If it wasn't returned, then it's reserved, inactive, or
        // should probably be left alone.
        if ($option_values->count() > 0) {
            if ($form->elementExists('activity_type_id')) {
                $ele =& $form->getElement('activity_type_id');
                $ele->unfreeze();

                // The Activity Type field lists every activity type,
                // but the user shouldn't have access to all of these activity types.
                // So, we grab a refined list of activity types from the
                // Schedule Follow-Up section of the form.
                $allowed_types = array_map('strval', array_keys($form->_fields['followup_activity_type_id']['attributes']));
                $allowed_types[] = (string) $form->_activityTypeId;
                $ele->_options = array_values(array_filter($ele->_options,
                    fn($option) => in_array((string) $option['attr']['value'], $allowed_types, TRUE)));
            }
        }
    }
}

#[CRM_NYSS_Attribute_IssueRef(5507, 18832)]
function activity_civicrm_recent(&$recentArray) {
    foreach ($recentArray as &$item) {
        // NYSS #5507 -- don't show edit link to users that don't have permission to that page (like volunteers)
        if (($item['entity_type'] ?? NULL) === 'Activity' && !empty($item['edit_url'])) {
            if (!CRM_Activity_BAO_Activity::checkPermission($item['entity_id'], CRM_Core_Action::UPDATE)) {
                unset($item['edit_url']);
            }
        }
    }
    unset($item);
}

#[CRM_NYSS_Attribute_IssueRef(5507, 18832)]
function activity_civicrm_links($op, $objectName, $objectId, &$links, &$mask, &$values) {
    // NYSS #5507 -- don't show edit link in activity listings (dashlet, contact Activities tab)
    // to users that don't have permission to edit that activity (like volunteers)
    if ($op !== 'activity.tab.row' || empty($objectId)) {
        return;
    }
    foreach ($links as $key => $link) {
        if (($link['bit'] ?? NULL) === CRM_Core_Action::UPDATE && (!$mask || ($mask & CRM_Core_Action::UPDATE))) {
            if (!CRM_Activity_BAO_Activity::checkPermission($objectId, CRM_Core_Action::UPDATE)) {
                unset($links[$key]);
            }
        }
    }
}

function activity_civicrm_alterMailParams(&$params, $context) {
  /*Civi::log()->debug(__FUNCTION__, [
    'params' => $params,
    'context' => $context,
  ]);*/

  //13404
  if ($context == 'singleEmail' &&
    strpos($params['subject'], 'Constituent Activity') !== FALSE
  ) {
    $userID = CRM_Core_Session::singleton()->getLoggedInContactID();
    if (!empty($userID)) {
      [$userName, $userEmail] = CRM_Contact_BAO_Contact_Location::getEmailDetails($userID);

      if (!empty($userEmail)) {
        $checkEmail = toCheckEmail($userEmail, 'assignee');
        if (empty($checkEmail['assignee'])) {
          $fromEmail = trim("$userName <$userEmail>");
        }
      }
    }

    if (empty($fromEmail)) {
      $systemFromDefault = CRM_Core_OptionGroup::values('from_email_address', FALSE, FALSE, FALSE, ' AND is_default = 1 ');
      $fromEmail = $systemFromDefault[1];
    }

    $params['from'] = $fromEmail;
  }
}
