#!/bin/bash
#
# v3_11_2.sh
# Minor upgrade
# - NYSS #18128 - gov.nysenate.webintegration upgrade 1002: change
#   Website_Survey.Survey_ID from Int to String, since website form IDs are
#   no longer numeric (e.g. "senator_contact_webform")
# - NYSS #18128 - gov.nysenate.webintegration managed Contact Source options
#   "Website Account" (adopted as-is) and "Website (Anonymous)"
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

## run extension upgrades -- NYSS #18128 (webintegration 1002), #17730 (contact 1600)
echo "$prog: running extension db upgrades"
$cv $instance upgrade:db --mode=ext -n

## create/adopt the managed Contact Source options -- NYSS #18128
echo "$prog: reconciling gov.nysenate.webintegration managed entities"
$cv $instance api4 Managed.reconcile '{"modules":["gov.nysenate.webintegration"]}'

## verify that Survey_ID is now a String field -- NYSS #18128
echo "$prog: verifying Website_Survey.Survey_ID data type"
$execSql $instance -q -c "SELECT IF(data_type = 'String', 'Survey_ID Verified', CONCAT('Survey_ID Failed: data_type is ', data_type)) FROM civicrm_custom_field WHERE name = 'Survey_ID' AND custom_group_id = (SELECT id FROM civicrm_custom_group WHERE name = 'Website_Survey');"

## clear cache again
$clearCache $instance

echo "$prog: upgrade process is complete for $instance."
