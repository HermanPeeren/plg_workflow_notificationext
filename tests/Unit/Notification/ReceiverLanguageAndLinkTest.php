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
            'http://localhost/site/administrator/index.php?option=com_content&view=articles&filter%5Bsearch%5D=id%3A7',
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
        self::assertSame('', ItemLink::siteView($context, $id, 2, '*'));
        self::assertSame('', ItemLink::siteEdit($context, $id));
    }

    public function testTheSiteLinksOfAnArticle(): void
    {
        self::assertSame('index.php?option=com_content&view=article&id=7&catid=2', ItemLink::siteView('com_content.article', 7, 2, '*'));
        self::assertSame(
            'index.php?option=com_content&view=article&id=7&catid=2&lang=nl-NL',
            ItemLink::siteView('com_content.article', 7, 2, 'nl-NL')
        );
        self::assertSame('index.php?option=com_content&view=article&id=7&catid=2', ItemLink::siteView('com_content.article', 7, 2, 'x&y=1'));
        self::assertSame('index.php?option=com_content&task=article.edit&a_id=7', ItemLink::siteEdit('com_content.article', 7));
    }

    public function testOnlyArticlesHaveSiteLinks(): void
    {
        self::assertSame('', ItemLink::siteView('com_contact.contact', 3, 2, '*'));
        self::assertSame('', ItemLink::siteEdit('com_contact.contact', 3));
    }

    /**
     * @return  iterable<string, array{mixed, int, bool}>
     */
    public static function publishedAfter(): iterable
    {
        yield 'the transition publishes' => ['1', 0, true];
        yield 'the transition unpublishes' => ['0', 1, false];
        yield 'the transition trashes' => ['-2', 1, false];
        yield 'an integer' => [1, 0, true];
        yield 'no publishing option: published now' => [null, 1, true];
        yield 'no publishing option: unpublished now' => [null, 0, false];
        yield 'an empty option: as it is' => ['', 1, true];
    }

    /**
     * @return  iterable<string, array{?string, ?string, bool}>
     */
    public static function publishingDates(): iterable
    {
        yield 'no dates' => [null, null, true];
        yield 'started' => ['2026-01-01 00:00:00', null, true];
        yield 'starts tomorrow' => ['2026-12-03 12:00:00', null, false];
        yield 'finishes tomorrow' => [null, '2026-12-03 12:00:00', true];
        yield 'finished' => ['2026-01-01 00:00:00', '2026-12-01 00:00:00', false];
        yield 'not a date' => ['nonsense', null, true];
    }

    #[DataProvider('publishingDates')]
    public function testWithinPublishingDates(?string $up, ?string $down, bool $expected): void
    {
        $now = (int) strtotime('2026-12-02 12:00:00 UTC');

        self::assertSame($expected, ItemLink::withinPublishingDates($up, $down, $now));
    }

    #[DataProvider('publishedAfter')]
    public function testPublishedAfter(mixed $option, int $state, bool $expected): void
    {
        self::assertSame($expected, ItemLink::publishedAfter($option, $state));
    }
}
