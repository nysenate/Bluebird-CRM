<?php

/**
 * A website questionnaire/survey submission: a webform without target_only.
 */
class CRM_NYSS_BAO_Integration_WebsiteEvent_SurveyEvent extends CRM_NYSS_BAO_Integration_WebsiteEvent_WebFormEvent {

  const ACTIVITY_TYPE = 'Survey';

  const ACTIVITY_TYPE_NAME = 'Website Survey';

  /**
   * Only import known website user data into their own district's instance.
   * Anonymous submissions are not delivered.
   *
   * NYSS #18128
   */
  #[CRM_NYSS_Attribute_IssueRef('18128')]
  protected function isDeliverableToTarget(): bool {
    $data = $this->getEventData();
    return !$data->isAnonymous()
      && $data->getUserShortname() === $data->getTargetDistrict()->getShortname();
  }

}
