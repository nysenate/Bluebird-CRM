<?php

/**
 * A website questionnaire/survey submission: any webform that isn't a contact
 * form (see ContactFormEvent::getContactFormIds()). Routing is shared with other
 * webforms (see WebFormEvent::isDeliverable()).
 */
class CRM_NYSS_BAO_Integration_WebsiteEvent_SurveyEvent extends CRM_NYSS_BAO_Integration_WebsiteEvent_WebFormEvent {

  const ACTIVITY_TYPE = 'Survey';

  const ACTIVITY_TYPE_NAME = 'Website Survey';

}
