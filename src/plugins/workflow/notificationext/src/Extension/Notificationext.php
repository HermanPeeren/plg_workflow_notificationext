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
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Workflow\WorkflowTransitionEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryAwareInterface;
use Joomla\CMS\User\UserFactoryAwareTrait;
use Joomla\CMS\Workflow\WorkflowServiceInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Notificationext\Notification\Delivery;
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
 * A transition saved with Send Notification on but nobody to send it to gets it
 * switched off, with a warning; so does one that sends only private messages to user
 * groups without access to them (only the warning).
 *
 * Each notification is in the receiver's language. Only in the workflows this plugin
 * works in (see the "included / excluded workflows" parameters).
 *
 * The decisions (who, how, which text) are in the Notification namespace, plain PHP;
 * this class gathers what Joomla knows about the transition and reports the result.
 */
final class Notificationext extends CMSPlugin implements SubscriberInterface, UserFactoryAwareInterface
{
	use DatabaseAwareTrait;
	use UserFactoryAwareTrait;
	use WorkflowFilterTrait;

	/**
	 * @var  boolean
	 */
	protected $autoloadLanguage = true;

	/**
	 * What a transition does with an option it never stored (see TransitionOptions and
	 * Delivery::fromOption()); the form shows these for an existing transition.
	 */
	private const STORED_DEFAULTS = [
		'notification_send_mail'         => '0',
		'notification_delivery'          => 'message_or_email',
		'notification_send_author'       => '0',
		'notification_send_modified'     => '0',
		'notification_send_current_user' => '0',
	];

	/**
	 * The log category of failed notifications.
	 */
	private const LOG_CATEGORY = 'plg_workflow_notificationext';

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
			'onContentBeforeSave'       => 'onContentBeforeSave',
			'onContentPrepareForm'      => 'onContentPrepareForm',
			'onWorkflowAfterTransition' => 'onWorkflowAfterTransition',
		];
	}

	/**
	 * The transition form gets the notification actions, in a workflow this plugin works in.
	 *
	 * An existing transition shows what it does, not the form's defaults for a new one:
	 * an option it never stored (such as in those Joomla installs, or those saved with
	 * core's Notification plugin) is read as TransitionOptions and Delivery read it.
	 * Otherwise saving it unchanged would change what it does.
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

		if ((int) ($data->id ?? 0) <= 0) {
			return;
		}

		$stored = $this->optionsOf($data);

		foreach (self::STORED_DEFAULTS as $field => $default) {
			if (!\array_key_exists($field, $stored)) {
				$form->setFieldAttribute($field, 'default', $default, 'options');
			}
		}
	}

	/**
	 * Saving a transition: Send Notification without any receiver chosen is switched off,
	 * with a warning. Only private messages to user groups whose members can't read them:
	 * a warning.
	 *
	 * Only for a transition of a workflow this plugin works in: elsewhere the options are
	 * not this plugin's.
	 */
	public function onContentBeforeSave(BeforeSaveEvent $event): void
	{
		if ($event->getContext() !== 'com_workflow.transition') {
			return;
		}

		$table = $event->getItem();

		if (!$table instanceof Table || !$this->isWorkflowIncluded((int) ($table->workflow_id ?? 0))) {
			return;
		}

		$extension = $this->workflowExtension((int) $table->workflow_id);

		if ($extension === '' || !$this->isSupported($extension)) {
			return;
		}

		$stored  = $this->optionsOf($table);
		$options = TransitionOptions::fromArray($stored);

		if (!$options->enabled) {
			return;
		}

		$app = $this->app();

		if (!$options->hasReceivers()) {
			$stored['notification_send_mail'] = '0';
			$table->options                   = (string) json_encode($stored);

			$app->enqueueMessage(Text::_('PLG_WORKFLOW_NOTIFICATIONEXT_NO_RECEIVERS_CHOSEN'), 'warning');

			return;
		}

		if ($options->delivery !== Delivery::Message || $options->groups === []) {
			return;
		}

		$groups = $this->groupsWithoutMessages($options->groups);

		if ($groups !== []) {
			$app->enqueueMessage(
				Text::sprintf(
					'PLG_WORKFLOW_NOTIFICATIONEXT_DELIVERY_NO_MESSAGES',
					htmlspecialchars(implode(', ', $groups), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
				),
				'warning'
			);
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

		$stored  = $this->optionsOf($transition);
		$options = TransitionOptions::fromArray($stored);

		if (!$options->enabled) {
			return;
		}

		// Workflow - Publishing's option in the same transition: the state the items get,
		// if that plugin is there to set it
		$publishing = PluginHelper::isEnabled('workflow', 'publishing') ? ($stored['publishing'] ?? null) : null;
		$now        = time();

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
			$item      = $this->loadItem($context, $pk);
			$published = ItemLink::publishedAfter($publishing, $item['state'])
				&& ItemLink::withinPublishingDates($item['publish_up'], $item['publish_down'], $now);
			$notice    = new Notice(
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
				ItemLink::admin($root, $context, $pk),
				$published ? $this->siteLink(ItemLink::siteView($context, $pk, $item['catid'], $item['language'])) : '',
				$this->siteLink(ItemLink::siteEdit($context, $pk)),
				$context . '.' . $pk,
				$item['access']
			);

			// The transition has happened: a failure here must not end the request.
			try {
				$result = $result->merge($this->notifier()->notify($options, $notice));
			} catch (\Throwable $e) {
				$result = $result->merge(new Result(failures: [$e->getMessage()]));
			}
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
	 * Tell the user what was sent, and what not. Every failure is logged
	 * (administrator/logs/plg_workflow_notificationext.php). Of the failures, the first
	 * reason is shown, escaped (system messages are output as HTML), and only to a Super
	 * User: it may quote a receiver's address or an internal error, and a transition can
	 * also be run on the site.
	 */
	private function report(Result $result): void
	{
		$app = $this->app();

		$this->logFailures($result);

		if ($result->sentAnything()) {
			$app->enqueueMessage(Text::sprintf('PLG_WORKFLOW_NOTIFICATIONEXT_SENT', $result->messagesSent, $result->emailsSent), 'message');
		}

		if ($result->superUserFallbacks > 0) {
			$app->enqueueMessage(Text::_('PLG_WORKFLOW_NOTIFICATIONEXT_FALLBACK_SENT'), 'notice');
		}

		$details = (bool) $app->getIdentity()?->authorise('core.admin');

		foreach (
			[
				'PLG_WORKFLOW_NOTIFICATIONEXT_MESSAGES_FAILED' => $result->messageErrors,
				'PLG_WORKFLOW_NOTIFICATIONEXT_EMAILS_FAILED'   => $result->emailErrors,
				'PLG_WORKFLOW_NOTIFICATIONEXT_ITEMS_FAILED'    => $result->failures,
			] as $key => $errors
		) {
			if ($errors === []) {
				continue;
			}

			$reason = $details
				? htmlspecialchars($errors[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
				: Text::_('PLG_WORKFLOW_NOTIFICATIONEXT_SEE_LOG');

			$app->enqueueMessage(Text::sprintf($key, \count($errors), $reason), 'warning');
		}

		if ($result->itemsWithoutRecipients > 0 && !$result->sentAnything()) {
			$app->enqueueMessage(Text::_('PLG_WORKFLOW_NOTIFICATIONEXT_NO_RECEIVER'), 'notice');
		}
	}

	/**
	 * Write the failures to the plugin's own log file.
	 */
	private function logFailures(Result $result): void
	{
		$failures = array_merge($result->messageErrors, $result->emailErrors, $result->failures);

		if ($failures === []) {
			return;
		}

		try {
			Log::addLogger(['text_file' => self::LOG_CATEGORY . '.php'], Log::ALL, [self::LOG_CATEGORY]);

			foreach ($failures as $failure) {
				Log::add('Notification not sent: ' . $failure, Log::WARNING, self::LOG_CATEGORY);
			}
		} catch (\Throwable) {
			// No log file: the warning on the screen is still there.
		}
	}

	/**
	 * A link on the site, routed (SEF when the site uses it) and absolute. '' when it can't
	 * be routed: the receiver then gets no link to the item.
	 */
	private function siteLink(string $url): string
	{
		if ($url === '') {
			return '';
		}

		try {
			return Route::link('site', $url, false, Route::TLS_IGNORE, true);
		} catch (\Throwable) {
			return '';
		}
	}

	/**
	 * The titles of the user groups with active (direct) members who can't read private
	 * messages: com_messages needs administrator login and its own Manage permission. A
	 * member may have those through another group, so each member is checked.
	 *
	 * @param   list<int>  $groups  Group IDs
	 *
	 * @return  list<string>
	 */
	private function groupsWithoutMessages(array $groups): array
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName(['m.group_id', 'm.user_id']))
			->from($db->quoteName('#__user_usergroup_map', 'm'))
			->join('INNER', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('m.user_id'))
			->whereIn($db->quoteName('m.group_id'), $groups)
			->where($db->quoteName('u.block') . ' = 0');

		$without = [];
		$checked = [];

		foreach ($db->setQuery($query)->loadObjectList() as $row) {
			$group = (int) $row->group_id;
			$id    = (int) $row->user_id;

			if (isset($without[$group])) {
				continue;
			}

			if (!isset($checked[$id])) {
				$user         = $this->getUserFactory()->loadUserById($id);
				$checked[$id] = (bool) $user->authorise('core.login.admin') && (bool) $user->authorise('core.manage', 'com_messages');
			}

			if (!$checked[$id]) {
				$without[$group] = $group;
			}
		}

		if ($without === []) {
			return [];
		}

		$query = $db->createQuery()
			->select($db->quoteName('title'))
			->from($db->quoteName('#__usergroups'))
			->whereIn($db->quoteName('id'), array_values($without))
			->order($db->quoteName('title'));

		return array_values(array_map('strval', $db->setQuery($query)->loadColumn()));
	}

	/**
	 * The extension of a workflow, e.g. com_content.article; '' when unknown.
	 */
	private function workflowExtension(int $workflowId): string
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('extension'))
			->from($db->quoteName('#__workflows'))
			->where($db->quoteName('id') . ' = :id')
			->bind(':id', $workflowId, ParameterType::INTEGER);

		return (string) $db->setQuery($query)->loadResult();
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
	 * The title, author, last modifier, state, category, access level and language of an
	 * item, from its table.
	 *
	 * Unknown values are '' and 0: the notification then says "unknown title", and the
	 * author and modifier options have nobody to notify.
	 *
	 * @return  array{title: string, author: int, modifier: int, state: int, catid: int, access: int,
	 *                language: string, publish_up: ?string, publish_down: ?string}
	 */
	private function loadItem(string $context, int $pk): array
	{
		$item  = [
			'title'        => '',
			'author'       => 0,
			'modifier'     => 0,
			'state'        => 0,
			'catid'        => 0,
			'access'       => 0,
			'language'     => '',
			'publish_up'   => null,
			'publish_down' => null,
		];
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

		$columns = ['author' => 'created_by', 'modifier' => 'modified_by', 'state' => 'published', 'catid' => 'catid', 'access' => 'access'];

		foreach ($columns as $key => $field) {
			$column = $table->getColumnAlias($field);

			if ($table->hasField($column)) {
				$item[$key] = (int) $table->{$column};
			}
		}

		$column = $table->getColumnAlias('language');

		if ($table->hasField($column)) {
			$item['language'] = (string) $table->{$column};
		}

		foreach (['publish_up', 'publish_down'] as $field) {
			$column = $table->getColumnAlias($field);

			if ($table->hasField($column) && \is_string($table->{$column}) && $table->{$column} !== '') {
				$item[$field] = $table->{$column};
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
