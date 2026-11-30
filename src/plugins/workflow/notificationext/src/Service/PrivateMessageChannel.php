<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Service;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\Component\Messages\Administrator\Model\MessageModel;
use Yepr\Plugin\Workflow\Notificationext\Notification\MessageChannel;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Private messages through com_messages' own model, as core's Notification plugin sends
 * them: the model checks the receiver and their inbox once more, and emails them about
 * the new message if they chose that in their private message options.
 */
final class PrivateMessageChannel implements MessageChannel
{
	public function __construct(private readonly CMSApplicationInterface $app)
	{
	}

	public function send(Recipient $to, int $fromId, string $subject, string $body): void
	{
		$component = $this->app->bootComponent('com_messages');

		if (!$component instanceof MVCFactoryServiceInterface) {
			throw new \RuntimeException('com_messages is not available.');
		}

		$model = $component->getMVCFactory()->createModel('Message', 'Administrator', ['ignore_request' => true]);

		if (!$model instanceof MessageModel) {
			throw new \RuntimeException('com_messages is not available.');
		}

		$saved = $model->save([
			'message_id'   => 0,
			// Without a user (a transition from the command line), the message is from the receiver.
			'user_id_from' => $fromId > 0 ? $fromId : $to->id,
			'user_id_to'   => $to->id,
			'subject'      => $subject,
			'message'      => $body,
		]);

		if (!$saved) {
			throw new \RuntimeException(\sprintf('The private message to user %d was not saved.', $to->id));
		}
	}
}
