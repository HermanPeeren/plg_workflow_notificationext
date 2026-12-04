# Developing the Workflow - Notification Extended plugin

## Layout

`src/` is the root of the installable package, laid out as it will be on a site:

```
src/
  notificationext.xml                  the manifest; <files folder="plugins/workflow/notificationext">
  script.php                           install script (a service provider): Joomla 6.1 / PHP 8.3 checks;
                                       registers the mail template on install and update, removes it
                                       on uninstall; leaves the plugin disabled on install
  plugins/workflow/notificationext/
    services/provider.php              the composition root: builds the Notifier and the plugin (lazily)
    forms/action.xml                   the transition options (the field names of core's Notification plugin)
    language/en-GB/                    plg_workflow_notificationext(.sys).ini, also the mail template's strings
    src/
      Extension/Notificationext.php    the plugin: the events; collects the item and transition data
      Notification/                    the decisions, plain PHP:
        TransitionOptions.php            the transition's options, read safely
        Delivery.php                     message / email / both
        RecipientResolver.php            who is notified, and how (a Plan)
        Recipient.php, Plan.php          a receiver and what they can receive
        ReceiverLanguage.php             the language of a receiver
        MessageBuilder.php               the private message, and the mail template's tag values
        TransitionMail.php               the mail template's id and tags
        ItemLink.php                     the links to the item, in the administrator and on the site
        ItemAccess.php                   what a receiver may do with the item: decides the link
        Notifier.php                     plans and sends; a failure is a Result, never an exception
        Notice.php, Result.php           what happened, what was sent
        UserDirectory.php, Translator(Factory).php, MessageChannel.php, EmailChannel.php
                                         the interfaces to Joomla
      Service/                         those interfaces implemented with Joomla:
        DatabaseUserDirectory.php        users, group members, inbox locks, access to com_messages
        UserItemAccess.php               a receiver's permissions on the item (Joomla's User)
        LanguageTranslator(Factory).php  a Language per receiver, with the plugin's strings
        PrivateMessageChannel.php        com_messages' MessageModel
        MailTemplateChannel.php          new MailTemplate(...)
      Workflow/WorkflowFilter.php      included / excluded workflows, plain PHP
      Workflow/WorkflowFilterTrait.php Joomla's WorkflowPluginTrait + the workflow filter
      Field/WorkflowsField.php         list of all workflows (type="Workflows")
      Rule/WorkflowlistsRule.php       no workflow both included and excluded
tests/
  Unit/                                PHPUnit, no Joomla, no database
  Support/                             fakes of the interfaces; Package.php reads the manifest
  cypress/                             specs against the development site
build/build.php                        zips src/ into build/plg_workflow_notificationext-<version>.zip
tools/                                 install-local.php, setup-test-site.php, check-site.php, smtp-sink.php,
                                       add-update.php, phpstan-bootstrap.php
updates.xml                            the update server (Joomla reads it from main)
```

The namespace is `Yepr\Plugin\Workflow\Notificationext`.

The Workflow files (`WorkflowFilter`, `WorkflowFilterTrait`, `WorkflowsField`,
`WorkflowlistsRule`) are copies of those in plg_workflow_category, with only the namespace
changed. Keep them in step.

Form field and rule type names are one capitalised word (`Workflows`, `Workflowlists`):
Joomla's `FormHelper` turns CamelCase into sub-namespaces.

## The events

| Event | What the plugin does |
|---|---|
| `onContentPrepareForm` | transition form: adds the Notification options, only in a workflow the plugin works in |
| `onWorkflowAfterTransition` | for each item: reads its title, author and last modifier through the component's table, and has the `Notifier` send the notifications; reports what was sent and what failed |

The plugin does nothing unless the context is supported (`isSupported()`: allowed by
Allowed / Forbidden Extensions, and a component with workflows on) and the transition's
workflow is included (`isTransitionIncluded()`).

## The mail template

`plg_workflow_notificationext.transition`, with the tags in `TransitionMail::TAGS`. The
install script registers it through com_mails' `TemplateModel` (`MailTemplate::createTemplate()`
and its friends are deprecated in 6.2), and removes it on uninstall. An update keeps the
row, and with it any change the site made to the template.

com_mails finds the template's title, description and default texts in the plugin's
language file by the prefix of the id. `MailTemplate` loads that file once per request,
not per language; the `LanguageTranslatorFactory` loads the plugin's strings into each
receiver's `Language` object, which is the one `MailTemplate` gets from the same language
factory, so every mail is in its receiver's language. See the comment there.

`TransitionMail::UNSAFE_TAGS` are escaped by the mail template in the HTML body; the URLs
are not, so they stay links.

## The development site

`/joomla` holds Joomla 6.2.2, installed and git-ignored:

- URL: http://localhost/plg_workflow_notificationext/joomla (WAMP's Apache);
- database `jlatest-workflow-notificationext` (user `root`, no password), table prefix `jwn_`;
- the admin login is the one you install it with (see `cypress.env.json`);
- mail goes to the SMTP sink on 127.0.0.1:2525, never out.

To set it up again from scratch (check the latest stable release first with
`gh release view --repo joomla/joomla-cms --json tagName --jq .tagName`):

```bash
curl -sSL -o joomla.tar.gz https://github.com/joomla/joomla-cms/releases/download/6.2.2/Joomla_6.2.2-Stable-Full_Package.tar.gz
mkdir -p joomla && tar -xzf joomla.tar.gz -C joomla && rm joomla.tar.gz
mysql -uroot -e 'CREATE DATABASE `jlatest-workflow-notificationext`'
php joomla/installation/joomla.php install -n --site-name="Workflow Notification Extended dev" --admin-user=Admin --admin-username=<user> --admin-password=<password> --admin-email=admin@example.invalid --db-type=mysqli --db-host=localhost --db-user=root --db-pass= --db-name=jlatest-workflow-notificationext --db-prefix=jwn_
rm -rf joomla/installation
mysql -uroot jlatest-workflow-notificationext -e "UPDATE jwn_guidedtours SET autostart = 0"
php joomla/cli/joomla.php config:set mailer=smtp smtphost=127.0.0.1 smtpport=2525 smtpauth=false smtpsecure=none mailfrom=site@example.invalid
composer install-local
php tools/setup-test-site.php
```

The guided tours' auto-start is switched off because the "Welcome to Joomla" tour takes
the browser to the dashboard, away from the form a spec is on.

**Mail.** The site sends all mail to `tools/smtp-sink.php`, a tiny SMTP server that
writes every mail to `build/tmp/mail/<time>-<n>.eml` (git-ignored) and delivers nothing.
Start it before the site checks or the Cypress specs, and leave it running:

```bash
php tools/smtp-sink.php            # 127.0.0.1:2525, into build/tmp/mail
```

`tools/setup-test-site.php` makes (once) what the checks and specs need, and prints the
IDs as JSON:

- workflows on for articles; core's Workflow - Notification disabled, this plugin enabled
  with "Silent [test]" excluded;
- a test language nl-NL (only the administrator language and the plugin's strings), so the
  receiver's language can be checked;
- the group "Reviewers [test]" with Mia (administrator language nl-NL), Lars (inbox
  locked), Bob (blocked) and Nina (no email address), all Administrators; Ed, an
  Administrator; Alice, an Author (no administrator access). Their usernames end in
  `-test`; they have no usable password;
- the workflows "Notify [test]" (Draft → Review → Published) and "Silent [test]", a
  category for each, and transitions: Submit (message to the Reviewers and the author,
  with extra text), Publish (both, to Ed, the author and the last modifier), Back to Draft
  (email to the author and the current user), Silent Submit (both, to the Reviewers and
  the author).

`tools/check-site.php` runs the transitions on the site through Joomla's own
`ArticleModel::executeTransition()`, as the administrator, and checks the private
messages and the captured mails: who gets what, in which language, escaped, with the
right links; then the same with the plugin limited to "Silent [test]" (a second process:
plugin parameters are read once per request). It needs the SMTP sink.

## Commands

| Command | What it does |
|---|---|
| `composer test` | PHPUnit, including `PackageTest`, `SecurityTest` and `MailTemplateTest` |
| `composer analyse` | PHPStan, level 8 with deprecation rules, against the Joomla in `/joomla` |
| `composer cs` | phpcs: PSR-12, with Joomla's tabs in `src/` |
| `composer cs-fix` | php-cs-fixer on tests, build and tools |
| `composer audit` | known vulnerabilities in the dependencies |
| `composer build` | the package zip in `build/` |
| `composer install-local` | build, then install into `/joomla` through Joomla's CLI |
| `php tools/smtp-sink.php` | the SMTP sink the development site sends its mail to |
| `php tools/check-site.php` | the transitions on the development site, checked (needs the sink) |
| `npx cypress run` | the Cypress specs (needs the sink); copy `cypress.env.json.dist` to `cypress.env.json` first |

CI runs test, analyse, cs, audit and build on every push. The site checks and Cypress need
the development site, so they are run by hand: 5 specs, under a minute.

## Releasing

1. Bump `<version>` in `src/notificationext.xml` and add the version to `CHANGELOG.md`.
2. Go through the checklist in [security-review.md](security-review.md) and set its "Last
   full review" line to the new version.
3. Run `php tools/check-site.php` and the Cypress specs on the development site.
4. Commit, and push a tag `v<version>`.

The release workflow then checks the tag against the manifest and the review, runs the
checks, builds the package, checks its contents, attaches it to a GitHub release, and adds
the version to `updates.xml` on main (`tools/add-update.php`), from where sites with the
plugin get the update.

## Known limits

- **Core's Workflow - Notification** reads the same transition options. With both enabled,
  every notification goes out twice. The plugin is installed disabled and says so.
- **Group members**: only direct members of the chosen groups, as in core.
- **com_messages' own mail**: saving a private message makes com_messages mail the
  receiver ("Email New Messages", on by default). The plugin cannot switch that off per
  message.
- **Who can receive a private message**: com_messages refuses a receiver without
  `core.login.admin` and `core.manage` on com_messages, so by default only Administrators
  and Super Users. The plugin leaves the others out of the messages instead of failing.
- **Transitions from the CLI**: core's `isWorkflowActive()` looks for the component's
  models by the application's name, which fails in the console application, so a
  transition there runs no workflow plugins. `tools/check-site.php` boots an administrator
  application for that reason. A message sent without a current user (actor id 0) is
  sent "from" the receiver: com_messages needs a sender.
- **Uri::root() in the CLI** is the request path itself; `tools/check-site.php` sets the
  server variables so that it is the site root, as in an administrator request.
