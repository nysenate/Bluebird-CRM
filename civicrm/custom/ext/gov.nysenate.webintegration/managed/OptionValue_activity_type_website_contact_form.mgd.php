<?php

/**
 * "Website Contact Form" activity type. NYSS #18128
 *
 * Contact form submissions from the public website are recorded as this
 * activity type (CRM_NYSS_BAO_Integration_WebsiteEvent_ContactFormEvent);
 * questionnaires stay "Website Survey". The Website_Survey custom data
 * extends both types (see CRM_NYSS_WebIntegration_Upgrader::upgrade_1003()).
 *
 * Matches on option_group_id + name, so an instance that already has the
 * type adopts it. The code refers to it by name, so never change the name.
 *
 * filter = 1 keeps it out of the activity types users can add by hand
 * (like core's Inbound Email); only process.php creates these activities.
 * Existing activities still show in searches and filters.
 *
 * cleanup "never": disabling or uninstalling the extension must not delete
 * a type that activities use.
 */
return [
  [
    'name' => 'OptionValue_activity_type_website_contact_form',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id:name' => 'activity_type',
        'name' => 'website_contact_form',
        'label' => 'Website Contact Form',
        'description' => 'Contact form messages received through the public website.',
        'icon' => 'fa-envelope-o',
        'filter' => 1,
        'is_reserved' => TRUE,
        'is_active' => TRUE,
      ],
      'match' => [
        'option_group_id',
        'name',
      ],
    ],
  ],
];
