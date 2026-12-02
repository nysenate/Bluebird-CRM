<?php

/**
 * A website contact form submission: a webform whose form_id is in CONTACT_FORM_IDS
 * (e.g. the Senator Contact form). Routing is shared with other webforms (see
 * WebFormEvent::isDeliverable()). NYSS #18128
 */
#[CRM_NYSS_Attribute_IssueRef('18128')]
class CRM_NYSS_BAO_Integration_WebsiteEvent_ContactFormEvent extends CRM_NYSS_BAO_Integration_WebsiteEvent_WebFormEvent {

  const ACTIVITY_TYPE = 'Contact Form';

  const ACTIVITY_TYPE_NAME = 'website_contact_form';

  /**
   * Website form IDs (event_info->form_id) of contact forms. target_only can
   * be set on any form, so it doesn't identify contact forms.
   */
  const CONTACT_FORM_IDS = ['senator_contact_webform'];

  /**
   * Whether the event info is from a contact form (exact form_id match).
   * Static so WebsiteEventFactory can pick the class before an event exists.
   */
  public static function isContactForm(object $event_info): bool {
    return in_array((string) ($event_info->form_id ?? ''), self::CONTACT_FORM_IDS, TRUE);
  }

}
