<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Service;

use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Yepr\Plugin\Workflow\Notificationext\Notification\ItemAccess;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The receiver's permissions, from Joomla's User object.
 */
final class UserItemAccess implements ItemAccess
{
	/**
	 * @var  array<int, User>
	 */
	private array $users = [];

	public function __construct(private readonly UserFactoryInterface $userFactory)
	{
	}

	public function mayManage(Recipient $receiver, string $component): bool
	{
		$user = $this->user($receiver);

		return $component !== '' && (bool) $user->authorise('core.login.admin') && (bool) $user->authorise('core.manage', $component);
	}

	public function mayView(Recipient $receiver, int $accessLevel): bool
	{
		return $accessLevel > 0 && \in_array($accessLevel, array_map('intval', $this->user($receiver)->getAuthorisedViewLevels()), true);
	}

	public function mayEdit(Recipient $receiver, string $asset, int $authorId): bool
	{
		if ($asset === '') {
			return false;
		}

		$user = $this->user($receiver);

		if ($user->authorise('core.edit', $asset)) {
			return true;
		}

		return $authorId > 0 && $authorId === $receiver->id && (bool) $user->authorise('core.edit.own', $asset);
	}

	private function user(Recipient $receiver): User
	{
		return $this->users[$receiver->id] ??= $this->userFactory->loadUserById($receiver->id);
	}
}
