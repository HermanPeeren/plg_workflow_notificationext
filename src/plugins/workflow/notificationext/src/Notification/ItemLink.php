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
 * The links to an item for the email: in the administrator, and on the site.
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

	/**
	 * The page of an article on the site, not routed yet:
	 * index.php?option=com_content&view=article&id=7&catid=2(&lang=nl-NL).
	 *
	 * Only articles: other components have no common way to link to an item on the site.
	 *
	 * @param   string  $context   The workflow context
	 * @param   int     $id        The item's ID
	 * @param   int     $catId     Its category
	 * @param   string  $language  Its language, '*' for all
	 *
	 * @return  string  '' for anything else than an article
	 */
	public static function siteView(string $context, int $id, int $catId, string $language): string
	{
		if ($context !== 'com_content.article' || $id <= 0) {
			return '';
		}

		$url = 'index.php?option=com_content&view=article&id=' . $id . '&catid=' . max(0, $catId);

		if ($language !== '' && $language !== '*' && preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', $language)) {
			$url .= '&lang=' . $language;
		}

		return $url;
	}

	/**
	 * The page to edit an article on the site, not routed yet:
	 * index.php?option=com_content&task=article.edit&a_id=7. Its author may use it
	 * ("Edit Own"), also before it is published.
	 *
	 * @return  string  '' for anything else than an article
	 */
	public static function siteEdit(string $context, int $id): string
	{
		if ($context !== 'com_content.article' || $id <= 0) {
			return '';
		}

		return 'index.php?option=com_content&task=article.edit&a_id=' . $id;
	}

	/**
	 * Is the item published after the transition?
	 *
	 * Workflow - Publishing may change the state in the same transition, before or after
	 * this plugin runs; its option in the transition ("publishing") says what it will be.
	 * Without that option, the item's state as it is.
	 *
	 * @param   mixed  $publishingOption  The transition's option "publishing"
	 * @param   int    $state             The item's state now
	 */
	public static function publishedAfter(mixed $publishingOption, int $state): bool
	{
		if (\is_int($publishingOption) || (\is_string($publishingOption) && is_numeric($publishingOption))) {
			return (int) $publishingOption === 1;
		}

		return $state === 1;
	}

	/**
	 * Is a published item visible on the site now, given its publishing dates?
	 * (Start Publishing in the future, or Finish Publishing passed: not yet, or no longer.)
	 *
	 * @param   ?string  $publishUp    Start Publishing (UTC, as stored), null when none
	 * @param   ?string  $publishDown  Finish Publishing (UTC, as stored), null when none
	 * @param   int      $now          The time now
	 */
	public static function withinPublishingDates(?string $publishUp, ?string $publishDown, int $now): bool
	{
		$up   = $publishUp !== null ? strtotime($publishUp . ' UTC') : false;
		$down = $publishDown !== null ? strtotime($publishDown . ' UTC') : false;

		return ($up === false || $up <= $now) && ($down === false || $down > $now);
	}
}
