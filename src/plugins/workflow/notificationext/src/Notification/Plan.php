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
 * Who gets a private message and who an email, for one item.
 */
final class Plan
{
	/**
	 * @param   list<Recipient>  $messages  Recipients of a private message
	 * @param   list<Recipient>  $emails    Recipients of an email
	 * @param   bool             $fallback  The recipients are the Super Users, because
	 *                                      nobody chosen in the transition could get it
	 */
	public function __construct(
		public readonly array $messages,
		public readonly array $emails,
		public readonly bool $fallback = false
	) {
	}

	public function isEmpty(): bool
	{
		return $this->messages === [] && $this->emails === [];
	}

	/**
	 * Every recipient once, whatever they get.
	 *
	 * @return  list<Recipient>
	 */
	public function recipients(): array
	{
		$all = [];

		foreach (array_merge($this->messages, $this->emails) as $recipient) {
			$all[$recipient->id] = $recipient;
		}

		return array_values($all);
	}
}
