<?php

/**
 * Contact Source (custom field 60, Contact_Source) options used by the
 * website integration. NYSS #18128
 *
 * The Contact Source option group is legacy-named
 * "voter_registration_status_20100309194635" (option group 64).
 *
 * Both records match on option_group_id + name. The code refers to these
 * options by name (CRM_NYSS_BAO_Integration_Website::WEBSITE_CONTACT_SOURCES)
 * and looks up the value with Website::getContactSourceValue(), so never
 * change a name. Never change a value either: it's what is stored in
 * civicrm_value_constituent_information_1.contact_source_60, and existing
 * contacts would lose their source.
 *
 * - Website Account: contacts created for logged-in website users. This
 *   option already exists on every instance; the extension adopts it as-is,
 *   with the same label, value, name and weight.
 * - Website (Anonymous): contacts created from anonymous website contact
 *   form submissions (CRM_NYSS_BAO_Integration_Website::SOURCE_ANONYMOUS).
 *   Contacts are created with it by Website::createContact().
 *
 * cleanup "never": disabling or uninstalling the extension must not delete
 * options that contacts use.
 */
return [
  [
    'name' => 'OptionValue_contact_source_website_account',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id:name' => 'voter_registration_status_20100309194635',
        'label' => 'Website Account',
        'value' => 'Website Account',
        'name' => 'website_account',
        'weight' => 21,
        'is_active' => TRUE,
      ],
      'match' => [
        'option_group_id',
        'name',
      ],
    ],
  ],
  [
    'name' => 'OptionValue_contact_source_website_anonymous',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'option_group_id:name' => 'voter_registration_status_20100309194635',
        'label' => 'Website (Anonymous)',
        'value' => 'website_anonymous',
        'name' => 'website_anonymous',
        'weight' => 22,
        'is_active' => TRUE,
      ],
      'match' => [
        'option_group_id',
        'name',
      ],
    ],
  ],
];
