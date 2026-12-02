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
 * What the notifications of a transition came to: for the messages to the user.
 */
final class Result
{
	/**
	 * @param   int           $messagesSent    Private messages sent
	 * @param   int           $emailsSent      Emails sent
	 * @param   list<string>  $messageErrors   Why private messages failed
	 * @param   list<string>  $emailErrors     Why emails failed
	 * @param   int           $itemsWithoutRecipients  Items for which nobody could be notified
	 * @param   int           $superUserFallbacks      Items notified to the Super Users instead
	 * @param   list<string>  $failures                Why the notification of an item failed as a whole
	 */
	public function __construct(
		public readonly int $messagesSent = 0,
		public readonly int $emailsSent = 0,
		public readonly array $messageErrors = [],
		public readonly array $emailErrors = [],
		public readonly int $itemsWithoutRecipients = 0,
		public readonly int $superUserFallbacks = 0,
		public readonly array $failures = []
	) {
	}

	public function merge(self $other): self
	{
		return new self(
			$this->messagesSent + $other->messagesSent,
			$this->emailsSent + $other->emailsSent,
			array_merge($this->messageErrors, $other->messageErrors),
			array_merge($this->emailErrors, $other->emailErrors),
			$this->itemsWithoutRecipients + $other->itemsWithoutRecipients,
			$this->superUserFallbacks + $other->superUserFallbacks,
			array_merge($this->failures, $other->failures)
		);
	}

	public function sentAnything(): bool
	{
		return $this->messagesSent > 0 || $this->emailsSent > 0;
	}
}
