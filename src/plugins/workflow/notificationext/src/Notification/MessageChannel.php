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
 * Sends a private message.
 */
interface MessageChannel
{
	/**
	 * @param   Recipient  $to       The receiver
	 * @param   int        $fromId   The sender's user ID; 0 when there is none
	 * @param   string     $subject  The subject
	 * @param   string     $body     The message, HTML
	 *
	 * @throws  \RuntimeException  When the message could not be sent
	 */
	public function send(Recipient $to, int $fromId, string $subject, string $body): void;
}
