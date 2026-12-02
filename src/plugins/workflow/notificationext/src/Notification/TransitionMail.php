<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Notification;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The mail template of the transition email (com_mails).
 *
 * The install script registers it with these values; it has its own copy of them,
 * because it runs before the plugin's classes can be loaded. PackageTest checks that
 * both are the same.
 *
 * Global Configuration → Mail Templates shows it as
 * PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_TITLE / _DESC: com_mails derives those
 * keys from the template ID and loads the plugin's .ini for them.
 */
final class TransitionMail
{
	public const TEMPLATE_ID = 'plg_workflow_notificationext.transition';

	public const SUBJECT = 'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_SUBJECT';

	public const BODY = 'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_BODY';

	public const HTMLBODY = 'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_HTMLBODY';

	/**
	 * The tags, as com_mails lists them (lower case; in a template they are {UPPER}).
	 *
	 * {ADMIN}...{/ADMIN} and {SITE}...{/SITE} are blocks: the first is only there for a
	 * receiver who may log in to the administrator, the second for others with a link on
	 * the site. Inside them: {ITEM_ADMIN_URL} and {ITEM_SITE_URL}.
	 *
	 * The order matters: com_mails replaces the tags in the order of the data, also in
	 * what an earlier tag put in. The blocks and the plugin's own values come first, the
	 * texts others write last, so a title with "{SITE}" in it can't open a block.
	 */
	public const TAGS = [
		'admin', 'site', 'item_admin_url', 'item_site_url', 'sitename', 'siteurl',
		'stage', 'transition', 'actor', 'receiver', 'text', 'title',
	];

	/**
	 * The tags whose values are escaped in an HTML mail: all but the blocks, which are
	 * lists. The URLs too, although the plugin builds them: escaped they are still the
	 * same link in an href.
	 */
	public const UNSAFE_TAGS = [
		'item_admin_url', 'item_site_url', 'sitename', 'siteurl',
		'stage', 'transition', 'actor', 'receiver', 'text', 'title',
	];
}
