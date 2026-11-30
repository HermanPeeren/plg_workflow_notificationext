<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Service;

use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailTemplate;
use Joomla\Database\DatabaseInterface;
use Yepr\Plugin\Workflow\Notificationext\Notification\EmailChannel;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;
use Yepr\Plugin\Workflow\Notificationext\Notification\TransitionMail;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The transition email, through Joomla's mail templates: the site's administrator can
 * change its text per language in Global Configuration → Mail Templates.
 *
 * The mail is in the receiver's language. The Notifier asks the TranslatorFactory for
 * that language first, which loads the plugin's strings into the Language object that
 * MailTemplate uses (see LanguageTranslatorFactory).
 */
final class MailTemplateChannel implements EmailChannel
{
	public function __construct(
		private readonly MailerFactoryInterface $mailers,
		private readonly LanguageFactoryInterface $languages,
		private readonly DatabaseInterface $db
	) {
	}

	public function send(Recipient $to, array $data, array $unsafeTags): void
	{
		$mail = new MailTemplate(TransitionMail::TEMPLATE_ID, $to->language, $this->mailers->createMailer(), $this->languages, $this->db);

		$mail->addTemplateData($data);
		$mail->addUnsafeTags($unsafeTags);
		$mail->addRecipient($to->email, $to->name);

		if (!$mail->send()) {
			throw new \RuntimeException(\sprintf('The email to user %d was not sent.', $to->id));
		}
	}
}
