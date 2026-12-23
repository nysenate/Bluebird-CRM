<?php
ini_set('display_errors', '1');
error_reporting(-1 && ~E_DEPRECATED);

require_once dirname(__FILE__).'/../script_utils.php';
require_once dirname(__FILE__).'/../bluebird_config.php';

// CiviCRM is not bootstrapped here, but its class loader works on its own.
// Add the webintegration extension and custom/php to the include_path so that
// CRM_NYSS_WebIntegration_* (and the CRM_NYSS_BAO_Integration_* constants it
// uses) can be autoloaded.
require_once SCRIPT_UTILS_CIVIROOT.'/CRM/Core/ClassLoader.php';
CRM_Core_ClassLoader::singleton()->register();
set_include_path(
  realpath(__DIR__.'/../../custom/ext/gov.nysenate.webintegration').PATH_SEPARATOR.
  realpath(__DIR__.'/../../custom/php').PATH_SEPARATOR.
  get_include_path()
);

// mark the start of the script
bbscript_log(LL::NOTICE, 'Beginning import process');

// set the default return code (success)
$return_code = 0;

// get config
$iconfig = get_integration_config_params();
$log_level = $iconfig['log_level'];
bbscript_log(LL::NOTICE, "Setting log level to $log_level");
set_bbscript_log_level($log_level);

// log the config without the database passwords (an empty one is left as-is,
// so it's still visible that none was set)
$loggable_config = $iconfig;
foreach (['source_db_pass', 'local_db_pass'] as $pass_key) {
  if ($loggable_config[$pass_key] !== '') {
    $loggable_config[$pass_key] = '********';
  }
}
bbscript_log(LL::DEBUG, "Using config:", $loggable_config);

// Enforce character set and collation on connections.
// Use sql_mode="" to disable STRICT_TRANS_TABLES, which allows auto-truncation
// to occur for values from the website that are too long for the local
// db fields.  Otherwise, an error is generated and that record is skipped.
$pdo_options = [
//  PDO::MYSQL_ATTR_INIT_COMMAND => 'SET sql_mode=""; SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
  PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ
];

// try to connect to local db
$localdsn = "mysql:host={$iconfig['local_db_host']};" .
                  "port={$iconfig['local_db_port']};" .
                  "dbname={$iconfig['local_db_name']}";
bbscript_log(LL::INFO, "Attempting to connect to local store with: $localdsn");
try {
  $localdb = new PDO($localdsn, $iconfig['local_db_user'], $iconfig['local_db_pass'], $pdo_options);
}
catch (PDOException $e) {
  bbscript_log(LL::FATAL, 'Could not connect to local store: '.$e->getMessage());
  exit(1);
}
bbscript_log(LL::NOTICE, "Connected to local store at $localdsn");

// pull local db settings (particularly the last max event id)
$settings = new CRM_NYSS_WebIntegration_Accumulator_Settings($localdb);
try {
    $settings->load();
} catch (Exception $e) {
    bbscript_log(LL::FATAL, 'Could not query local database settings: '.$e->getMessage());
    exit(1);
}

// set the watch for current event message id
$current_max = $settings->getMaxEventId();

bbscript_log(LL::INFO, 'Retrieved max_eventid counter from local store');
bbscript_log(LL::DEBUG, 'Using local config:', $settings->getSettings());

// try to connect to remote db
$remotedsn = "mysql:host={$iconfig['source_db_host']};" .
                   "port={$iconfig['source_db_port']};" .
                   "dbname={$iconfig['source_db_name']}";
bbscript_log(LL::INFO, "Attempting to connect to remote db with: $remotedsn");
try {
  $remotedb = new PDO($remotedsn, $iconfig['source_db_user'], $iconfig['source_db_pass'], $pdo_options);
}
catch (PDOException $e) {
  bbscript_log(LL::FATAL, 'Could not connect to remote db: '.$e->getMessage());
  exit(1);
}
bbscript_log(LL::NOTICE, "Connected to remote db at $remotedsn");
bbscript_log(LL::INFO, "Searching for event messages after #$current_max");

// get list of instances that have opted-into anonymous events (poll/webform) from the website.
$bb_config = get_bluebird_config();
$allow_anonymous_list = CRM_NYSS_WebIntegration_Accumulator_Utils::allowsAnonymous($bb_config);
bbscript_log(LL::INFO, 'Instances accepting anonymous webform submissions: '.(implode(', ', $allow_anonymous_list) ?: '(none)'));

// query for new event messages (built in the webintegration extension,
// where it is unit tested)
$remote_query = CRM_NYSS_WebIntegration_Accumulator_Utils::buildRemoteQuery((int)$current_max,
                                                                            $allow_anonymous_list);

bbscript_log(LL::DEBUG, "Executing query:", $remote_query['sql']);
try {
  $remotestmt = $remotedb->prepare($remote_query['sql']);
  $remotestmt->execute($remote_query['params']);
  $found_count = $remotestmt->rowCount();
}
catch (PDOException $e) {
  bbscript_log(LL::FATAL, 'Remote query for new event messages failed: '.$e->getMessage());
  exit(1);
}
bbscript_log(LL::NOTICE, "Found $found_count event messages to import");

// set up the INSERT query
$query = CRM_NYSS_WebIntegration_Accumulator_Utils::buildInsertQuery();
bbscript_log(LL::DEBUG, "Using query:", $query);

// init the success tracker
$imported_ids = [];
$failed_ids = [];

// begin INSERT for each event record
$localstmt = $localdb->prepare($query);
while ($row = $remotestmt->fetch(PDO::FETCH_ASSOC)) {
  $thisid = (int)$row['id'];
  // bind each column; request_info is stripped from event_data
  $bindparam = CRM_NYSS_WebIntegration_Accumulator_Utils::buildInsertParams($row);
  bbscript_log(LL::INFO, "Importing event message: $thisid");
  bbscript_log(LL::DEBUG, "Event message $thisid bound values:", $bindparam);
  try {
    $localstmt->execute($bindparam);
    $imported_ids[] = $thisid;
    if ($thisid > $current_max) {
      $current_max = $thisid;
    }
  }
  catch (PDOException $e) {
    bbscript_log(LL::ERROR, "Import of message $thisid failed: ".$e->getMessage());
    $failed_ids[] = $thisid;
    $return_code = 1;
  }
  $localstmt->closeCursor();
}

$imported_count = count($imported_ids);
$failed_count = count($failed_ids);
bbscript_log(LL::NOTICE, "Imported $imported_count event messages from website; closing remote resources");
$remotestmt->closeCursor();
$remotedb = null;

// update settings, including last_update and max_eventid
try {
    $settings->touchLastUpdate();
    if ($current_max > $settings->getMaxEventId()) {
        $settings->saveMaxEventId($current_max);
    }
}
catch (Exception $e) {
    bbscript_log(LL::FATAL, 'Unable to update accumulator ID tracker in [settings] table: '.$e->getMessage());
    $return_code = 1;
}

// cleaning up
$localdb = null;

if ($failed_count > 0) {
  $failed_id_str = implode(',', $failed_ids);
  bbscript_log(LL::WARN, "Event IDs that failed to import: ". $failed_id_str);
}

// mark end of process
$logmsg = $found_count
          ? "Imported $imported_count out of $found_count new event messages"
          : "No new event messages to import";
bbscript_log(LL::NOTICE, "Process complete: $logmsg");

exit($return_code);



function get_integration_config_params()
{
  $default_vals = [
    'source_db_host' => 'localhost',
    'source_db_port' => 3306,
    'source_db_user' => 'user',
    'source_db_pass' => '',
    'source_db_name' => 'accumulator',
    'local_db_host' => 'localhost',
    'local_db_port' => 3306,
    'local_db_user' => 'user',
    'local_db_pass' => '',
    'local_db_name' => 'web_integration',
    'log_level'     => LL::NOTICE
  ];

  // Command line options are the same as the default value indices, with
  // '-' instead of '_', and ending with '='.
  $longopts = str_replace('_', '-', array_keys($default_vals));
  $longopts = array_map(function($val) { return $val.'='; }, $longopts);
  $longopts[] = 'source-db-config-file=';
  $shortopts = "h:t:u:p:n:H:T:U:P:N:l:f:";

  $optlist = process_cli_args($shortopts, $longopts);
  if ($optlist == null) {
    $usage = implode('val --', $longopts);
    error_log("Usage: ".basename(__FILE__)."  --${usage}val\n");
    exit(1);
  }

  // Bluebird config MUST be read before the external config.
  $bbcfg = get_bluebird_config();
  $bbintcfg = $bbcfg['globals'];

  // If an external config file is being used, read it in and update values.
  // This applies to only the source database parameters ("website.source.db").
  $extcfgfile = null;
  if (isset($optlist['source-db-config-file'])) {
    $extcfgfile = $optlist['source-db-config-file'];
  }
  else if (isset($bbintcfg['source.db.config.file'])) {
    $extcfgfile = $bbintcfg['source.db.config.file'];
  }
  if ($extcfgfile) {
    $extcfg = parse_ini_file($extcfgfile, false, INI_SCANNER_TYPED);
    if ($extcfg === false) {
      bbscript_log(LL::WARN, "$extcfgfile: Unable to parse external config file");
    }
    else {
      // Replace parameters in Bluebird config with the external config.
      foreach ($extcfg as $k => $v) {
        $bbcfgidx = "website.source.db.$k";
        $bbintcfg[$bbcfgidx] = $v;
      }
    }
  }

  $cfgopts = [];

  foreach ($default_vals as $k => $v) {
    $cliopt = str_replace('_', '-', $k);
    $bbcfgopt = 'website.'.str_replace('_', '.', $k);
    if (isset($optlist[$cliopt])) {
      $cfgopts[$k] = $optlist[$cliopt];
    }
    else if (isset($bbintcfg[$bbcfgopt])) {
      $cfgopts[$k] = $bbintcfg[$bbcfgopt];
    }
    else {
      $cfgopts[$k] = $v;
    }
  }

  return $cfgopts;
} // get_integration_config_params()
