<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Service;

use Joomla\CMS\Language\Language;
use Yepr\Plugin\Workflow\Notificationext\Notification\Translator;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A Translator on a Joomla Language object.
 */
final class LanguageTranslator implements Translator
{
	public function __construct(private readonly Language $language)
	{
	}

	public function translate(string $key): string
	{
		return $key === '' ? '' : $this->language->_($key);
	}
}
