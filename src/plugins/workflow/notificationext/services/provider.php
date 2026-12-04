<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Yepr\Plugin\Workflow\Notificationext\Extension\Notificationext;
use Yepr\Plugin\Workflow\Notificationext\Notification\Notifier;
use Yepr\Plugin\Workflow\Notificationext\Service\DatabaseUserDirectory;
use Yepr\Plugin\Workflow\Notificationext\Service\LanguageTranslatorFactory;
use Yepr\Plugin\Workflow\Notificationext\Service\MailTemplateChannel;
use Yepr\Plugin\Workflow\Notificationext\Service\PrivateMessageChannel;
use Yepr\Plugin\Workflow\Notificationext\Service\UserItemAccess;

/**
 * The composition root: the only place where the plugin's services are wired.
 *
 * The plugin is built lazily, when one of its events is dispatched; the Notifier (with
 * the user directory, the languages and the two channels) only on the first transition.
 */
return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->share(
			Notifier::class,
			static function (Container $container): Notifier {
				$app = Factory::getApplication();
				$db  = $container->get(DatabaseInterface::class);

				return new Notifier(
					new DatabaseUserDirectory(
						$db,
						$container->get(UserFactoryInterface::class),
						(string) ComponentHelper::getParams('com_languages')->get('administrator', 'en-GB'),
						array_values(array_map('strval', array_keys(LanguageHelper::getInstalledLanguages(1))))
					),
					new LanguageTranslatorFactory($container->get(LanguageFactoryInterface::class), $app->get('debug_lang')),
					new PrivateMessageChannel($app),
					new MailTemplateChannel(
						$container->get(MailerFactoryInterface::class),
						$container->get(LanguageFactoryInterface::class),
						$db
					),
					new UserItemAccess($container->get(UserFactoryInterface::class))
				);
			}
		);

		$container->set(
			PluginInterface::class,
			$container->lazy(Notificationext::class, static function (Container $container): Notificationext {
				$plugin = new Notificationext(
					(array) PluginHelper::getPlugin('workflow', 'notificationext'),
					static fn (): Notifier => $container->get(Notifier::class)
				);
				$plugin->setApplication(Factory::getApplication());
				$plugin->setDatabase($container->get(DatabaseInterface::class));
				$plugin->setUserFactory($container->get(UserFactoryInterface::class));

				return $plugin;
			})
		);
	}
};
