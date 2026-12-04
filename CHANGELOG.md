# Changelog

## 1.0.1 (2026-12-04)

The link to the item in the email follows the receiver's permissions, as in Joomla's
"New Article Submitted" email (joomla-cms#46519):

- The link in the administrator only for who may also manage the component, not only
  log in there. For an article it is now the list of articles filtered on its ID, as in
  core, instead of the edit form: opening it checks nothing out.
- The link to a published article on the site only for who has its access level.
- The link to edit an unpublished article on the site for who may edit it (Edit, or Edit
  Own as its author), instead of for its author without a check.

## 1.0.0 (2026-12-02)

First version as its own repository, based on Workflow Notification Extended in
[workflow-plugins](https://github.com/HermanPeeren/workflow-plugins) and Joomla's
Workflow - Notification plugin.

- Notify user groups, single users, the original author, the last modifier and the
  current user, with an optional additional text (kept from the first version).
- Send As, per transition: email (default), private message (as core's plugin), or both.
  A transition saved with core's plugin (no Send As stored) sends "private message, else
  email": a private message as core did, and an email to who can't read one.
- Email through the mail template `plg_workflow_notificationext.transition` (Global
  Configuration → Mail Templates), registered on install and update, removed on
  uninstall. A mail that cannot be sent gives a warning; the transition goes on.
- Every notification is in the receiver's language (administrator language, then site
  language, then the default), not in that of the one who runs the transition.
- Each receiver gets one notification, also when named more than once.
- Private messages only to users who can read them and whose inbox is not locked (core
  reads a wrong setting name for the lock); emails only to users who are not blocked and
  have an address.
- "Send to Current User" is off by default; the one who runs the transition is left out
  of every list unless it is on.
- If Nobody Else: Super Users (on by default): a notification that none of the chosen
  receivers gets goes to the active Super Users who receive system emails, as Joomla's
  update notifications do, with a notice; switched off, a notice says nothing was sent
  ([discussion 47078](https://github.com/joomla/joomla-cms/discussions/47078)).
- An existing transition without a stored "Send Notification" shows No in the form, as
  it behaves, instead of the form's default Yes.
- Titles, names and the additional text are escaped in the private message.
- Send As "Private message, else email": an email to who can't read private messages,
  such as Authors without administrator access.
- The link in the email depends on the receiver: in the administrator for who may log in
  there, else on the site (an article's page when it is published, or the page to edit
  it for its author). Mail template blocks `{ADMIN}...{/ADMIN}` and `{SITE}...{/SITE}`,
  tag `{ITEM_SITE_URL}`.
- Saving a transition with Send Notification on and no receivers switches it off, with a
  warning; sending only private messages to a group with members who can't read them
  gives a warning.
- A transition saved with core's plugin shows in the form what it does (Send As, author,
  last modifier), so saving it unchanged doesn't change it.
- A failure to send: the reason only for Super Users, all details in the log file
  `plg_workflow_notificationext.php`; a failure while finding the receivers no longer
  ends the request.
- The mail template's URL tags are escaped in HTML mails, and a title with a block tag
  in it can't change the mail's blocks.
- The article's page is only linked when it is visible now: published by the
  transition (with Workflow - Publishing enabled) or already, within its publishing
  dates.
- Fixed: an undefined item when the item could not be loaded; the Users field's
  description.
- Included / Excluded Workflows: the plugin works only in the workflows you choose; a
  workflow in both lists is refused.
- Installed disabled, with a notice to disable Workflow - Notification first.
- Update server (updates.xml) and releases on GitHub.
