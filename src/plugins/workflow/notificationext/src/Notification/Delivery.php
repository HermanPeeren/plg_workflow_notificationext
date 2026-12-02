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
 * How a transition's notification is delivered: the option "notification_delivery".
 */
enum Delivery: string
{
	/** A private message (com_messages), as core's Notification plugin does. */
	case Message = 'message';

	/** An email, through the mail template plg_workflow_notificationext.transition. */
	case Email = 'email';

	/** Both a private message and an email. */
	case Both = 'both';

	/**
	 * A private message to who can read one; an email to the others, such as users
	 * without access to the administrator (Authors, Registered).
	 */
	case MessageOrEmail = 'message_or_email';

	/**
	 * The option's value; anything unknown (or a transition saved before the option
	 * existed, such as one made with core's Notification plugin) is "private message,
	 * else email": a private message, as core sends, to who can read one, and an email
	 * to the others, whom core doesn't reach.
	 */
	public static function fromOption(mixed $value): self
	{
		return \is_string($value) ? (self::tryFrom(strtolower(trim($value))) ?? self::MessageOrEmail) : self::MessageOrEmail;
	}

	public function sendsMessage(): bool
	{
		return $this !== self::Email;
	}

	public function sendsEmail(): bool
	{
		return $this !== self::Message;
	}

	/**
	 * An email only to those who can't get a private message.
	 */
	public function emailsOnlyWithoutMessage(): bool
	{
		return $this === self::MessageOrEmail;
	}
}
