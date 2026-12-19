<?php
use CRM_NYSS_WebIntegration_ExtensionUtil as E;

return [
  'name' => 'NyssWebActivity',
  'table' => 'nyss_web_activity',
  'class' => 'CRM_NYSS_WebIntegration_DAO_NyssWebActivity',
  'getInfo' => fn() => [
    'title' => E::ts('NYSS Website Activity'),
    'title_plural' => E::ts('NYSS Website Activities'),
    'description' => E::ts('Log of constituent activity events from the NYSS website'),
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique ID'),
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
    'type' => [
      'title' => E::ts('Activity Type'),
      'sql_type' => 'varchar(50)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Website activity event type (e.g. Bill, Issue, Committee, Petition, Account)'),
      'input_attrs' => [
        'maxlength' => 50,
      ],
      'pseudoconstant' => [
        'callback' => ['CRM_NYSS_WebIntegration_BAO_NyssWebActivity', 'webActivityTypes'],
        'suffixes' => [
          'label',
        ],
      ],
    ],
    'created_date' => [
      'title' => E::ts('Created Date'),
      'sql_type' => 'datetime',
      'input_type' => 'Select Date',
      'required' => TRUE,
      'description' => E::ts('Date and time the website activity occurred'),
    ],
    'details' => [
      'title' => E::ts('Details'),
      'sql_type' => 'varchar(510)',
      'input_type' => 'Text',
      'default' => NULL,
      'description' => E::ts('Human-readable summary of the website activity'),
      'input_attrs' => [
        'maxlength' => 510,
      ],
    ],
    'data' => [
      'title' => E::ts('Data'),
      'sql_type' => 'text',
      'input_type' => 'TextArea',
      'default' => NULL,
      'description' => E::ts('Additional details to reference the stored record.'),
    ],
  ],
  'getIndices' => fn() => [
    'type' => [
      'fields' => [
        'type' => TRUE,
      ],
    ],
    'contact_id' => [
      'fields' => [
        'contact_id' => TRUE,
      ],
    ],
  ],
  'getPaths' => fn() => [],
];
