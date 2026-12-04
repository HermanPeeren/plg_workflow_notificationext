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
 * What happened to one item: everything a notification about it says.
 *
 * Titles of the transition and the stage are kept as stored (often a language key,
 * such as COM_WORKFLOW_BASIC_STAGE): they are translated per receiver.
 */
final class Notice
{
	/**
	 * @param   int     $itemId           The item's ID
	 * @param   string  $itemTitle        The item's title, '' when unknown
	 * @param   int     $authorId         The item's created_by, 0 when unknown
	 * @param   int     $modifierId       The item's modified_by, 0 when unknown or never modified
	 * @param   string  $transitionTitle  The transition's title (or language key)
	 * @param   string  $stageTitle       The title (or language key) of the stage the item is now in
	 * @param   int     $actorId          The user who performed the transition, 0 when none
	 * @param   string  $actorName        That user's name
	 * @param   string  $siteName         The site's name
	 * @param   string  $siteUrl          The site's root URL
	 * @param   string  $itemAdminUrl     The URL of the item in the administrator, '' when none
	 * @param   string  $itemSiteUrl      The URL of the item on the site, when it is published
	 *                                    after the transition; '' otherwise or when unknown
	 * @param   string  $itemSiteEditUrl  The URL to edit the item on the site, '' when the
	 *                                    component has none
	 * @param   string  $asset            The item's asset name (com_content.article.7), '' when unknown
	 * @param   int     $accessLevel      The item's access level, 0 when unknown
	 */
	public function __construct(
		public readonly int $itemId,
		public readonly string $itemTitle,
		public readonly int $authorId,
		public readonly int $modifierId,
		public readonly string $transitionTitle,
		public readonly string $stageTitle,
		public readonly int $actorId,
		public readonly string $actorName,
		public readonly string $siteName,
		public readonly string $siteUrl,
		public readonly string $itemAdminUrl,
		public readonly string $itemSiteUrl = '',
		public readonly string $itemSiteEditUrl = '',
		public readonly string $asset = '',
		public readonly int $accessLevel = 0
	) {
	}
}
