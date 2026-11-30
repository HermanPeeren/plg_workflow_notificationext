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
 * The link to an item in the administrator, for the email.
 */
final class ItemLink
{
	/**
	 * com_content.article, 7 → <root>/administrator/index.php?option=com_content&task=article.edit&id=7
	 *
	 * The edit task, as the item lists link to it: the edit view cannot be opened directly.
	 *
	 * @param   string  $siteRoot  The site's root URL
	 * @param   string  $context   The workflow context: <component>.<item type>
	 * @param   int     $id        The item's ID
	 *
	 * @return  string  '' when the context is not of the form com_xxx.yyy
	 */
	public static function admin(string $siteRoot, string $context, int $id): string
	{
		if ($id <= 0 || !preg_match('/^(com_[a-z0-9_]+)\.([a-z0-9_]+)$/', $context, $parts)) {
			return '';
		}

		return rtrim($siteRoot, '/') . '/administrator/index.php?option=' . $parts[1] . '&task=' . $parts[2] . '.edit&id=' . $id;
	}
}
