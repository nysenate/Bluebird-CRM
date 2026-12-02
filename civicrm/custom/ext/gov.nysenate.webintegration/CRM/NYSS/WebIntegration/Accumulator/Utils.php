<?php

/**
 * Helpers for import_integration_messages.php, which copies website
 * accumulator events into the local accumulator: the bluebird.cfg
 * anonymous opt-in (from an already-parsed config, see get_bluebird_config()),
 * the website query, and the local INSERT.
 */
class CRM_NYSS_WebIntegration_Accumulator_Utils
{

    /**
     * bluebird.cfg key (instance-level) that allows
     * anonymous website form submissions to be imported for an instance.
     */
    #[CRM_NYSS_Attribute_IssueRef('18128')]
    public const ALLOW_ANONYMOUS_KEY = 'website.allow_anonymous';

    /**
     * Columns copied into the local accumulator table, in INSERT order. These
     * must match the columns selected by buildRemoteQuery().
     */
    public const ACCUMULATOR_FIELDS = [
        'id', 'user_id', 'user_is_verified', 'target_shortname',
        'target_district', 'user_shortname', 'user_district',
        'event_type', 'event_action', 'event_data', 'created_at',
        'email_address', 'first_name', 'last_name',
        'address1', 'address2', 'city', 'state', 'zip',
        'dob', 'gender', 'top_issue',
    ];

    /**
     * Returns the shortnames of the instances that allow anonymous website
     * form submissions. Only each [instance:NAME] section is checked.
     *
     * @return string[]
     */
    #[CRM_NYSS_Attribute_IssueRef('18128')]
    public static function allowsAnonymous(array $bb_config): array
    {
        // get_config_instance_list() is defined in civicrm/scripts/bluebird_config.php.
        // Ensure that it's loaded
        if (!function_exists('get_config_instance_list')) {
            require_once dirname(__DIR__, 7) . '/scripts/bluebird_config.php';
        }
        $instance_list = get_config_instance_list($bb_config);
        $allow_anonymous_list = [];
        foreach ($instance_list as $shortname) {
            $value = $bb_config["instance:{$shortname}"][self::ALLOW_ANONYMOUS_KEY] ?? false;
            if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                $allow_anonymous_list[] = $shortname;
            }
        }
        return $allow_anonymous_list;
    }

    /**
     * Builds the query that pulls new event messages from the website's
     * accumulator table, joined to the Drupal user profile fields. Public and
     * static so it can be unit tested without a database connection.
     *
     * @param int $current_max only events with a greater ID are selected
     * @param string[] $anonymous_shortnames target shortnames that accept
     *   anonymous webform submissions
     *
     * @return array ['sql' => string, 'params' => array] ready for
     *   PDO::prepare() / PDOStatement::execute()
     */
    #[CRM_NYSS_Attribute_IssueRef('18128')]
    public static function buildRemoteQuery(int $current_max, array $anonymous_shortnames = []): array
    {
        $params = [':currentmax' => $current_max];

        // Some bb instances will opt-in to anonymous form submissions. This bit of code builds an SQL segment
        // that includes anonymous form submissions for those instances:
        // 1. Anonymous form submissions apply to Poll (event type) / Webform (event action) events.
        // 2. We only include anonymous submissions for instances (shortnames) that have opted in.
        // NYSS #18128
        $anonymous_sql = '';
        $anonymous_shortnames = array_values(array_unique($anonymous_shortnames));
        if (!empty($anonymous_shortnames)) {
            $placeholders = [];
            foreach ($anonymous_shortnames as $i => $shortname) {
                $placeholders[] = ":anon{$i}";
                $params[":anon{$i}"] = $shortname;
            }
            $params[':anon_event_type'] = CRM_NYSS_BAO_Integration_WebsiteEventFactory::EVENT_TYPE_POLL;
            $params[':anon_event_action'] = CRM_NYSS_BAO_Integration_WebsiteEventFactory::EVENT_ACTION_WEBFORM;
            $anonymous_sql = "
         OR (a.event_type = :anon_event_type
             AND a.event_action = :anon_event_action
             AND a.target_shortname IN (" . implode(', ', $placeholders) . "))";
        }

        $sql = <<<WEBSITEQUERY
SELECT a.id, a.user_id, a.user_is_verified,
       a.target_shortname, a.target_district,
       a.user_shortname, a.user_district,
       a.event_type, a.event_action, a.event_data,
       a.created_at,
       IFNULL(u.mail,'') as email_address,
       IFNULL(fn.field_first_name_value,'') as first_name,
       IFNULL(ln.field_last_name_value,'') as last_name,
       IFNULL(ad.field_address_address_line1,'') as address1,
       IFNULL(ad.field_address_address_line2,'') as address2,
       IFNULL(ad.field_address_locality,'') as city,
       IFNULL(ad.field_address_administrative_area,'') as state,
       IFNULL(ad.field_address_postal_code,'') as zip,
       dob.field_dateofbirth_value as dob,
       IFNULL(gu.field_gender_user_value,'') as gender,
       IFNULL(taxdata.name,'') as top_issue
FROM accumulator a
LEFT JOIN users_field_data u on a.user_id=u.uid
LEFT JOIN user__field_first_name fn ON a.user_id=fn.entity_id
LEFT JOIN user__field_last_name ln ON a.user_id=ln.entity_id
LEFT JOIN user__field_address ad ON a.user_id=ad.entity_id
LEFT JOIN user__field_dateofbirth dob ON a.user_id=dob.entity_id
LEFT JOIN user__field_gender_user gu ON a.user_id=gu.entity_id
LEFT JOIN (user__field_top_issue ti
           INNER JOIN taxonomy_term_field_data taxdata ON ti.field_top_issue_target_id=taxdata.tid)
     ON a.user_id=ti.entity_id
  WHERE a.id > :currentmax
    AND a.target_shortname <> ''
    AND ( (a.user_id IS NOT NULL AND a.user_id != 0){$anonymous_sql}
        )
WEBSITEQUERY;

        return ['sql' => $sql, 'params' => $params];
    }

    /**
     * Builds the INSERT statement for the local accumulator table, with one
     * named placeholder per column in ACCUMULATOR_FIELDS.
     */
    #[CRM_NYSS_Attribute_IssueRef('18128')]
    public static function buildInsertQuery(): string
    {
        // Convert UTC timestamp to local Bluebird time.
        $values = array_map(
            fn($field) => ($field === 'created_at') ? 'FROM_UNIXTIME(:created_at)' : ":{$field}",
            self::ACCUMULATOR_FIELDS
        );
        return "INSERT INTO accumulator (`" . implode('`,`', self::ACCUMULATOR_FIELDS) . "`) "
            . "VALUES (" . implode(', ', $values) . ")";
    }

    /**
     * Turns one row from the remote query into bound values for the INSERT
     * from buildInsertQuery(): each column becomes a ":column" key, and
     * request_info is stripped from event_data.
     *
     * @param array $row associative row from the buildRemoteQuery() statement
     *
     * @return array values ready for PDOStatement::execute()
     */
    public static function buildInsertParams(array $row): array
    {
        $params = [];
        foreach ($row as $k => $v) {
            if ($k == 'event_data') {
                $v = self::stripRequestInfo($v);
            }
            $params[":{$k}"] = $v;
        }
        return $params;
    }

    /**
     * Removes request_info from an event_data JSON string.
     *
     * event_data is a JSON object with three sub-objects: user_info,
     * event_info, and request_info. request_info is debugging data (request
     * URL, raw POST values, captcha tokens, ...) that Bluebird has no use for.
     * Eventually the web team may move request_info into a separate field, and
     * this step can go away.
     *
     * This only drops that one key; field-level cleanup of contact data happens
     * later, during processing (WebsiteEventData::cleanUserInfo(),
     * CRM_NYSS_BAO_Integration_Website::cleanContactParams()).
     *
     * @param string|null $json raw event_data from the website
     *
     * @return string|null event_data without request_info. NULL stays NULL,
     *   and anything that isn't a JSON object is returned unchanged.
     */
    public static function stripRequestInfo(?string $json): ?string
    {
        if ($json === NULL) {
            return NULL;
        }

        $event_data = json_decode($json);
        if (!is_object($event_data)) {
            return $json;
        }

        unset($event_data->request_info);

        // Plain json_encode() keeps the stored format identical to the
        // pre-refactor import.
        $encoded = json_encode($event_data);
        return ($encoded === FALSE) ? $json : $encoded;
    }

}
