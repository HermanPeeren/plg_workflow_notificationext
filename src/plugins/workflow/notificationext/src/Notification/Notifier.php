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
 * Notifies the users of a transition of one item.
 *
 * Who: RecipientResolver. What: MessageBuilder, in each receiver's own language. How:
 * the channels. A failing message or mail is counted and reported, never thrown: the
 * transition has already happened and must not be undone by a mail server.
 */
final class Notifier
{
	public function __construct(
		private readonly UserDirectory $users,
		private readonly TranslatorFactory $translators,
		private readonly MessageChannel $messages,
		private readonly EmailChannel $emails,
		private readonly ItemAccess $access
	) {
	}

	/**
	 * The plan for one item: who gets a private message and who an email.
	 */
	public function plan(TransitionOptions $options, Notice $notice): Plan
	{
		if (!$options->enabled) {
			return new Plan([], []);
		}

		$groupMembers = $options->groups !== [] ? $this->users->membersOfGroups($options->groups) : [];
		$candidates   = RecipientResolver::candidates($options, $notice, $groupMembers);
		$plan         = $candidates === []
			? new Plan([], [])
			: RecipientResolver::plan($this->users->recipients($candidates), $options->delivery);

		if (!$plan->isEmpty() || !$options->superUsers) {
			return $plan;
		}

		// Nobody chosen gets it: the Super Users do, as with Joomla's update notifications
		$superUsers = RecipientResolver::withoutActor($this->users->superUsers(), $options, $notice);

		if ($superUsers === []) {
			return $plan;
		}

		$fallback = RecipientResolver::plan($this->users->recipients($superUsers), $options->delivery);

		return new Plan($fallback->messages, $fallback->emails, !$fallback->isEmpty());
	}

	public function notify(TransitionOptions $options, Notice $notice): Result
	{
		if (!$options->enabled) {
			return new Result();
		}

		$plan = $this->plan($options, $notice);

		if ($plan->isEmpty()) {
			return new Result(itemsWithoutRecipients: 1);
		}

		$builder       = new MessageBuilder($notice, $options->text, $this->access);
		$messagesSent  = 0;
		$emailsSent    = 0;
		$messageErrors = [];
		$emailErrors   = [];

		foreach ($plan->messages as $recipient) {
			try {
				$translator = $this->translators->forLanguage($recipient->language);
				$this->messages->send($recipient, $notice->actorId, $builder->subject($translator), $builder->body($translator));
				$messagesSent++;
			} catch (\Throwable $e) {
				$messageErrors[] = $e->getMessage();
			}
		}

		foreach ($plan->emails as $recipient) {
			try {
				$translator = $this->translators->forLanguage($recipient->language);
				$this->emails->send($recipient, $builder->templateData($translator, $recipient), TransitionMail::UNSAFE_TAGS);
				$emailsSent++;
			} catch (\Throwable $e) {
				$emailErrors[] = $e->getMessage();
			}
		}

		return new Result($messagesSent, $emailsSent, $messageErrors, $emailErrors, superUserFallbacks: $plan->fallback ? 1 : 0);
	}
}
