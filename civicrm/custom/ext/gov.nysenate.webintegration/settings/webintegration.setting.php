<?php

/*
 * Settings metadata file
 */
return [
  // NYSS #18128
  'webintegration_contact_form_ids' => [
    'name' => 'webintegration_contact_form_ids',
    'group' => 'webintegration',
    'group_name' => 'domain',
    'type' => 'String',
    'default' => 'senator_contact_webform',
    'add' => '1.3',
    'is_domain' => 1,
    'is_contact' => 0,
    'description' => 'Website contact form IDs',
    'help_text' => 'Comma-separated list of form ids that should be recognized as contact forms instead of questionnaires. Set from bluebird.cfg website.contact_form_ids.',
  ],
];
