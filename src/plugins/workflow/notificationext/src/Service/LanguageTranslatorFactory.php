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
use Yepr\Plugin\Workflow\Notificationext\Notification\Translator;
use Yepr\Plugin\Workflow\Notificationext\Notification\TranslatorFactory;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Translators on Joomla's languages, with the administrator's main strings and those of
 * com_workflow (stage and transition titles are often their language keys) and of this
 * plugin.
 *
 * Joomla's language factory caches one Language object per tag (and debug setting).
 * MailTemplate::send() gets its Language for the receiver from that same factory, with
 * the site's debug_lang setting, and translates the template's subject and body with it.
 * So loading the plugin's strings here also makes them available to the mail template.
 * That matters: com_mails loads them itself only once per request (MailsHelper caches
 * per extension, not per language), so a second receiver language in one transition
 * would otherwise get the bare language keys.
 */
final class LanguageTranslatorFactory implements TranslatorFactory
{
	private const EXTENSION = 'plg_workflow_notificationext';

	/**
	 * @var  array<string, Translator>
	 */
	private array $translators = [];

	/**
	 * @param   LanguageFactoryInterface  $languages  Joomla's (caching) language factory
	 * @param   mixed                     $debug      The site's debug_lang setting, exactly as MailTemplate reads it
	 */
	public function __construct(
		private readonly LanguageFactoryInterface $languages,
		private readonly mixed $debug
	) {
	}

	public function forLanguage(string $language): Translator
	{
		if (!isset($this->translators[$language])) {
			$lang = $this->languages->createLanguage($language, $this->debug);

			// Core's Basic Workflow names its transitions with keys of the main file (PUBLISH, ...).
			$lang->load('joomla', JPATH_ADMINISTRATOR);
			$lang->load('com_workflow', JPATH_ADMINISTRATOR);
			$lang->load(self::EXTENSION, JPATH_ADMINISTRATOR)
				|| $lang->load(self::EXTENSION, JPATH_PLUGINS . '/workflow/notificationext');

			$this->translators[$language] = new LanguageTranslator($lang);
		}

		return $this->translators[$language];
	}
}
