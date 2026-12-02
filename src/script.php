<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\Component\Mails\Administrator\Model\TemplateModel;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Install script for the Workflow - Notification Extended plugin, as a service provider.
 *
 * - Refuses a site it cannot run on.
 * - Registers the mail template of the transition email on install and update, and
 *   removes it on uninstall.
 * - Does NOT enable the plugin: with core's Workflow - Notification plugin also enabled,
 *   every notification would be sent twice (both read the same transition options).
 */
return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->set(
			InstallerScriptInterface::class,
			static fn (): InstallerScriptInterface => new class () implements InstallerScriptInterface {
				/**
				 * The oldest Joomla this runs on: the provider uses lazy plugin loading
				 * ($container->lazy()), which came in Joomla 6.1.
				 */
				private const MINIMUM_JOOMLA = '6.1';

				private const MINIMUM_PHP = '8.3';

				/**
				 * The mail template; the same as in the plugin's TransitionMail class
				 * (PackageTest checks that), which cannot be loaded from here.
				 */
				private const TEMPLATE_ID = 'plg_workflow_notificationext.transition';

				private const TEMPLATE_SUBJECT = 'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_SUBJECT';

				private const TEMPLATE_BODY = 'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_BODY';

				private const TEMPLATE_HTMLBODY = 'PLG_WORKFLOW_NOTIFICATIONEXT_MAIL_TRANSITION_HTMLBODY';

				private const TEMPLATE_TAGS = [
					'title', 'transition', 'stage', 'actor', 'receiver', 'text',
					'admin', 'site', 'item_admin_url', 'item_site_url', 'sitename', 'siteurl',
				];

				private ?CMSApplicationInterface $app = null;

				public function setApplication(CMSApplicationInterface $app): void
				{
					$this->app = $app;
				}

				public function install(InstallerAdapter $adapter): bool
				{
					$this->registerMailTemplate();

					return true;
				}

				public function update(InstallerAdapter $adapter): bool
				{
					$this->registerMailTemplate();

					return true;
				}

				public function uninstall(InstallerAdapter $adapter): bool
				{
					$ids     = [self::TEMPLATE_ID];
					$model   = $this->templateModel();
					$deleted = false;

					try {
						$deleted = $model !== null && $model->delete($ids);
					} catch (\Exception) {
						$deleted = false;
					}

					// com_mails' model checks the user's delete permission, which a
					// command line uninstall does not have: then remove the rows directly.
					if (!$deleted) {
						$db    = Factory::getContainer()->get(DatabaseInterface::class);
						$id    = self::TEMPLATE_ID;
						$query = $db->createQuery()
							->delete($db->quoteName('#__mail_templates'))
							->where($db->quoteName('template_id') . ' = :id')
							->bind(':id', $id);

						$db->setQuery($query)->execute();
					}

					return true;
				}

				public function preflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'uninstall') {
						return true;
					}

					if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
						$this->app?->enqueueMessage(
							\sprintf('The Workflow - Notification Extended plugin needs PHP %s or later.', self::MINIMUM_PHP),
							'error'
						);

						return false;
					}

					if (version_compare(JVERSION, self::MINIMUM_JOOMLA, '<')) {
						$this->app?->enqueueMessage(
							\sprintf('The Workflow - Notification Extended plugin needs Joomla %s or later.', self::MINIMUM_JOOMLA),
							'error'
						);

						return false;
					}

					return true;
				}

				public function postflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'install') {
						$this->app?->enqueueMessage(
							'Workflow - Notification Extended is installed, not enabled. It reads the same transition'
							. ' settings as core\'s Workflow - Notification plugin: disable that one first, or every'
							. ' notification is sent twice. Then enable this one.',
							'notice'
						);
					}

					return true;
				}

				/**
				 * Create the mail template, or reset its default (language independent)
				 * texts and tags on an update. Texts an administrator wrote per language
				 * are separate rows and stay as they are.
				 */
				private function registerMailTemplate(): void
				{
					try {
						$db    = Factory::getContainer()->get(DatabaseInterface::class);
						$id       = self::TEMPLATE_ID;
						$language = '';
						$query    = $db->createQuery()
							->select('COUNT(*)')
							->from($db->quoteName('#__mail_templates'))
							->where($db->quoteName('template_id') . ' = :id')
							->where($db->quoteName('language') . ' = :language')
							->bind(':id', $id)
							->bind(':language', $language);

						$exists = (int) $db->setQuery($query)->loadResult() > 0;
						$model  = $this->templateModel();
						$data   = [
							'template_id' => self::TEMPLATE_ID,
							'language'    => '',
							'subject'     => self::TEMPLATE_SUBJECT,
							'body'        => self::TEMPLATE_BODY,
							'htmlbody'    => self::TEMPLATE_HTMLBODY,
							'params'      => json_encode(['tags' => self::TEMPLATE_TAGS]),
						];

						// What MailTemplate::createTemplate() did, before it was deprecated in 6.2.
						if (!$exists) {
							$data['extension']   = explode('.', self::TEMPLATE_ID, 2)[0];
							$data['attachments'] = '';
						}

						$saved = $model !== null && $model->save($data);
					} catch (\Exception) {
						$saved = false;
					}

					if (!$saved) {
						$this->app?->enqueueMessage(
							'Workflow - Notification Extended: the mail template ' . self::TEMPLATE_ID
							. ' could not be registered; emails of transitions will not be sent. Install the plugin again.',
							'warning'
						);
					}
				}

				/**
				 * com_mails' template model, which registers and removes mail templates.
				 */
				private function templateModel(): ?TemplateModel
				{
					$app       = $this->app ?? Factory::getApplication();
					$component = $app->bootComponent('com_mails');

					if (!$component instanceof MVCFactoryServiceInterface) {
						return null;
					}

					$model = $component->getMVCFactory()->createModel('Template', 'Administrator', ['ignore_request' => true]);

					return $model instanceof TemplateModel ? $model : null;
				}
			}
		);
	}
};
