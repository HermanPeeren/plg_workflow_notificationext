<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Notificationext\Notification\MessageBuilder;
use Yepr\Plugin\Workflow\Notificationext\Notification\TransitionMail;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\Package;

/**
 * The mail template: what the install script registers, what the plugin sends and what
 * com_mails shows agree with each other.
 */
final class MailTemplateTest extends TestCase
{
    public function testTheInstallScriptRegistersTheTemplateThePluginSends(): void
    {
        $script = (string) file_get_contents(Package::root() . '/src/script.php');

        $expected = [
            'TEMPLATE_ID'       => TransitionMail::TEMPLATE_ID,
            'TEMPLATE_SUBJECT'  => TransitionMail::SUBJECT,
            'TEMPLATE_BODY'     => TransitionMail::BODY,
            'TEMPLATE_HTMLBODY' => TransitionMail::HTMLBODY,
        ];

        foreach ($expected as $constant => $value) {
            self::assertStringContainsString("const {$constant} = '{$value}';", $script);
        }

        $list = preg_match('/const TEMPLATE_TAGS = \[(.*?)\];/s', $script, $match) === 1 ? $match[1] : '';
        preg_match_all("/'([a-z_]+)'/", $list, $tags);

        self::assertSame(TransitionMail::TAGS, $tags[1]);
    }

    /**
     * com_mails derives the extension from the template ID and the title and description
     * keys from both parts: plg_x.transition → PLG_X_MAIL_TRANSITION_TITLE.
     */
    public function testComMailsFindsTheTitleAndDescription(): void
    {
        [$extension, $sub] = explode('.', TransitionMail::TEMPLATE_ID, 2);

        self::assertSame(Package::name(), $extension);

        $ini = $this->ini();

        foreach (['TITLE', 'DESC'] as $suffix) {
            self::assertArrayHasKey(strtoupper($extension . '_MAIL_' . $sub . '_' . $suffix), $ini);
        }

        // The "Extension" column shows the extension's name.
        self::assertArrayHasKey(strtoupper($extension), $ini);
    }

    public function testTheTextsUseOnlyTheTemplatesTags(): void
    {
        $ini = $this->ini();

        foreach ([TransitionMail::SUBJECT, TransitionMail::BODY, TransitionMail::HTMLBODY] as $key) {
            self::assertArrayHasKey($key, $ini);

            preg_match_all('/\{\/?([A-Z_]+)\}/', $ini[$key], $used);

            foreach ($used[1] as $tag) {
                self::assertContains(strtolower($tag), TransitionMail::TAGS, $tag . ' in ' . $key);
            }
        }
    }

    public function testEveryTextTagIsEscapedInHtml(): void
    {
        self::assertSame([], array_values(array_diff(TransitionMail::UNSAFE_TAGS, TransitionMail::TAGS)));
        self::assertSame(['admin', 'site'], array_values(array_diff(TransitionMail::TAGS, TransitionMail::UNSAFE_TAGS)));
    }

    /**
     * com_mails replaces the tags in the order of the data, also in what an earlier tag
     * put in: the texts others write come after the blocks, so they can't open one.
     */
    public function testTheBlocksComeBeforeTheTexts(): void
    {
        $position = array_flip(TransitionMail::TAGS);

        foreach (['title', 'text', 'actor', 'receiver', 'transition', 'stage'] as $text) {
            self::assertGreaterThan($position['site'], $position[$text], $text);
            self::assertGreaterThan($position['item_site_url'], $position[$text], $text);
        }
    }

    /**
     * The link in the administrator only in the block {ADMIN}, the one on the site only in
     * {SITE}: each receiver gets one of the two (MessageBuilder::templateData()).
     */
    public function testTheLinksAreInTheirBlocks(): void
    {
        $ini = $this->ini();

        foreach ([TransitionMail::BODY, TransitionMail::HTMLBODY] as $key) {
            self::assertMatchesRegularExpression('/\{ADMIN\}[^{]*\{ITEM_ADMIN_URL\}[^{]*\{\/ADMIN\}/', $ini[$key], $key);
            self::assertMatchesRegularExpression('/\{SITE\}[^{]*\{ITEM_SITE_URL\}[^{]*\{\/SITE\}/', $ini[$key], $key);
        }
    }

    public function testThePrivateMessageStringsAreThere(): void
    {
        $ini = $this->ini();

        foreach ([MessageBuilder::SUBJECT, MessageBuilder::MESSAGE, MessageBuilder::NO_TITLE, MessageBuilder::NO_ACTOR] as $key) {
            self::assertArrayHasKey($key, $ini);
        }

        self::assertStringContainsString('%4$s', $ini[MessageBuilder::MESSAGE]);
    }

    /**
     * @return  array<string, string>
     */
    private function ini(): array
    {
        $ini = parse_ini_file(Package::pluginDir() . '/language/en-GB/' . Package::name() . '.ini', false, INI_SCANNER_RAW);

        self::assertIsArray($ini);

        $strings = [];

        foreach ($ini as $key => $value) {
            $strings[(string) $key] = (string) $value;
        }

        return $strings;
    }
}
