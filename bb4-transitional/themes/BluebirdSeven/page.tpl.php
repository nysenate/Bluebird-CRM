<?php
  //trigger function to handle header construction
  $addlVars = _bbSetupHeader();
?>

<div id="bb-header-title">
  <?php print render($title_prefix); ?>
  <?php if ($title): ?>
    <h1 class="page-title"><?php print $title; ?></h1>
  <?php endif; ?>
  <?php print render($title_suffix); ?>
  <?php print render($primary_local_tasks); ?>
</div>

<div id="page">
  <?php if ($secondary_local_tasks): ?>
    <div class="tabs-secondary clearfix"><?php print render($secondary_local_tasks); ?></div>
  <?php endif; ?>

  <div id="content" class="clearfix">
    <div class="element-invisible"><a id="main-content"></a></div>
    <?php if ($messages): ?>
      <div id="console" class="clearfix"><?php print $messages; ?></div>
    <?php endif; ?>
    <?php if ($page['help']): ?>
      <div id="help">
        <?php print render($page['help']); ?>
      </div>
    <?php endif; ?>
    <?php if ($action_links): ?><ul class="action-links"><?php print render($action_links); ?></ul><?php endif; ?>
    <?php print render($page['content']); ?>
  </div>

  <div id="footer">
    <?php print $feed_icons; ?>
  </div>
</div>

<?php if (empty($userNoRoles)) { ?>
  <?php if ($addlVars['isCiviCRM']) { ?>
    <div id="branding" class="clearfix">
      <?php
      if (isset($addlVars['recent_items'])) {
        print $addlVars['recent_items'];
      }
      ?>

      <div id="bb-header">
        <?php
        if (isset($addlVars['bbheader'])) {
          print $addlVars['bbheader'];
        }
        if (isset($addlVars['bbjob'])) {
          print $addlVars['bbjob'];
        }
        ?>
      </div>
    </div>
  <?php } ?>
<?php } else { ?>
  <div id="userNoRoles">
    <p>Thank you for signing in. Please contact your Bluebird Office Administrator to assign your user role and access the system.</p>
  </div>
<?php } ?>

<?php

function _bbSetupHeader()
{
  global $user;

  $params = [];

  // If user is not logged in, return an empty array of parameters.
  if (!$user->uid) {
    return $params;
  }

  //setup header line
  $displayRoles = array_diff($user->roles, ['authenticated user']);
  $rolesList = implode(' | ', $displayRoles);

  civicrm_initialize();
  $contact = civicrm_api3('contact', 'getsingle', array(
    'id' => CRM_Core_Session::singleton()->getLoggedInContactID(),
  ));

  if (($hostlen = strpos($_SERVER['HTTP_HOST'], '.')) === false) {
    $instance = $_SERVER['HTTP_HOST'];
  }
  else {
    $instance = substr($_SERVER['HTTP_HOST'], 0, $hostlen);
  }

  $params['bbheader'] = "<span title='{$rolesList}'>{$contact['display_name']}</span>";

  //setup instance name display
  $params['bbjob'] = "<div id='bb-sitejob'>$instance</div>";

  //get path to flag if CiviCRM
  $path = explode('/', current_path());
  $params['isCiviCRM'] = false;
  if ($path[0] == 'civicrm') {
    $params['isCiviCRM'] = true;
  }

  if ($params['isCiviCRM']) {
    $params['recent_items'] = bb_buildRecentItemsList();
  }

  return $params;
} // _bbSetupHeader()


function bb_buildRecentItemsList()
{
  $icons = [
    'Individual' => 'fa-user',
    'Organization' => 'fa-building',
    'Household' => 'fa-home',
    'Relationship' => 'fa-user-circle-o',
    'Activity' => 'fa-pencil-square-o',
    'Note' => 'fa-sticky-note',
    'Group' => 'fa-users',
    'Case' => 'fa-folder-open',
  ];
  $recent = CRM_Utils_Recent::get();
  //Civi::log()->debug('bb_buildRecentItemsList', ['recent' => $recent]);

  $html = '
    <div id="nyss-recentitems" title="Recent Items">Recent Items:
      <ul id="nyss-recentitems-list">
  ';

  $i = 1;
  foreach ($recent as $item) {
    if ($i > 5) {
      break;
    }

    $editUrl = (!empty($item['edit_url'])) ?
      " (<a href='{$item['edit_url']}'><span class='nyss-recentitems-edit'>edit</span></a>)" : '';
    $icon = CRM_Utils_Array::value($item['type'], $icons);
    $html .= "
      <li><i class='nyss-i {$icon}'></i>&nbsp;<a href='{$item['url']}'>{$item['title']}</a>{$editUrl}</li>
    ";

    $i++;
  }

  $html .= '</ul></div>';

  return $html;
} // bb_buildRecentItemsList()
