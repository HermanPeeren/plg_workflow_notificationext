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
 * Who is notified of a transition, and how.
 *
 * Two steps, both plain decisions:
 *
 * 1. candidates(): the user IDs the transition's options point at: the chosen users,
 *    the members of the chosen groups, the item's author and last modifier. Each user
 *    once. The user who performed the transition only when "Send to current user" is
 *    on: then always, otherwise never, also not as a member of a group, as the author
 *    or as the last modifier.
 * 2. plan(): of those users, who gets a private message and who an email, given the
 *    delivery of the transition and what each user can receive. With "private message,
 *    else email", a user who can't get a private message gets an email instead.
 */
final class RecipientResolver
{
	/**
	 * @param   TransitionOptions  $options       The transition's notification options
	 * @param   Notice             $notice        The item and the user who performed the transition
	 * @param   list<int>          $groupMembers  The (unblocked) members of the options' groups
	 *
	 * @return  list<int>  User IDs, in the order: users, group members, author, modifier, current user
	 */
	public static function candidates(TransitionOptions $options, Notice $notice, array $groupMembers): array
	{
		$ids = array_merge($options->users, $groupMembers);

		if ($options->author) {
			$ids[] = $notice->authorId;
		}

		if ($options->modifier) {
			$ids[] = $notice->modifierId;
		}

		if ($options->currentUser) {
			$ids[] = $notice->actorId;
		}

		$unique = [];

		foreach ($ids as $id) {
			if ($id <= 0) {
				continue;
			}

			if ($id === $notice->actorId && !$options->currentUser) {
				continue;
			}

			$unique[$id] = $id;
		}

		return array_values($unique);
	}

	/**
	 * These users, without the user who performed the transition unless "Send to current
	 * user" is on. For the Super Users fallback.
	 *
	 * @param   list<int>  $ids  User IDs
	 *
	 * @return  list<int>
	 */
	public static function withoutActor(array $ids, TransitionOptions $options, Notice $notice): array
	{
		return array_values(array_filter(
			$ids,
			static fn (int $id): bool => $id > 0 && ($options->currentUser || $id !== $notice->actorId)
		));
	}

	/**
	 * @param   list<Recipient>  $recipients  The candidates, as users
	 * @param   Delivery         $delivery    The transition's delivery
	 */
	public static function plan(array $recipients, Delivery $delivery): Plan
	{
		$messages = [];
		$emails   = [];
		$seen     = [];

		foreach ($recipients as $recipient) {
			if (isset($seen[$recipient->id])) {
				continue;
			}

			$seen[$recipient->id] = true;

			$message = $delivery->sendsMessage() && $recipient->canReceiveMessage();

			if ($message) {
				$messages[] = $recipient;
			}

			if ($delivery->sendsEmail() && $recipient->canReceiveEmail() && !($message && $delivery->emailsOnlyWithoutMessage())) {
				$emails[] = $recipient;
			}
		}

		return new Plan($messages, $emails);
	}
}
