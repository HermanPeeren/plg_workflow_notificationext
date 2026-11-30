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
	 */
	public const TAGS = ['title', 'transition', 'stage', 'actor', 'receiver', 'text', 'item_admin_url', 'sitename', 'siteurl'];

	/**
	 * The tags whose values are escaped in an HTML mail: everything that is text.
	 * The two URLs are built by the plugin.
	 */
	public const UNSAFE_TAGS = ['title', 'transition', 'stage', 'actor', 'receiver', 'text', 'sitename'];
}
