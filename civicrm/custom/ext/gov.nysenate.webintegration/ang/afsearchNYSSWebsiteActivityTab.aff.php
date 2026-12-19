<?php
use CRM_NYSS_WebIntegration_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Website Activity'),
  'placement' => [
    'contact_summary_tab',
  ],
  'placement_filters' => [
    'contact_type' => [
      'Individual',
    ],
  ],
  'placement_weight' => 500,
  'icon' => 'fa-pen-to-square',
  'permission' => [
    'access CiviCRM',
    'view all contacts',
  ],
  'permission_operator' => 'AND',
];
