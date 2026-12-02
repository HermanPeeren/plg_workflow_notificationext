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
 * Sends the transition email, from the mail template TransitionMail::TEMPLATE_ID.
 */
interface EmailChannel
{
	/**
	 * @param   Recipient              $to          The receiver; the mail is in their language
	 * @param   array<string, mixed>   $data        The template's tags and their values; a block is a list
	 * @param   list<string>           $unsafeTags  The tags that are escaped in an HTML mail
	 *
	 * @throws  \Exception  When the mail could not be sent
	 */
	public function send(Recipient $to, array $data, array $unsafeTags): void;
}
