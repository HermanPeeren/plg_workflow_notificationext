# Workflow - Notification Extended

A Joomla 6 workflow plugin: **a transition notifies the people who need to know**, by
email, by private message, or both, each in their own language.

Per transition (Workflows → the workflow → Transitions → Notification) you choose:

- **Send Notification**: on or off;
- **Send As**: email (the default), private message (as Joomla's own Notification
  plugin), both, or **private message, else email**: a private message to who can read
  one, an email to the others (such as Authors, who have no administrator access);
- **Additional Message Text**: added to the notification (it may be a language key);
- the receivers: **User Groups**, single **Users**, the item's **Original Author**, its
  **Last Modifier**, and the **Current User** (the one who runs the transition);
- **If Nobody Else: Super Users** (on by default): when none of the chosen receivers gets
  the notification, it goes to the Super Users.

Every receiver gets one notification, also when they are in several of those lists. The
one who runs the transition is left out, unless "Send to Current User" is on.

A transition saved with Send Notification on but no receiver chosen gets Send
Notification switched off, with a warning. A transition that sends only private messages
to a user group with members who can't read them gets a warning too.

A notification never silently reaches nobody. If none of the chosen receivers can get it
(only the one who runs the transition, or only users who cannot receive it), it goes to
the active Super Users who have "Receive System Emails" on, as Joomla's update
notifications do, with a notice to the one who ran the transition. With the fallback switched off, the
notice says that nothing was sent. (Joomla's own plugin then sends nothing, without a
word: [discussion 47078](https://github.com/joomla/joomla-cms/discussions/47078).)

- A **private message** (Joomla's Private Messages, com_messages) only reaches users who
  can read them: administrator access and access to Private Messages (by default the
  Administrator and Super User groups), and whose inbox is not locked.
- An **email** goes to every receiver who is not blocked and has an email address. It is
  the mail template **Workflow - Notification Extended: Transition** (System → Global
  Configuration → Mail Templates), which you can change per language. Its tags:
  `{TITLE}`, `{TRANSITION}`, `{STAGE}`, `{ACTOR}`, `{RECEIVER}`, `{TEXT}`,
  `{SITENAME}`, `{SITEURL}`, and the links below. (Joomla's own plugin has no mail
  template: [discussion 47076](https://github.com/joomla/joomla-cms/discussions/47076).)
- **The link to the item** depends on what the receiver may do with it, as in Joomla's
  own "New Article Submitted" email
  ([joomla-cms#46519](https://github.com/joomla/joomla-cms/pull/46519)):
  - who may log in to the administrator and manage the component gets the link there:
    the block `{ADMIN}...{ITEM_ADMIN_URL}...{/ADMIN}`. For an article, the list of
    articles filtered on its ID (opening it checks nothing out); for other components,
    their edit task.
  - anybody else gets a link on the site, in the block `{SITE}...{ITEM_SITE_URL}...{/SITE}`:
    for an article that is published after the transition, its page, if its access level
    is one of the receiver's; before that, the page to edit it on the site, if the
    receiver may edit it (Edit, or Edit Own as its author).
  - Others, and items of other components, get no link: the block is left out.

  Whether the article is published after the transition comes from Workflow -
  Publishing's setting in the same transition, or else from the article's state.
- The language of a notification is the receiver's administrator language, else their
  site language, else the site's default administrator language.

A notification that cannot be sent gives a warning; it never stops the transition.

## Included and excluded workflows

Like Joomla's own workflow plugins, the plugin can be limited to components (Allowed /
Forbidden Extensions). It can also be limited to workflows:

| Included Workflows | Excluded Workflows | The plugin works in |
|---|---|---|
| empty | empty | all workflows |
| some | empty | only those |
| empty | some | all except those |
| some | some | the included ones that are not excluded |

A workflow cannot be both included and excluded: the plugin form refuses to save that.

## Installing

Download the zip of the latest [release](https://github.com/HermanPeeren/plg_workflow_notificationext/releases)
and install it in System → Install → Extensions. Updates then come through Joomla's
update system.

The plugin is installed **disabled**. It uses the same transition options as Joomla's own
**Workflow - Notification** plugin, so the settings of your existing transitions are kept.
Those transitions have no Send As yet, so they send "private message, else email": a
private message, as before, to who can read one, and now also an email to the others,
until you choose otherwise.
For the same reason the two must not run together, or every notification is sent twice:

1. disable **Workflow - Notification** (Plugins);
2. optionally set Included / Excluded Workflows (Plugins → Workflow - Notification Extended);
3. enable **Workflow - Notification Extended**;
4. per transition, check the Notification tab, in particular Send As.

Uninstalling removes the mail template.

Requires Joomla 6.1 or later and PHP 8.3 or later.

## Differences from Joomla's Workflow - Notification

- Also the author, the last modifier and the current user can be notified.
- Email by default, through a mail template (discussion 47076), so also users without
  administrator access are reached, with a link on the site; private messages are still
  possible, also with an email to who can't read them.
- A notification that reaches nobody goes to the Super Users, or at least says so
  (discussion 47078).
- An existing transition that never stored "Send Notification" shows it as No, which is
  what it does; Joomla's form shows Yes.
- The notification is in the receiver's language, not in that of the one who runs the
  transition.
- A locked inbox is respected (core reads a setting name that does not exist).
- "Send to Current User" is off by default: who runs the transition does not notify
  themselves.
- Titles, names and the additional text are escaped in the private message.

## Known limits

- Only direct members of the chosen user groups are notified, not those of child groups.
- When a private message is sent, Joomla's Private Messages sends its own "new message"
  email too, if the receiver has that on (Private Messages → Options, "Email New
  Messages"). With delivery "both", such a receiver gets two emails.
- Managers cannot receive private messages by default: they have no access to Private
  Messages. Use email or "private message, else email" for them, or give the group that
  access.
- A link on the site only for articles. An article counts as published when the
  transition publishes it (with Workflow - Publishing enabled) or it is published, and
  its Start / Finish Publishing dates allow it now; otherwise who may edit it gets the
  link to edit it.
- The permissions are those of the item's own asset and the component; a workflow
  stage's permissions are not looked at. A link gives no access by itself: the page
  checks again when it is opened.
- The links use the site's URL from the request, unless `$live_site` is set in
  configuration.php. Set it on a production site, so a forged Host header can't change
  the links in notifications.
- Notifications are sent while the transition runs. For a large user group that takes
  time; the server's time limit applies.
- If Nobody Else: Super Users also covers a transition whose only receivers are the
  author and the last modifier, when they are the one who runs it (an author submitting
  their own article): the Super Users then get it. Switch the option off where that is
  not wanted.
- A failure to send is shown with its reason to Super Users only; everyone else sees a
  count. All failures are in the log file `plg_workflow_notificationext.php`.

See [docs/development.md](docs/development.md) for development, and
[docs/security-review.md](docs/security-review.md) for the security review.

## Origin

Based on Joomla's Workflow - Notification plugin, and on the first version of this plugin
in [workflow-plugins](https://github.com/HermanPeeren/workflow-plugins).

## License

GNU General Public License version 3 or later; see [LICENSE](LICENSE).
