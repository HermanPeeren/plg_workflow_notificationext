# Workflow - Notification Extended

A Joomla 6 workflow plugin: **a transition notifies the people who need to know**, by
private message, by email, or both, each in their own language.

Per transition (Workflows → the workflow → Transitions → Notification) you choose:

- **Send Notification**: on or off;
- **Send As**: private message (the default, as Joomla's own Notification plugin), email,
  or both;
- **Additional Message Text**: added to the notification (it may be a language key);
- the receivers: **User Groups**, single **Users**, the item's **Original Author**, its
  **Last Modifier**, and the **Current User** (the one who runs the transition).

Every receiver gets one notification, also when they are in several of those lists. The
one who runs the transition is left out, unless "Send to Current User" is on.

- A **private message** (Joomla's Private Messages, com_messages) only reaches users who
  can read them: administrator access and access to Private Messages (by default the
  Administrator and Super User groups), and whose inbox is not locked.
- An **email** goes to every receiver who is not blocked and has an email address. It is
  the mail template **Workflow - Notification Extended: Transition** (System → Global
  Configuration → Mail Templates), which you can change per language. Its tags:
  `{TITLE}`, `{TRANSITION}`, `{STAGE}`, `{ACTOR}`, `{RECEIVER}`, `{TEXT}`,
  `{ITEM_ADMIN_URL}`, `{SITENAME}`, `{SITEURL}`.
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
For the same reason the two must not run together, or every notification is sent twice:

1. disable **Workflow - Notification** (Plugins);
2. optionally set Included / Excluded Workflows (Plugins → Workflow - Notification Extended);
3. enable **Workflow - Notification Extended**;
4. per transition, check the Notification tab, in particular Send As.

Uninstalling removes the mail template.

Requires Joomla 6.1 or later and PHP 8.3 or later.

## Differences from Joomla's Workflow - Notification

- Also the author, the last modifier and the current user can be notified, and email is
  possible next to private messages.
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
  Messages. Use email for them, or give the group that access.

See [docs/development.md](docs/development.md) for development, and
[docs/security-review.md](docs/security-review.md) for the security review.

## Origin

Based on Joomla's Workflow - Notification plugin, and on the first version of this plugin
in [workflow-plugins](https://github.com/HermanPeeren/workflow-plugins).

## License

GNU General Public License version 3 or later; see [LICENSE](LICENSE).
