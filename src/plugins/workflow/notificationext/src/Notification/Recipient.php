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
 * A user who may get a notification: what decides whether and how.
 */
final class Recipient
{
	/**
	 * @param   int     $id                  User ID
	 * @param   string  $name                Name, for the message
	 * @param   string  $email               A valid email address, or '' when there is none
	 * @param   bool    $blocked             The account is blocked
	 * @param   bool    $mayReceiveMessages  May log in to the administrator and use private messages
	 * @param   bool    $inboxLocked         Has locked their private message inbox
	 * @param   string  $language            The language tag of the notification for this user
	 * @param   bool    $backendAccess       May log in to the administrator: gets the link to the
	 *                                       item there; otherwise a link on the site, if any
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $email,
		public readonly bool $blocked,
		public readonly bool $mayReceiveMessages,
		public readonly bool $inboxLocked,
		public readonly string $language,
		public readonly bool $backendAccess = false
	) {
	}

	/**
	 * A private message only reaches an active user who can read it.
	 */
	public function canReceiveMessage(): bool
	{
		return !$this->blocked && $this->mayReceiveMessages && !$this->inboxLocked;
	}

	/**
	 * An email only goes to an active user with an address. A locked inbox is about
	 * private messages only.
	 */
	public function canReceiveEmail(): bool
	{
		return !$this->blocked && $this->email !== '';
	}
}
