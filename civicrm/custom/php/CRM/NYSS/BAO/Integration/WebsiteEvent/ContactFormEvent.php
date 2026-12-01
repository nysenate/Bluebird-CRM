<?php

/**
 * A website contact form submission: a webform with target_only set
 * (e.g. the Senator Contact form). NYSS #18128
 */
#[CRM_NYSS_Attribute_IssueRef('18128')]
class CRM_NYSS_BAO_Integration_WebsiteEvent_ContactFormEvent extends CRM_NYSS_BAO_Integration_WebsiteEvent_WebFormEvent {

  const ACTIVITY_TYPE = 'Contact Form';

  const ACTIVITY_TYPE_NAME = 'website_contact_form';

  /**
   * Contact forms are delivered to the target district (the senator being
   * contacted), even when the user is not one of that senator's
   * constituents.
   *
   * Senate offices can opt in to receiving anonymous submissions from the
   * "Contact Your Senator" website form (website.allow_anonymous setting).
   *
   * For now, we can assume that if target_only is set, then the webform
   * submission is coming from the Contact Your Senator form. That could
   * change in the future.
   *
   * NYSS #18128
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  protected function isDeliverableToTarget(): bool {
    $data = $this->getEventData();
    // a logged-in user (there's a web user id) is ok to deliver as is;
    // an anonymous submission only if the instance accepts anonymous submissions
    return !$data->isAnonymous() || $data->getTargetDistrict()->getAllowsAnonymous();
  }

}
