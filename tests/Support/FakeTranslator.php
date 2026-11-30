<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Support;

use Yepr\Plugin\Workflow\Notificationext\Notification\Translator;
use Yepr\Plugin\Workflow\Notificationext\Notification\TranslatorFactory;

/**
 * Translations in memory, per language; a key without a translation comes back as it is,
 * as with Joomla's Language.
 */
final class FakeTranslator implements Translator, TranslatorFactory
{
    /** @var list<string> */
    public array $languagesAskedFor = [];

    /**
     * @param  array<string, array<string, string>>  $strings  language => key => text
     */
    public function __construct(
        private array $strings = [],
        private string $language = 'en-GB'
    ) {
    }

    public function translate(string $key): string
    {
        return $this->strings[$this->language][$key] ?? $key;
    }

    public function forLanguage(string $language): Translator
    {
        $this->languagesAskedFor[] = $language;

        return new self($this->strings, $language);
    }

    /**
     * The plugin's real en-GB strings, and Dutch versions of the ones the messages use.
     */
    public static function withPluginStrings(): self
    {
        $ini = parse_ini_file(
            Package::pluginDir() . '/language/en-GB/plg_workflow_notificationext.ini',
            false,
            INI_SCANNER_RAW
        ) ?: [];

        $english = [];

        foreach ($ini as $key => $value) {
            $english[(string) $key] = str_replace('\"', '"', (string) $value);
        }

        $english['COM_WORKFLOW_BASIC_STAGE'] = 'Basic Stage';

        return new self([
            'en-GB' => $english,
            'nl-NL' => [
                'PLG_WORKFLOW_NOTIFICATIONEXT_ON_TRANSITION_SUBJECT' => 'De fase van "%s" is veranderd',
                'PLG_WORKFLOW_NOTIFICATIONEXT_ON_TRANSITION_MSG'     => 'Titel: %1$s. Overgang "%2$s" uitgevoerd door %3$s. Nieuwe fase: %4$s.',
                'PLG_WORKFLOW_NOTIFICATIONEXT_NO_TITLE'              => 'Onbekende titel',
                'PLG_WORKFLOW_NOTIFICATIONEXT_NO_ACTOR'              => 'Het systeem',
                'COM_WORKFLOW_BASIC_STAGE'                           => 'Basisfase',
                'MY_EXTRA_TEXT'                                      => 'Graag nakijken',
            ],
        ]);
    }
}
