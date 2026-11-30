<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Unit\Notification;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Notificationext\Notification\ItemLink;
use Yepr\Plugin\Workflow\Notificationext\Notification\ReceiverLanguage;

/**
 * The receiver's language, and the link to the item.
 */
final class ReceiverLanguageAndLinkTest extends TestCase
{
    private const INSTALLED = ['en-GB', 'nl-NL', 'de-DE'];

    /**
     * @return  iterable<string, array{string, string, string, list<string>, string}>
     */
    public static function languages(): iterable
    {
        yield 'the admin language first' => ['nl-NL', 'de-DE', 'en-GB', self::INSTALLED, 'nl-NL'];
        yield 'then the site language' => ['', 'de-DE', 'en-GB', self::INSTALLED, 'de-DE'];
        yield 'then the default' => ['', '', 'nl-NL', self::INSTALLED, 'nl-NL'];
        yield 'an uninstalled admin language is skipped' => ['fr-FR', 'de-DE', 'en-GB', self::INSTALLED, 'de-DE'];
        yield 'an uninstalled site language is skipped' => ['', 'fr-FR', 'nl-NL', self::INSTALLED, 'nl-NL'];
        yield 'no installed list: no check' => ['fr-FR', '', 'en-GB', [], 'fr-FR'];
        yield 'no default at all' => ['', '', '', self::INSTALLED, 'en-GB'];
        yield 'spaces' => [' nl-NL ', '', 'en-GB', self::INSTALLED, 'nl-NL'];
    }

    /**
     * @param  list<string>  $installed
     */
    #[DataProvider('languages')]
    public function testLanguage(string $admin, string $site, string $default, array $installed, string $expected): void
    {
        self::assertSame($expected, ReceiverLanguage::choose($admin, $site, $default, $installed));
    }

    public function testTheAdminLinkOfAnArticle(): void
    {
        self::assertSame(
            'http://localhost/site/administrator/index.php?option=com_content&task=article.edit&id=7',
            ItemLink::admin('http://localhost/site/', 'com_content.article', 7)
        );
        self::assertSame(
            'https://example.org/administrator/index.php?option=com_contact&task=contact.edit&id=3',
            ItemLink::admin('https://example.org', 'com_contact.contact', 3)
        );
    }

    /**
     * @return  iterable<string, array{string, int}>
     */
    public static function noLinks(): iterable
    {
        yield 'no ID' => ['com_content.article', 0];
        yield 'no item type' => ['com_content', 7];
        yield 'not a component' => ['mod_x.article', 7];
        yield 'something injected' => ['com_content.article&task=x', 7];
        yield 'quotes' => ['com_content.a"rticle', 7];
    }

    #[DataProvider('noLinks')]
    public function testNoLinkForAnythingElse(string $context, int $id): void
    {
        self::assertSame('', ItemLink::admin('http://localhost/', $context, $id));
    }
}
