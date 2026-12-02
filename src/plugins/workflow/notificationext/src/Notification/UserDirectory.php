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
 * The users of the site, as far as notifications need them.
 */
interface UserDirectory
{
	/**
	 * The unblocked users who are directly in one of these groups.
	 *
	 * @param   list<int>  $groups  User group IDs
	 *
	 * @return  list<int>  User IDs
	 */
	public function membersOfGroups(array $groups): array;

	/**
	 * These users, in the same order; IDs of users that do not exist are left out.
	 *
	 * @param   list<int>  $ids  User IDs
	 *
	 * @return  list<Recipient>
	 */
	public function recipients(array $ids): array;

	/**
	 * The Super Users who receive system emails: unblocked, "Receive System Emails" on,
	 * in a group with core.admin on the site. As Joomla's update notifications choose them.
	 *
	 * @return  list<int>  User IDs
	 */
	public function superUsers(): array;
}
