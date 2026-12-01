#!/bin/bash
#
# v3_11_2.sh
# Minor upgrade
# - NYSS #18128 - gov.nysenate.webintegration upgrade 1002: change
#   Website_Survey.Survey_ID from Int to String, since website form IDs are
#   no longer numeric (e.g. "senator_contact_webform")
# - NYSS #18128 - gov.nysenate.webintegration managed Contact Source options
#   "Website Account" (adopted as-is) and "Website (Anonymous)"
# - NYSS #18128 - gov.nysenate.webintegration upgrade 1003: new "Website
#   Contact Form" activity type for contact form submissions; the
#   Website_Survey custom data gets "Website Form" / "Web Form ..." labels
#   and also applies to the new activity type
# - NYSS #17730 - gov.nysenate.contact upgrade 1600: relabel nick_name as
#   "Preferred Name" in the Contact_Summary_Individual profile
#
# Project: BluebirdCRM
# Authors: Nate Frank
# Organization: New York State Senate
# Date: 2026-11-24
#

prog=`basename $0`
script_dir=`dirname $0`
drush=$script_dir/drush.sh
cv=$script_dir/cv.sh
clearCache=$script_dir/clearCache.sh
readConfig=$script_dir/readConfig.sh
execSql=$script_dir/execSql.sh

. $script_dir/defaults.sh

if [ $# -ne 1 ]; then
  echo "Usage: $prog instanceName" >&2
  exit 1
fi

instance="$1"

if ! $readConfig --instance $instance --quiet; then
  echo "$prog: $instance: Instance not found in config file" >&2
  exit 1
fi

## clear cache first
$clearCache $instance

## run extension upgrades -- NYSS #18128 (webintegration 1002, 1003), #17730 (contact 1600)
echo "$prog: running extension db upgrades"
$cv $instance upgrade:db --mode=ext -n

## create/adopt the managed Contact Source options -- NYSS #18128
echo "$prog: reconciling gov.nysenate.webintegration managed entities"
$cv $instance api4 Managed.reconcile '{"modules":["gov.nysenate.webintegration"]}'

## verify that Survey_ID is now a String field -- NYSS #18128
echo "$prog: verifying Website_Survey.Survey_ID data type"
$execSql $instance -q -c "SELECT IF(data_type = 'String', 'Survey_ID Verified', CONCAT('Survey_ID Failed: data_type is ', data_type)) FROM civicrm_custom_field WHERE name = 'Survey_ID' AND custom_group_id = (SELECT id FROM civicrm_custom_group WHERE name = 'Website_Survey');"

## verify the Website Contact Form activity type and its custom data -- NYSS #18128
echo "$prog: verifying the Website Contact Form activity type"
$execSql $instance -q -c "SELECT IF(COUNT(cg.id) = 1, 'Website Contact Form Verified', 'Website Contact Form Failed: activity type missing or Website_Survey does not extend it') FROM civicrm_option_value ov JOIN civicrm_option_group og ON og.id = ov.option_group_id AND og.name = 'activity_type' LEFT JOIN civicrm_custom_group cg ON cg.name = 'Website_Survey' AND LOCATE(CONCAT(CHAR(1), ov.value, CHAR(1)), cg.extends_entity_column_value) > 0 WHERE ov.name = 'website_contact_form';"

## clear cache again
$clearCache $instance

echo "$prog: upgrade process is complete for $instance."
