<?php
use CRM_NYSS_WebIntegration_ExtensionUtil as E;

return [
  [
    'name' => 'SavedSearch_NYSS_Website_Activities',
    'entity' => 'SavedSearch',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'NYSS_Website_Activities',
        'label' => E::ts('NYSS Website Activities'),
        'api_entity' => 'NyssWebActivity',
        'api_params' => [
          'version' => 4,
          'select' => [
            'contact_id.sort_name',
            'type',
            'created_date',
            'details',
          ],
          'orderBy' => [],
          'where' => [],
          'groupBy' => [],
          'join' => [],
          'having' => [],
        ],
      ],
      'match' => ['name'],
    ],
  ],
  [
    'name' => 'SavedSearch_NYSS_Website_Activities_SearchDisplay_NYSS_Website_Activity_Dashlet',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'NYSS_Website_Activity_Dashlet',
        'label' => E::ts('NYSS Website Activity Dashlet'),
        'saved_search_id.name' => 'NYSS_Website_Activities',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['created_date', 'DESC'],
          ],
          'limit' => 10,
          'pager' => [
            'show_count' => TRUE,
            'expose_limit' => TRUE,
          ],
          'placeholder' => 5,
          'actions' => FALSE,
          'classes' => ['table', 'table-striped'],
          'columnMode' => 'custom',
          'columns' => [
            [
              'type' => 'field',
              'key' => 'contact_id.sort_name',
              'label' => E::ts('Contact'),
              'sortable' => TRUE,
              'link' => [
                'path' => '',
                'entity' => 'Contact',
                'action' => 'view',
                'join' => 'contact_id',
                'target' => '',
                'task' => '',
              ],
              'title' => E::ts('View Contact'),
            ],
            [
              'type' => 'field',
              'key' => 'type',
              'label' => E::ts('Type'),
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'created_date',
              'label' => E::ts('Date'),
              'sortable' => TRUE,
              'format' => 'dateformatshortdate',
              'title' => NULL,
            ],
            [
              'type' => 'field',
              'key' => 'details',
              'label' => E::ts('Details'),
              'sortable' => TRUE,
            ],
          ],
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
  [
    'name' => 'SavedSearch_NYSS_Website_Activities_SearchDisplay_NYSS_Website_Activity_Tab',
    'entity' => 'SearchDisplay',
    'cleanup' => 'unused',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'NYSS_Website_Activity_Tab',
        'label' => E::ts('NYSS Website Activity Tab'),
        'saved_search_id.name' => 'NYSS_Website_Activities',
        'type' => 'table',
        'settings' => [
          'description' => NULL,
          'sort' => [
            ['created_date', 'DESC'],
          ],
          'limit' => 50,
          'pager' => [
            'show_count' => TRUE,
          ],
          'placeholder' => 5,
          'actions' => FALSE,
          'classes' => [
            'table',
            'table-striped',
            'crm-sticky-header',
          ],
          'columnMode' => 'custom',
          'columns' => [
            [
              'type' => 'field',
              'key' => 'type',
              'label' => E::ts('Type'),
              'sortable' => TRUE,
            ],
            [
              'type' => 'field',
              'key' => 'created_date',
              'label' => E::ts('Date'),
              'sortable' => TRUE,
              'format' => '',
              'title' => NULL,
            ],
            [
              'type' => 'field',
              'key' => 'details',
              'label' => E::ts('Details'),
              'sortable' => TRUE,
            ],
          ],
        ],
      ],
      'match' => [
        'saved_search_id',
        'name',
      ],
    ],
  ],
];
