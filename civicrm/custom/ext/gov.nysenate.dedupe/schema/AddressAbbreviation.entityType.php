<?php
use CRM_NYSS_Dedupe_ExtensionUtil as E;

return [
  'name' => 'AddressAbbreviation',
  'table' => 'address_abbreviations',
  'class' => 'CRM_NYSS_Dedupe_DAO_AddressAbbreviation',
  'getInfo' => fn() => [
    'title' => E::ts('Address Abbreviation'),
    'title_plural' => E::ts('Address Abbreviations'),
    'description' => E::ts('USPS street suffix abbreviation mappings used for address normalization and export.'),
    'label_field' => 'raw_value',
    'log' => TRUE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique AddressAbbreviation ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
    'raw_value' => [
      'title' => E::ts('Raw Value'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Common street suffix spelling or abbreviation (lowercase)'),
      'input_attrs' => [
        'maxlength' => 255,
      ],
    ],
    'long_form' => [
      'title' => E::ts('Long Form'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Official USPS primary street suffix long form'),
      'input_attrs' => [
        'maxlength' => 255,
      ],
    ],
    'normalized' => [
      'title' => E::ts('Normalized'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Official USPS standard street suffix abbreviation'),
      'input_attrs' => [
        'maxlength' => 255,
      ],
    ],
  ],
  'getIndices' => fn() => [
    'UI_raw_value' => [
      'fields' => [
        'raw_value' => TRUE,
      ],
      'unique' => TRUE,
    ],
    'index_long_form' => [
      'fields' => [
        'long_form' => TRUE,
      ],
    ],
    'index_normalized' => [
      'fields' => [
        'normalized' => TRUE,
      ],
    ],
  ],
  'getPaths' => fn() => [],
];
