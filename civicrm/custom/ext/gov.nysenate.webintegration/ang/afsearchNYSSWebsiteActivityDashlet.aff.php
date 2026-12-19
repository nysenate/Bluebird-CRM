<?php
use CRM_NYSS_WebIntegration_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Website Activity Stream'),
  'placement' => [
    'dashboard_dashlet',
  ],
  'icon' => 'fa-globe',
  'permission' => [
    'access CiviCRM',
    'view all contacts',
  ],
];
