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
 * The notification settings of one transition (forms/action.xml), normalised.
 *
 * An option that is missing (a transition saved before this plugin was installed)
 * counts as "no": nobody is notified who was not chosen. Except the Super Users
 * fallback: in a transition that sends notifications, it is on unless
 * switched off, so that a notification never silently reaches nobody.
 */
final class TransitionOptions
{
	/**
	 * @param   bool       $enabled      Send a notification at all ("notification_send_mail")
	 * @param   Delivery   $delivery     Private message, email or both
	 * @param   string     $text         Extra text, may be a language key
	 * @param   list<int>  $groups       User groups whose (unblocked) members are notified
	 * @param   list<int>  $users        Single users who are notified
	 * @param   bool       $author       Notify the item's author (created_by)
	 * @param   bool       $modifier     Notify the item's last modifier (modified_by)
	 * @param   bool       $currentUser  Notify the user who performed the transition
	 * @param   bool       $superUsers   If nobody of the above gets it: the Super Users
	 */
	public function __construct(
		public readonly bool $enabled,
		public readonly Delivery $delivery,
		public readonly string $text,
		public readonly array $groups,
		public readonly array $users,
		public readonly bool $author,
		public readonly bool $modifier,
		public readonly bool $currentUser,
		public readonly bool $superUsers = true
	) {
	}

	/**
	 * @param   array<mixed>  $options  The transition's options, as stored
	 */
	public static function fromArray(array $options): self
	{
		return new self(
			self::flag($options['notification_send_mail'] ?? null),
			Delivery::fromOption($options['notification_delivery'] ?? null),
			\is_scalar($options['notification_text'] ?? null) ? trim((string) $options['notification_text']) : '',
			self::ids($options['notification_groups'] ?? null),
			self::ids($options['notification_receivers'] ?? null),
			self::flag($options['notification_send_author'] ?? null),
			self::flag($options['notification_send_modified'] ?? null),
			self::flag($options['notification_send_current_user'] ?? null),
			self::flag($options['notification_fallback_super_users'] ?? true)
		);
	}

	/**
	 * Does the transition name anybody to notify? The Super Users fallback doesn't count:
	 * it is for chosen receivers who can't receive the notification.
	 */
	public function hasReceivers(): bool
	{
		return $this->groups !== [] || $this->users !== [] || $this->author || $this->modifier || $this->currentUser;
	}

	private static function flag(mixed $value): bool
	{
		if (\is_bool($value)) {
			return $value;
		}

		return \is_scalar($value) && filter_var($value, FILTER_VALIDATE_BOOLEAN);
	}

	/**
	 * A list of positive, unique IDs from a stored value: a list, one ID, or empty.
	 *
	 * @return  list<int>
	 */
	public static function ids(mixed $value): array
	{
		if (!\is_array($value)) {
			$value = $value === null || $value === '' ? [] : [$value];
		}

		$ids = [];

		foreach ($value as $id) {
			if (\is_int($id) || (\is_string($id) && ctype_digit(trim($id)))) {
				$id = (int) $id;

				if ($id > 0) {
					$ids[$id] = $id;
				}
			}
		}

		return array_values($ids);
	}
}
