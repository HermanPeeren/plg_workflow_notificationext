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
 * The language a notification is written in: the receiver's, not that of the user who
 * performed the transition.
 *
 * In this order: the receiver's administrator language, their site language, the
 * site's default administrator language. A language that is not installed (in the
 * administrator) is skipped.
 */
final class ReceiverLanguage
{
	/**
	 * @param   string        $adminLanguage  The user's "admin_language" parameter, '' for the default
	 * @param   string        $siteLanguage   The user's "language" parameter, '' for the default
	 * @param   string        $default        The default administrator language
	 * @param   list<string>  $installed      The installed administrator languages; empty: don't check
	 */
	public static function choose(string $adminLanguage, string $siteLanguage, string $default, array $installed): string
	{
		foreach ([$adminLanguage, $siteLanguage] as $tag) {
			$tag = trim($tag);

			if ($tag !== '' && ($installed === [] || \in_array($tag, $installed, true))) {
				return $tag;
			}
		}

		$default = trim($default);

		return $default !== '' ? $default : 'en-GB';
	}
}
