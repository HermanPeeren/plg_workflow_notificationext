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
 * What a receiver may do with the item: decides which link the email gives them, as
 * core's "New Article Submitted" email decides it (plg_content_joomla).
 */
interface ItemAccess
{
	/**
	 * May log in to the administrator and manage the component (core.manage).
	 *
	 * @param   string  $component  e.g. com_content
	 */
	public function mayManage(Recipient $receiver, string $component): bool;

	/**
	 * The item's access level is one of the receiver's view levels.
	 */
	public function mayView(Recipient $receiver, int $accessLevel): bool;

	/**
	 * May edit the item: core.edit on its asset, or core.edit.own as its author.
	 *
	 * @param   string  $asset     e.g. com_content.article.7
	 * @param   int     $authorId  The item's created_by
	 */
	public function mayEdit(Recipient $receiver, string $asset, int $authorId): bool;
}
