<?php
declare(strict_types = 1);

// phpcs:disable PSR1.Files.SideEffects
require_once 'nyss_web_activity.civix.php';
// phpcs:enable

use CRM_NyssWebActivity_ExtensionUtil as E;

/**
 * Implements hook_civicrm_config().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_config/
 */
function nyss_web_activity_civicrm_config(\CRM_Core_Config $config): void {
  _nyss_web_activity_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_install
 */
function nyss_web_activity_civicrm_install(): void {
  _nyss_web_activity_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_enable
 */
function nyss_web_activity_civicrm_enable(): void {
  _nyss_web_activity_civix_civicrm_enable();
}
