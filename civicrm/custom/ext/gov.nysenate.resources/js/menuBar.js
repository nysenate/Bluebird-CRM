(function($) {
  function buildQSearchHelp() {
    if ($('#nyss-qsearch-help-sort_name').length) {
      return;
    }
    $('li#crm-qsearch input[value=sort_name]')
      .parents('label')
      .append('<i class="fa-question crm-i nyss-qsearch-help" id="nyss-qsearch-help-sort_name" />');
  }

  //core triggers crmLoad on #civicrm-menu once the menubar markup is inserted
  $(document).on('crmLoad', '#civicrm-menu', buildQSearchHelp);
  if ($('#civicrm-menu').length) {
    buildQSearchHelp();
  }

  //first check if the help box already exists; if not, add alert;
  $(document).on('mouseenter', '#nyss-qsearch-help-sort_name', function() {
    var helpExists = false;
    $('div.ui-notify-message h1').each(function() {
      if ($(this).text() === 'Quicksearch Name Option') {
        helpExists = true;
      }
    });

    if (!helpExists) {
      CRM.alert('Use the Name option to search individual, organization, or household names. When searching for an individual, the sort name will be "last name, first name." For example, to search for John Doe you could begin by typing "doe, j" -- and continue typing additional letters as necessary to refine the results further.', 'Quicksearch Name Option', 'info', {
        unique: true,
        expires: 0
      });
    }
  });

  //NYSS 14379 - direct case_id quicksearch results to the case record
  //case values are "cid|caseid" (see QuickSearchAPIWrapper); core's select callback only navigates when value > 0, so it skips these
  $(document).on('autocompleteselect', '#crm-qsearch-input', function(event, ui) {
    var selectedOpt = $('input[name=quickSearchField]:checked').val();
    var val = String(ui.item.value);
    if (selectedOpt === 'case_id' && val.indexOf('|') > 0) {
      var ids = val.split('|');
      document.location = CRM.url('civicrm/contact/view/case', {reset: 1, action: 'view', context: 'case', cid: ids[0], id: ids[1]});
    }
  });
})(CRM.$);
