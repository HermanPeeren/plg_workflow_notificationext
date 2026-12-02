<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Service;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Yepr\Plugin\Workflow\Notificationext\Notification\ReceiverLanguage;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;
use Yepr\Plugin\Workflow\Notificationext\Notification\UserDirectory;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The site's users, from the database and Joomla's User objects (for the permissions).
 */
final class DatabaseUserDirectory implements UserDirectory
{
	/**
	 * Group members per list of groups, for one request (one transition, many items).
	 *
	 * @var  array<string, list<int>>
	 */
	private array $groupMembers = [];

	/**
	 * @var  array<int, Recipient|false>
	 */
	private array $recipients = [];

	/**
	 * @var  list<int>|null
	 */
	private ?array $superUsers = null;

	/**
	 * The Super Users who receive system emails, found as Joomla's update notification
	 * finds them: direct members of the groups with core.admin on the root asset, not
	 * blocked, with "Receive System Emails" on.
	 *
	 * @return  list<int>
	 */
	public function superUsers(): array
	{
		if ($this->superUsers !== null) {
			return $this->superUsers;
		}

		$this->superUsers = [];
		$rules            = Access::getAssetRules('root.1')->getData();
		$groups           = [];

		foreach (isset($rules['core.admin']) ? $rules['core.admin']->getData() : [] as $group => $allowed) {
			if ($allowed) {
				$groups[] = (int) $group;
			}
		}

		if ($groups === []) {
			return $this->superUsers;
		}

		$db    = $this->db;
		$query = $db->createQuery()
			->select('DISTINCT ' . $db->quoteName('u.id'))
			->from($db->quoteName('#__users', 'u'))
			->join('INNER', $db->quoteName('#__user_usergroup_map', 'm'), $db->quoteName('m.user_id') . ' = ' . $db->quoteName('u.id'))
			->whereIn($db->quoteName('m.group_id'), $groups)
			->where($db->quoteName('u.block') . ' = 0')
			->where($db->quoteName('u.sendEmail') . ' = 1')
			->order($db->quoteName('u.id'));

		$this->superUsers = array_values(array_map('intval', $db->setQuery($query)->loadColumn()));

		return $this->superUsers;
	}

	/**
	 * @param   DatabaseInterface     $db                  The database
	 * @param   UserFactoryInterface  $userFactory         Loads users
	 * @param   string                $defaultLanguage     The default administrator language
	 * @param   list<string>          $installedLanguages  The installed administrator languages
	 */
	public function __construct(
		private readonly DatabaseInterface $db,
		private readonly UserFactoryInterface $userFactory,
		private readonly string $defaultLanguage,
		private readonly array $installedLanguages
	) {
	}

	public function membersOfGroups(array $groups): array
	{
		$groups = array_values(array_filter($groups, static fn (int $id): bool => $id > 0));

		if ($groups === []) {
			return [];
		}

		sort($groups);

		$key = implode(',', $groups);

		if (!isset($this->groupMembers[$key])) {
			$db    = $this->db;
			$query = $db->createQuery()
				->select('DISTINCT ' . $db->quoteName('m.user_id'))
				->from($db->quoteName('#__user_usergroup_map', 'm'))
				->join('INNER', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('m.user_id'))
				->whereIn($db->quoteName('m.group_id'), $groups)
				->where($db->quoteName('u.block') . ' = 0')
				->order($db->quoteName('m.user_id'));

			$this->groupMembers[$key] = array_values(array_map('intval', $db->setQuery($query)->loadColumn()));
		}

		return $this->groupMembers[$key];
	}

	public function recipients(array $ids): array
	{
		$new = array_values(array_filter($ids, fn (int $id): bool => $id > 0 && !\array_key_exists($id, $this->recipients)));

		if ($new !== []) {
			$locked = $this->lockedInboxes($new);

			foreach ($new as $id) {
				$this->recipients[$id] = $this->load($id, \in_array($id, $locked, true));
			}
		}

		$recipients = [];

		foreach ($ids as $id) {
			$recipient = $this->recipients[$id] ?? false;

			if ($recipient !== false) {
				$recipients[] = $recipient;
			}
		}

		return $recipients;
	}

	private function load(int $id, bool $inboxLocked): Recipient|false
	{
		$user = $this->userFactory->loadUserById($id);

		if ((int) $user->id !== $id) {
			return false;
		}

		$email = trim((string) $user->email);

		return new Recipient(
			$id,
			(string) $user->name,
			$email !== '' && MailHelper::isEmailAddress($email) ? $email : '',
			(int) $user->block !== 0,
			// What com_messages itself requires of a receiver.
			(bool) $user->authorise('core.login.admin') && (bool) $user->authorise('core.manage', 'com_messages'),
			$inboxLocked,
			ReceiverLanguage::choose(
				(string) $user->getParam('admin_language', ''),
				(string) $user->getParam('language', ''),
				$this->defaultLanguage,
				$this->installedLanguages
			),
			(bool) $user->authorise('core.login.admin')
		);
	}

	/**
	 * The users who locked their private message inbox (com_messages option "lock").
	 *
	 * @param   list<int>  $ids  User IDs
	 *
	 * @return  list<int>
	 */
	private function lockedInboxes(array $ids): array
	{
		$db    = $this->db;
		$name  = 'lock';
		$value = '1';
		$query = $db->createQuery()
			->select($db->quoteName('user_id'))
			->from($db->quoteName('#__messages_cfg'))
			->whereIn($db->quoteName('user_id'), $ids)
			->where($db->quoteName('cfg_name') . ' = :name')
			->where($db->quoteName('cfg_value') . ' = :value')
			->bind(':name', $name)
			->bind(':value', $value);

		return array_values(array_map('intval', $db->setQuery($query)->loadColumn()));
	}
}
