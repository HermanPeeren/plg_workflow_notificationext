# Security review

The plugin is checked against every point of the Security section of the Joomla
Programmers Manual (<https://manual.joomla.org/docs/next/security/>), including the two
chapters it refers to: server-side form validation and Input.

This review is a **release step**: before a version is tagged, go through the checklist at
the end. The rules that can be checked automatically are tested on every run in
`tests/Unit/SecurityTest.php` and `tests/Unit/MailTemplateTest.php` (part of
`composer test`, so of CI).

Last full review: 1.0.1, 2026-12-04

## What is input here

1. **The plugin's parameters** (allowed / forbidden extensions, included / excluded
   workflows): filled in by a user who may manage plugins.
2. **The transition options** (on/off, send as, additional text, groups, users, author,
   last modifier, current user): filled in by a user who may edit workflows.
3. **The mail template** (subject and bodies, per language): edited by a user who may
   manage mail templates in Global Configuration.
4. **The item's data**: its title, author and last modifier, read from the item's table.
   The title is written by anybody who may create or edit the item, also on the frontend:
   this is the input that ends up in other people's inboxes.
5. **Users' data**: names, email addresses, the block flag, language settings and the
   inbox lock of the receivers, read from the database.

There are no own entry points: no controller, no AJAX endpoint, no file uploads, no
superglobals. The plugin only reacts to Joomla's events.

## Fundamentals

### No 1: all user input is evil

| Input | Filtered / validated | Where |
|---|---|---|
| Transition option fields | `boolean`, `word`, `safehtml`, `intarray` filters | `forms/action.xml`; enforced by `SecurityTest::testEveryActionFieldIsFiltered` |
| Transition options when used | Read again defensively: unknown "send as" is "private message, else email", ids are positive integers, flags only on for a true value, a missing option is "no", except the Super Users fallback (on unless switched off) | `TransitionOptions`, `Delivery::fromOption()` |
| Included / excluded workflows | Normalised to positive integers; a workflow in both lists refused | `WorkflowFilter`, `WorkflowlistsRule` |
| Receivers | Only existing users; blocked users never; group members only when not blocked; an email address only when `MailHelper::isEmailAddress()` accepts it | `DatabaseUserDirectory`, `Recipient` |
| Super Users fallback | Only when nobody chosen gets the notification; Super Users from `core.admin` on the root asset, unblocked, with "Receive System Emails" on (as core's update notification); the one who runs the transition left out unless "Send to Current User" | `Notifier::plan()`, `DatabaseUserDirectory::superUsers()` |
| Saving a transition | Send Notification without receivers is stored as off; only warnings otherwise, with escaped group titles | `Notificationext::onContentBeforeSave()` |
| Receiver language | Only an installed administrator language; else the default | `ReceiverLanguage` |
| Item context | Must look like `com_x.y` before it becomes part of a URL | `ItemLink` |

### No 2: client-side security is no security

Nothing depends on the browser: the options are read on the server when the transition
runs.

### No 3: don't do your own crypto

There is no cryptography.

### No 4: no security by obscurity

The protections are documented here and in the code.

### No 5: reduce the attack surface

Core is used wherever it exists: com_messages' `MessageModel` (with its own check that
the receiver may read private messages), com_mails' `MailTemplate` and `TemplateModel`,
the Form system with its filters and rules, the components' Table classes, the query
builder. No own views, controllers or tables.

## Common vulnerabilities

### XSS

The item title and user names are written by others and shown to the receiver.

- **Private message.** com_messages shows the subject and the body without escaping in
  the message view. The body is HTML: every value in it (title, transition, actor, stage,
  additional text) is escaped with `htmlspecialchars()`, line breaks of the additional
  text become `<br>` after that. The subject is escaped for `<` and `>` (the message list
  escapes the subject itself, so a full escape would show `&amp;` there). Tested in
  `MessageBuilderTest`, and on the site by `tools/check-site.php` and the Cypress spec.
- **Mail.** All tags except the two blocks are "unsafe tags" of the mail template, which
  escapes them in the HTML body (`MailTemplateTest::testEveryTextTagIsEscapedInHtml`).
  That includes the URL tags (`{ITEM_ADMIN_URL}`, `{ITEM_SITE_URL}`, `{SITEURL}`):
  escaped, they are the same link in an `href`. They are built by the plugin: the
  administrator link from `Uri::root()`, the component name and an integer id; the site
  links from integer ids and a language tag that must look like `xx-XX` (`ItemLink`),
  routed by `Route::link('site', ...)`. The blocks `{ADMIN}` and `{SITE}` are lists,
  filled by the plugin with those URLs only.
- **Tag order.** com_mails replaces the tags in the order of the data, also inside what an
  earlier tag put in. The blocks and the plugin's own values come first, the texts others
  write (title, additional text, names) last, so a title such as `x {SITE}` can't open
  or remove a block (`MailTemplateTest::testTheBlocksComeBeforeTheTexts`, and on the site
  by `check-site.php`, which fails with the old order).
- **Which link.** As in core's "New Article Submitted" email (joomla-cms#46519), per
  receiver (`ItemAccess`): the administrator link only to who may log in there and
  manage the component; the site link of a published article only to who has its access
  level; before publishing, the edit link only to who may edit it (core.edit, or
  core.edit.own as its author); nobody else gets a link. A link gives no access by
  itself: the site's own access checks apply (`MessageBuilderTest`, `check-site.php`).
- **Messages in the administrator** are language strings with integer counts and, for a
  failure, the escaped reason for a Super User (`SecurityTest::testMessagesAreLanguageStrings`).

### SQL injection

All queries use the query builder with bound parameters (`bind()`, `whereIn()`) and quoted
names. `SecurityTest::testQueriesBindTheirValues` checks for `quote()` of variables and
values concatenated into queries.

### Header injection

Mail is sent by `MailTemplate` and Joomla's mailer, which set the receiver with
`addRecipient()` from an address that `MailHelper::isEmailAddress()` accepted. No headers
are built by the plugin.

### Unrestricted file uploads

None.

### CSRF

The plugin has no forms or entry points of its own; Joomla's forms carry and check the
token.

### Direct file access

Every PHP file starts with `defined('_JEXEC') or die;` (checked by `SecurityTest`).

### Dangerous functions

No `eval`, `exec`, `unserialize` etc. (checked by `SecurityTest`).

### Access control and information disclosure

- Changing the plugin, a transition or the mail template needs the rights to manage
  plugins, workflows or the global configuration.
- A notification says that an item changed stage: its title, the transition, the stage,
  who did it, and a link to the item for a receiver who may use it (see "Which link").
  It goes only to the receivers the transition names; the link itself gives no access,
  the page's own checks apply.
- A private message only goes to a receiver who may read private messages and whose inbox
  is not locked; com_messages checks the first again.
- A failure to send is reported to the one who runs the transition with a count. The
  reason (the exception's text) can name a receiver's address or an internal error, and
  a transition can also be run on the site, so the reason is shown, escaped, only to a
  Super User; others are pointed to the log. Every failure is written to the log file
  `plg_workflow_notificationext.php` (the site's log folder).
- A failure while working out the receivers (e.g. a database error) is caught per item:
  the transition has already happened and its request goes on, with a warning.

## Known limits

- com_messages sends its own "new message" email for a private message, outside the
  plugin's control (see `docs/development.md`).
- The links use the site's URL as Joomla knows it: from the request, unless the site's
  `$live_site` is set. A request with a forged Host header can then put another host in
  the links of the notifications it causes (as in Joomla's own mails). Set `$live_site`
  on a production site.
- Notifications are sent during the request that runs the transition. A large user group
  makes it long; the server's time limit applies.

## Release checklist

- [ ] `composer test` passes, including `SecurityTest` and `MailTemplateTest`.
- [ ] `composer analyse` passes.
- [ ] `php tools/check-site.php` and the Cypress specs pass on the development site.
- [ ] New form fields have a filter, and the values are validated where they are used.
- [ ] New queries use `bind()` / `whereIn()`.
- [ ] New output is a language string or escaped; new mail template tags with text are
      unsafe tags.
- [ ] Dependencies: `composer audit` reports nothing.
- [ ] Walk through the manual's Security section once more for anything new.
- [ ] Set "Last full review" above to the version and date.
