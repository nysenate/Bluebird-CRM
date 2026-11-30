# gov.nysenate.webintegration

Integrates public Senate website events (messages, petitions, survey responses, etc.) 
with Bluebird CRM contacts, activities and tags.

## Roadmap in Brief

The Website Integration is currently made up of
1. The code in this extension
2. Code in civicrm/custom/php/CRM/BAO/Integration
3. Scripts in civicrm/scripts/integration that run from cron

Ultimately, the goal is to move as much of this related code into this extension.

## Website Import Process (In a Nutshell)

1. The Website has it's own accumulator (`website.source.db.*`) that collects website events
1. A cronjob runs `civicrm/scripts/integration/integrationCronWrapper.sh`. This script does the following:
   1. `import_integration_messages.php` - copies new event messages from the website's accumulator into the local accumulator (`website.loca.db.*`)
   2. `process.php` - imports appropriate entries from the local accumulator into Bluebird.
1. During the Bluebird import:
   1. contacts are matched to web users or created as needed
   2. contacts are tagged to reflect some website actions like showing interest in legislation
   3. activities are made to track questionnaire and contact form submissions

## Webform Routing

### History

Until recently (Nov 2026), website webform events were all handled the same.
When a registered website user answered a questionnaire, the user's response was imported into the Bluebird instance
related to that user's district. Anonymous submissions were always ignored in the past.

### Allowing Anonymous Contact Form Data

In 2026, the decision was made to allow the import of anonymous contact form data into Bluebird. See  https://dev.nysenate.gov/issues/18128.
This required some fundamental changes to the way that website webform events were captured in the 
website accumulator. It also required some logic changes in Bluebird's website integration and import.

### Contact Form vs Questionnaire

There is now a differentiation between a "Contact Form" (eg. Contact Senator X's Office) 
and a questionnaire. In theory, there's not much difference. They're both just webforms. But,
there are different expectations of how each type of form should be handled.

| | Contact Forms | Questionnaires |
|---|---|---|
| Target Only vs User District| Target Only | User District |
| Allow Anonymous | Yes | No |

#### Target Only vs User District

Target Only forms are intended to only be delivered to the target district.
In the case of _Contact Senator X's Office_ form, Senator X's district is the intended target.

If a form is not specified as a _Target Only_ form, then submissions to that form are
only shared with the user's district. So, all questionnaire submissions go to the 
district associated with the user that completed the form, but not to the
Senate office that created and posted the form.

For Bluebird's purposes, we look at the "target_only" key in the event data to determine if a webform
event is a contact form or a questionnaire. If "target_only" is true, then it's a contact form.

#### Allow Anonymous

We accept anonymous form submissions on contact forms. Anonymous form submissions lack
a Web User ID and web user information, because there was no active login session
for the user that submitted the form.

Allowing anonymous submissions opens up the possibility to filling Bluebird with lots of 
junk and spam. Therefore, an instance must _opt-in_ to receive anonymous form submissions. 
When a district office opts-in, we set `website.allow_anonymous` to true on that instance.

### Webform Routing Matrix

| Constituent of | Web form (belongs to) | Fred | Wilma |
|---|---|---|---|
| Fred | Contact form (Fred) | receives | |
| Fred | Contact form (Wilma) | | receives (`target_only`) |
| Anonymous | Contact form (Fred) | receives if Fred's instance sets `website.allow_anonymous` | |
| Fred | Questionnaire (Fred) | receives | |
| Fred | Questionnaire (Wilma) | | dropped (user/target mismatch) |
| Anonymous | Questionnaire (Fred) | dropped (user/target mismatch) | |

## Tests

```sh
cd civicrm/custom/ext/gov.nysenate.webintegration
INSTANCE=<instance> phpunit
```

The bootstrap boots CiviCRM through `cv` (same as the other NYSS extensions), so run it
as the web user. The import tests themselves don't need CiviCRM or MySQL: the website
and local databases are in-memory SQLite DBs.
