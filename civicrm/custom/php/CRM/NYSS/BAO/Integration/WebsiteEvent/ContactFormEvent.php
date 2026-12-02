<?php

/**
 * A website contact form submission: a webform whose form_id is one of the
 * contact form IDs (the webintegration_contact_form_ids setting, e.g. the
 * Senator Contact form). Routing is shared with other webforms (see
 * WebFormEvent::isDeliverable()). NYSS #18128
 */
#[CRM_NYSS_Attribute_IssueRef('18128')]
class CRM_NYSS_BAO_Integration_WebsiteEvent_ContactFormEvent extends CRM_NYSS_BAO_Integration_WebsiteEvent_WebFormEvent {

  const ACTIVITY_TYPE = 'Contact Form';

  const ACTIVITY_TYPE_NAME = 'website_contact_form';

  /**
   * The machine-name of the setting that specifies a comma-separated list of form ids
   * that should be considered contact forms instead of questionnaires/surveys.
   * In bluebird.cfg the setting is website.contact_form_ids.
   */
  const SETTING_CONTACT_FORM_IDS = 'webintegration_contact_form_ids';

  /**
   * The parsed contact form IDs, read from the setting.
   */
  private static ?array $contact_form_ids = NULL;

  /**
   * Whether the event info is from a contact form (exact form_id match).
   * Static so WebsiteEventFactory can pick the class before an event exists.
   */
  public static function isContactForm(object $event_info): bool {
    return in_array((string) ($event_info->form_id ?? ''), self::getContactFormIds(), TRUE);
  }

  /**
   * The contact form IDs from the webintegration_contact_form_ids setting.
   */
  public static function getContactFormIds(): array {
    return self::$contact_form_ids ??= self::parseFormIds((string) Civi::settings()->get(self::SETTING_CONTACT_FORM_IDS));
  }

  /**
   * Overrides the contact form IDs (eg. for tests, which don't boot CiviCRM).
   * NULL clears the override, so the setting is read again.
   */
  public static function setContactFormIds(?array $form_ids): void {
    self::$contact_form_ids = $form_ids;
  }

  /**
   * Splits a comma-separated list of form IDs, trimming each one and
   * dropping empty entries.
   */
  public static function parseFormIds(string $value): array {
    return array_values(array_filter(array_map('trim', explode(',', $value)), fn($form_id) => $form_id !== ''));
  }

}
