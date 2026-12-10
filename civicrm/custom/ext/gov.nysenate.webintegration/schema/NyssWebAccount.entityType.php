<?php
use CRM_NYSS_WebIntegration_ExtensionUtil as E;

return [
  'name' => 'NyssWebAccount',
  'table' => 'nyss_web_account',
  'class' => 'CRM_NYSS_WebIntegration_DAO_NyssWebAccount',
  'getInfo' => fn() => [
    'title' => E::ts('NYSS Website Account'),
    'title_plural' => E::ts('NYSS Website Accounts'),
    'description' => E::ts('Log of constituent website account events from the NYSS website'),
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique NyssWebAccount ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
    'contact_id' => [
      'title' => E::ts('Contact ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'EntityRef',
      'required' => TRUE,
      'description' => E::ts('FK to Contact'),
      'entity_reference' => [
        'entity' => 'Contact',
        'key' => 'id',
        'on_delete' => 'CASCADE',
      ],
    ],
    'action' => [
      'title' => E::ts('Action'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'default' => NULL,
      'description' => E::ts('Website account action (e.g. account created, created, account deleted, login, logout)'),
      'input_attrs' => [
        'maxlength' => 255,
      ],
      'pseudoconstant' => [
        'callback' => ['CRM_NYSS_WebIntegration_BAO_NyssWebAccount', 'accountActions'],
        'suffixes' => [
          'label',
        ],
      ],
    ],
    'created_date' => [
      'title' => E::ts('Created Date'),
      'sql_type' => 'datetime',
      'input_type' => 'Select Date',
      'default' => NULL,
      'description' => E::ts('Date and time the website account event occurred'),
    ],
  ],
  'getIndices' => fn() => [
    'contact_id' => [
      'fields' => [
        'contact_id' => TRUE,
      ],
    ],
  ],
  'getPaths' => fn() => [],
];
