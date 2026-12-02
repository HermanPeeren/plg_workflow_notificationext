<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2020 Open Source Matters, Inc.; 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Extension;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Workflow\WorkflowTransitionEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Workflow\WorkflowServiceInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Notificationext\Notification\ItemLink;
use Yepr\Plugin\Workflow\Notificationext\Notification\Notice;
use Yepr\Plugin\Workflow\Notificationext\Notification\Notifier;
use Yepr\Plugin\Workflow\Notificationext\Notification\Result;
use Yepr\Plugin\Workflow\Notificationext\Notification\TransitionOptions;
use Yepr\Plugin\Workflow\Notificationext\Workflow\WorkflowFilterTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Workflow - Notification Extended: notify users when a transition is performed.
 *
 * Core's Workflow - Notification plugin, extended. Per transition:
 *
 * - who: user groups, single users, the item's author, its last modifier and the user
 *   who performed the transition;
 * - how: a private message, an email (mail template plg_workflow_notificationext.transition),
 *   or both;
 * - with an optional extra text.
 *
 * Each notification is in the receiver's language. Only in the workflows this plugin
 * works in (see the "included / excluded workflows" parameters).
 *
 * The decisions (who, how, which text) are in the Notification namespace, plain PHP;
 * this class gathers what Joomla knows about the transition and reports the result.
 */
final class Notificationext extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;
	use WorkflowFilterTrait;

	/**
	 * @var  boolean
	 */
	protected $autoloadLanguage = true;

	private ?Notifier $notifier = null;

	/**
	 * @param   array<string, mixed>  $config           The plugin's configuration
	 * @param   \Closure(): Notifier  $notifierFactory  Builds the Notifier on the first transition
	 */
	public function __construct(array $config, private readonly \Closure $notifierFactory)
	{
		parent::__construct($config);
	}

	/**
	 * @return  array<string, string>
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onContentPrepareForm'      => 'onContentPrepareForm',
			'onWorkflowAfterTransition' => 'onWorkflowAfterTransition',
		];
	}

	/**
	 * The transition form gets the notification actions, in a workflow this plugin works in.
	 *
	 * An existing transition that never stored "Send Notification" (such as those Joomla
	 * installs) sends nothing; the form shows that, instead of the default Yes.
	 */
	public function onContentPrepareForm(PrepareFormEvent $event): void
	{
		$form = $event->getForm();

		if ($form->getName() !== 'com_workflow.transition') {
			return;
		}

		$data = (object) $event->getData();

		if (!$this->enhanceWorkflowTransitionForm($form, $data)) {
			return;
		}

		if ((int) ($data->id ?? 0) > 0 && !\array_key_exists('notification_send_mail', $this->optionsOf($data))) {
			$form->setFieldAttribute('notification_send_mail', 'default', '0', 'options');
		}
	}

	/**
	 * Notify the users of the transition, per item.
	 */
	public function onWorkflowAfterTransition(WorkflowTransitionEvent $event): void
	{
		$context    = (string) $event->getArgument('extension');
		$transition = $event->getArgument('transition');

		if (!\is_object($transition) || !$this->isSupported($context) || !$this->isTransitionIncluded($transition)) {
			return;
		}

		$options = TransitionOptions::fromArray($this->optionsOf($transition));

		if (!$options->enabled) {
			return;
		}

		$pks = array_values(array_unique(array_filter(
			array_map('intval', (array) $event->getArgument('pks')),
			static fn (int $pk): bool => $pk > 0
		)));

		if ($pks === []) {
			return;
		}

		$app    = $this->app();
		$actor  = $app->getIdentity();
		$titles = $this->titles((int) ($transition->id ?? 0));
		$root   = Uri::root();
		$result = new Result();

		foreach ($pks as $pk) {
			$item   = $this->loadItem($context, $pk);
			$notice = new Notice(
				$pk,
				$item['title'],
				$item['author'],
				$item['modifier'],
				$titles['transition'],
				$titles['stage'],
				$actor !== null ? (int) $actor->id : 0,
				$actor !== null ? (string) $actor->name : '',
				(string) $app->get('sitename', ''),
				$root,
				ItemLink::admin($root, $context, $pk)
			);

			$result = $result->merge($this->notifier()->notify($options, $notice));
		}

		$this->report($result);
	}

	/**
	 * Does the plugin work for this context?
	 *
	 * The component must use workflows and be allowed by the allowedlist / forbiddenlist
	 * parameters.
	 *
	 * @param   string  $context  e.g. com_content.article
	 *
	 * @return  boolean
	 */
	protected function isSupported($context)
	{
		$context = (string) $context;

		if (!$this->checkAllowedAndForbiddenlist($context)) {
			return false;
		}

		$parts = explode('.', $context);

		if (\count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
			return false;
		}

		try {
			$component = $this->app()->bootComponent($parts[0]);
		} catch (\Exception) {
			return false;
		}

		return $component instanceof WorkflowServiceInterface && $component->isWorkflowActive($context);
	}

	/**
	 * Tell the user what was sent, and what not. Of the failures, the first reason is shown,
	 * escaped: system messages are output as HTML, and an exception text may quote data.
	 */
	private function report(Result $result): void
	{
		$app = $this->app();

		if ($result->sentAnything()) {
			$app->enqueueMessage(Text::sprintf('PLG_WORKFLOW_NOTIFICATIONEXT_SENT', $result->messagesSent, $result->emailsSent), 'message');
		}

		if ($result->superUserFallbacks > 0) {
			$app->enqueueMessage(Text::_('PLG_WORKFLOW_NOTIFICATIONEXT_FALLBACK_SENT'), 'notice');
		}

		if ($result->messageErrors !== []) {
			$app->enqueueMessage(
				Text::sprintf(
					'PLG_WORKFLOW_NOTIFICATIONEXT_MESSAGES_FAILED',
					\count($result->messageErrors),
					htmlspecialchars($result->messageErrors[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
				),
				'warning'
			);
		}

		if ($result->emailErrors !== []) {
			$app->enqueueMessage(
				Text::sprintf(
					'PLG_WORKFLOW_NOTIFICATIONEXT_EMAILS_FAILED',
					\count($result->emailErrors),
					htmlspecialchars($result->emailErrors[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
				),
				'warning'
			);
		}

		if ($result->itemsWithoutRecipients > 0 && !$result->sentAnything()) {
			$app->enqueueMessage(Text::_('PLG_WORKFLOW_NOTIFICATIONEXT_NO_RECEIVER'), 'notice');
		}
	}

	/**
	 * The transition's options as an array, however they come.
	 *
	 * @return  array<mixed>
	 */
	private function optionsOf(object $transition): array
	{
		$options = $transition->options ?? [];

		if ($options instanceof Registry) {
			return $options->toArray();
		}

		if (\is_array($options)) {
			return $options;
		}

		return (new Registry(\is_string($options) ? $options : '{}'))->toArray();
	}

	/**
	 * The titles of the transition and of the stage it leads to, as stored.
	 *
	 * @return  array{transition: string, stage: string}
	 */
	private function titles(int $transitionId): array
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('t.title', 'transition'))
			->select($db->quoteName('s.title', 'stage'))
			->from($db->quoteName('#__workflow_transitions', 't'))
			->join('LEFT', $db->quoteName('#__workflow_stages', 's'), $db->quoteName('s.id') . ' = ' . $db->quoteName('t.to_stage_id'))
			->where($db->quoteName('t.id') . ' = :id')
			->bind(':id', $transitionId, ParameterType::INTEGER);

		$row = $db->setQuery($query)->loadObject();

		return [
			'transition' => (string) ($row->transition ?? ''),
			'stage'      => (string) ($row->stage ?? ''),
		];
	}

	/**
	 * The title, author and last modifier of an item, from its table.
	 *
	 * Unknown values are '' and 0: the notification then says "unknown title", and the
	 * author and modifier options have nobody to notify.
	 *
	 * @return  array{title: string, author: int, modifier: int}
	 */
	private function loadItem(string $context, int $pk): array
	{
		$item  = ['title' => '', 'author' => 0, 'modifier' => 0];
		$table = $this->createTable($context);

		try {
			if ($table === null || !$table->load($pk)) {
				return $item;
			}
		} catch (\Exception) {
			return $item;
		}

		foreach (['title', 'name'] as $field) {
			$column = $table->getColumnAlias($field);

			if ($table->hasField($column) && (string) $table->{$column} !== '') {
				$item['title'] = (string) $table->{$column};
				break;
			}
		}

		foreach (['author' => 'created_by', 'modifier' => 'modified_by'] as $key => $field) {
			$column = $table->getColumnAlias($field);

			if ($table->hasField($column)) {
				$item[$key] = (int) $table->{$column};
			}
		}

		return $item;
	}

	/**
	 * The table of the items in this context: com_content.article → Article.
	 */
	private function createTable(string $context): ?Table
	{
		[$option, $name] = array_pad(explode('.', $context, 2), 2, '');

		try {
			$component = $this->app()->bootComponent($option);

			if (!$component instanceof MVCFactoryServiceInterface) {
				return null;
			}

			$table = $component->getMVCFactory()->createTable(ucfirst($name), 'Administrator');
		} catch (\Exception) {
			return null;
		}

		return $table instanceof Table ? $table : null;
	}

	private function notifier(): Notifier
	{
		return $this->notifier ??= ($this->notifierFactory)();
	}

	/**
	 * The application; the service provider always sets it.
	 */
	private function app(): CMSApplicationInterface
	{
		$app = $this->getApplication();

		if ($app === null) {
			throw new \LogicException('The Workflow - Notification Extended plugin has no application.');
		}

		return $app;
	}
}
