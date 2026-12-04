<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Unit\Notification;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Notificationext\Notification\MessageBuilder;
use Yepr\Plugin\Workflow\Notificationext\Notification\TransitionMail;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\FakeItemAccess;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\FakeTranslator;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\FakeUserDirectory;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\Notices;

/**
 * The text of the private message and the values of the mail template's tags.
 */
final class MessageBuilderTest extends TestCase
{
    private FakeTranslator $translators;

    private FakeItemAccess $access;

    protected function setUp(): void
    {
        $this->translators = FakeTranslator::withPluginStrings();
        // User 20 manages articles in the administrator; the author may edit their own.
        $this->access = new FakeItemAccess(managers: [20], ownEditors: [Notices::AUTHOR]);
    }

    public function testTheMessageAsCoreWritesIt(): void
    {
        $builder = new MessageBuilder(Notices::notice(), '', $this->access);
        $english = $this->translators->forLanguage('en-GB');

        self::assertSame('The stage of "An article" has been changed', $builder->subject($english));
        self::assertSame(
            'Title: An article. Transition "Publish" performed by Ann Actor. New stage: Basic Stage.',
            $builder->body($english)
        );
    }

    public function testTheMessageIsInTheReceiversLanguage(): void
    {
        $builder = new MessageBuilder(Notices::notice(), 'MY_EXTRA_TEXT', $this->access);
        $dutch   = $this->translators->forLanguage('nl-NL');

        self::assertSame('De fase van "An article" is veranderd', $builder->subject($dutch));
        self::assertSame(
            "Titel: An article. Overgang \"Publish\" uitgevoerd door Ann Actor. Nieuwe fase: Basisfase.<br>\nGraag nakijken",
            $builder->body($dutch)
        );
    }

    public function testTheExtraTextIsEscapedAndKeepsItsLines(): void
    {
        $builder = new MessageBuilder(Notices::notice(), "Check <b>this</b>\nand that", $this->access);
        $body    = $builder->body($this->translators->forLanguage('en-GB'));

        self::assertStringEndsWith("<br>\nCheck &lt;b&gt;this&lt;/b&gt;<br>\nand that", $body);
    }

    public function testTitlesAndNamesAreEscapedInTheBody(): void
    {
        $builder = new MessageBuilder(Notices::notice(title: '<script>alert(1)</script> & co', actorName: '<i>Eve</i>'), '', $this->access);
        $body    = $builder->body($this->translators->forLanguage('en-GB'));

        self::assertStringNotContainsString('<script>', $body);
        self::assertStringNotContainsString('<i>', $body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; co', $body);
        self::assertStringContainsString('&lt;i&gt;Eve&lt;/i&gt;', $body);
    }

    /**
     * com_messages shows the subject unescaped in the message view, and escaped in the
     * list: only the characters that can make a tag are escaped.
     */
    public function testTheSubjectCannotHoldATag(): void
    {
        $builder = new MessageBuilder(Notices::notice(title: '<script>x</script> & co'), '', $this->access);
        $subject = $builder->subject($this->translators->forLanguage('en-GB'));

        self::assertSame('The stage of "&lt;script&gt;x&lt;/script&gt; & co" has been changed', $subject);
    }

    public function testAnUnknownTitleAndActor(): void
    {
        $builder = new MessageBuilder(Notices::notice(title: '', actorName: ''), '', $this->access);
        $english = $this->translators->forLanguage('en-GB');
        $dutch   = $this->translators->forLanguage('nl-NL');

        self::assertSame('The stage of "Unknown title" has been changed', $builder->subject($english));
        self::assertStringContainsString('performed by The system', $builder->body($english));
        self::assertStringContainsString('Onbekende titel', $builder->body($dutch));
        self::assertStringContainsString('Het systeem', $builder->body($dutch));
    }

    public function testABrokenTranslationDoesNotEndTheTransition(): void
    {
        $broken  = new FakeTranslator(['xx-XX' => ['PLG_WORKFLOW_NOTIFICATIONEXT_ON_TRANSITION_MSG' => 'Only %5$s']]);
        $builder = new MessageBuilder(Notices::notice(), '', $this->access);

        self::assertSame('Only %5$s An article / Publish / Ann Actor / COM_WORKFLOW_BASIC_STAGE', $builder->body($broken->forLanguage('xx-XX')));
    }

    public function testTheTemplateDataHasEveryTagUnescaped(): void
    {
        $builder  = new MessageBuilder(Notices::notice(title: 'Tom & <Jerry>'), 'MY_EXTRA_TEXT', $this->access);
        $receiver = FakeUserDirectory::user(20, 'nl-NL');
        $data     = $builder->templateData($this->translators->forLanguage('nl-NL'), $receiver);

        self::assertSame(TransitionMail::TAGS, array_keys($data));
        self::assertSame(
            [
                'admin'          => [['item_admin_url' => Notices::ADMIN_URL]],
                'site'           => [],
                'item_admin_url' => Notices::ADMIN_URL,
                'item_site_url'  => '',
                'sitename'       => 'Test site',
                'siteurl'        => 'http://localhost/site/',
                'stage'          => 'Basisfase',
                'transition'     => 'Publish',
                'actor'          => 'Ann Actor',
                'receiver'       => 'User 20',
                'text'           => 'Graag nakijken',
                'title'          => 'Tom & <Jerry>',
            ],
            $data
        );
    }

    public function testAUserWithoutTheAdministratorGetsTheSiteLinkOfAPublishedItem(): void
    {
        $notice  = Notices::notice(siteUrl: 'http://localhost/site/my-article', siteEditUrl: 'http://localhost/site/edit/7');
        $builder = new MessageBuilder($notice, '', $this->access);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), FakeUserDirectory::user(30, mayReceiveMessages: false));

        self::assertSame([], $data['admin']);
        self::assertSame('', $data['item_admin_url']);
        self::assertSame([['item_site_url' => 'http://localhost/site/my-article']], $data['site']);
        self::assertSame('http://localhost/site/my-article', $data['item_site_url']);
    }

    public function testBeforePublishingTheAuthorGetsTheEditLinkOnTheSite(): void
    {
        $builder = new MessageBuilder(Notices::notice(siteEditUrl: 'http://localhost/site/edit/7'), '', $this->access);
        $author  = FakeUserDirectory::user(Notices::AUTHOR, mayReceiveMessages: false);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), $author);

        self::assertSame([['item_site_url' => 'http://localhost/site/edit/7']], $data['site']);
        self::assertSame([], $data['admin']);
    }

    public function testBeforePublishingOthersWithoutTheAdministratorGetNoLink(): void
    {
        $builder = new MessageBuilder(Notices::notice(siteEditUrl: 'http://localhost/site/edit/7'), '', $this->access);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), FakeUserDirectory::user(30, mayReceiveMessages: false));

        self::assertSame([], $data['site']);
        self::assertSame([], $data['admin']);
        self::assertSame('', $data['item_site_url']);
        self::assertSame('', $data['item_admin_url']);
    }

    public function testAUserWithTheAdministratorGetsOnlyThatLink(): void
    {
        $builder = new MessageBuilder(Notices::notice(siteUrl: 'http://localhost/site/my-article'), '', $this->access);
        $editor  = FakeUserDirectory::user(20, mayReceiveMessages: false);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), $editor);

        self::assertSame([['item_admin_url' => Notices::notice()->itemAdminUrl]], $data['admin']);
        self::assertSame([], $data['site']);
        self::assertSame('', $data['item_site_url']);
        self::assertSame(['manage', 20, 'com_content'], $this->access->asked[0]);
    }

    public function testWhoMayNotManageTheComponentGetsNoAdminLink(): void
    {
        // User 30 may log in to the administrator, but not manage articles: the site link.
        $builder = new MessageBuilder(Notices::notice(siteUrl: 'http://localhost/site/my-article'), '', $this->access);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), FakeUserDirectory::user(30));

        self::assertSame([], $data['admin']);
        self::assertSame([['item_site_url' => 'http://localhost/site/my-article']], $data['site']);
    }

    public function testAPublishedItemOutsideTheReceiversViewLevelsGetsNoLink(): void
    {
        $access  = new FakeItemAccess(viewLevels: [30 => [1, 2]]);
        $builder = new MessageBuilder(Notices::notice(siteUrl: 'http://localhost/site/my-article', accessLevel: 3), '', $access);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), FakeUserDirectory::user(30));

        self::assertSame([], $data['site']);
        self::assertSame('', $data['item_site_url']);
        self::assertContains(['view', 30, 3], $access->asked);
    }

    public function testBeforePublishingAnEditorGetsTheEditLinkOnTheSite(): void
    {
        $access  = new FakeItemAccess(editors: [30]);
        $builder = new MessageBuilder(Notices::notice(siteEditUrl: 'http://localhost/site/edit/7'), '', $access);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), FakeUserDirectory::user(30));

        self::assertSame([['item_site_url' => 'http://localhost/site/edit/7']], $data['site']);
        self::assertContains(['edit', 30, 'com_content.article.7'], $access->asked);
    }

    public function testBeforePublishingAnAuthorWhoMayNotEditGetsNoLink(): void
    {
        $builder = new MessageBuilder(Notices::notice(siteEditUrl: 'http://localhost/site/edit/7'), '', new FakeItemAccess());
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), FakeUserDirectory::user(Notices::AUTHOR));

        self::assertSame([], $data['site']);
        self::assertSame([], $data['admin']);
    }

    public function testNoExtraTextIsAnEmptyTag(): void
    {
        $builder = new MessageBuilder(Notices::notice(), '', $this->access);
        $data    = $builder->templateData($this->translators->forLanguage('en-GB'), FakeUserDirectory::user(20));

        self::assertSame('', $data['text']);
    }
}
