<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Unit\Notification;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Notificationext\Notification\Notifier;
use Yepr\Plugin\Workflow\Notificationext\Notification\Result;
use Yepr\Plugin\Workflow\Notificationext\Notification\TransitionMail;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\FakeItemAccess;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\FakeTranslator;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\FakeUserDirectory;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\Notices;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\RecordingEmailChannel;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\RecordingMessageChannel;

/**
 * One transition of one item, from the options to what is sent.
 */
final class NotifierTest extends TestCase
{
    private const EDITORS = 4;

    private FakeUserDirectory $users;

    private FakeTranslator $translators;

    private RecordingMessageChannel $messages;

    private RecordingEmailChannel $emails;

    private Notifier $notifier;

    protected function setUp(): void
    {
        $this->users = (new FakeUserDirectory())
            ->add(FakeUserDirectory::user(Notices::ACTOR), self::EDITORS)
            ->add(FakeUserDirectory::user(Notices::AUTHOR, 'nl-NL'))
            ->add(FakeUserDirectory::user(Notices::MODIFIER, inboxLocked: true))
            ->add(FakeUserDirectory::user(20))
            ->add(FakeUserDirectory::user(30, 'nl-NL'), self::EDITORS)
            ->add(FakeUserDirectory::user(31, blocked: true), self::EDITORS)
            ->add(FakeUserDirectory::user(32, email: '', mayReceiveMessages: true), self::EDITORS)
            ->add(FakeUserDirectory::user(33, mayReceiveMessages: false), self::EDITORS);

        $this->translators = FakeTranslator::withPluginStrings();
        $this->messages    = new RecordingMessageChannel();
        $this->emails      = new RecordingEmailChannel();
        $this->notifier    = new Notifier($this->users, $this->translators, $this->messages, $this->emails, new FakeItemAccess());
    }

    public function testSwitchedOffSendsNothingAndAsksNothing(): void
    {
        $options = Notices::options(['notification_send_mail' => '0', 'notification_groups' => [(string) self::EDITORS]]);
        $result  = $this->notifier->notify($options, Notices::notice());

        self::assertFalse($result->sentAnything());
        self::assertSame(0, $result->itemsWithoutRecipients);
        self::assertSame([], $this->users->groupQueries);
        self::assertSame([], $this->messages->sent);
    }

    public function testPrivateMessagesToAGroupWithoutTheActor(): void
    {
        $result = $this->notifier->notify(Notices::options(['notification_groups' => [(string) self::EDITORS]]), Notices::notice());

        // 31 is blocked, 33 may not use private messages, the actor (1) did it himself.
        self::assertSame([30, 32], $this->messages->receivers());
        self::assertSame([], $this->emails->sent);
        self::assertSame(2, $result->messagesSent);
        self::assertSame(0, $result->emailsSent);
    }

    public function testEachReceiverGetsTheMessageInTheirOwnLanguage(): void
    {
        $this->notifier->notify(Notices::options(['notification_groups' => [(string) self::EDITORS]]), Notices::notice());

        self::assertSame('nl-NL', $this->messages->sent[0]['language']);
        self::assertSame('De fase van "An article" is veranderd', $this->messages->sent[0]['subject']);
        self::assertSame('en-GB', $this->messages->sent[1]['language']);
        self::assertSame('The stage of "An article" has been changed', $this->messages->sent[1]['subject']);
        self::assertSame(['nl-NL', 'en-GB'], $this->translators->languagesAskedFor);
    }

    public function testTheMessageIsFromTheActor(): void
    {
        $this->notifier->notify(Notices::options(['notification_receivers' => ['20']]), Notices::notice());

        self::assertSame(Notices::ACTOR, $this->messages->sent[0]['from']);
    }

    public function testEmailsToTheAuthorAndModifier(): void
    {
        $options = Notices::options([
            'notification_delivery'      => 'email',
            'notification_send_author'   => '1',
            'notification_send_modified' => '1',
            'notification_text'          => 'MY_EXTRA_TEXT',
        ]);

        $result = $this->notifier->notify($options, Notices::notice());

        // The modifier's inbox is locked: no matter for an email.
        self::assertSame([Notices::AUTHOR, Notices::MODIFIER], $this->emails->receivers());
        self::assertSame([], $this->messages->sent);
        self::assertSame(2, $result->emailsSent);

        $first = $this->emails->sent[0];

        self::assertSame('nl-NL', $first['language']);
        self::assertSame('user10@example.invalid', $first['email']);
        self::assertSame(TransitionMail::TAGS, array_keys($first['data']));
        self::assertSame('Basisfase', $first['data']['stage']);
        self::assertSame('Graag nakijken', $first['data']['text']);
        self::assertSame('User 10', $first['data']['receiver']);
        self::assertSame(TransitionMail::UNSAFE_TAGS, $first['unsafe']);
        self::assertSame('MY_EXTRA_TEXT', $this->emails->sent[1]['data']['text']);
    }

    public function testBothToTheWholeGroup(): void
    {
        $options = Notices::options(['notification_delivery' => 'both', 'notification_groups' => [(string) self::EDITORS]]);

        $this->notifier->notify($options, Notices::notice());

        self::assertSame([30, 32], $this->messages->receivers());
        // 32 has no address; 33 may not use private messages but does get mail.
        self::assertSame([30, 33], $this->emails->receivers());
    }

    public function testTheCurrentUserWhenAskedFor(): void
    {
        $options = Notices::options(['notification_send_current_user' => '1', 'notification_groups' => [(string) self::EDITORS]]);

        $this->notifier->notify($options, Notices::notice());

        self::assertSame([Notices::ACTOR, 30, 32], $this->messages->receivers());
    }

    public function testNobodyToNotifyIsReported(): void
    {
        $result = $this->notifier->notify(Notices::options(['notification_receivers' => ['31']]), Notices::notice());

        self::assertFalse($result->sentAnything());
        self::assertSame(1, $result->itemsWithoutRecipients);
    }

    /**
     * Discussion joomla/joomla-cms#47078: a Super User moves their own article (author,
     * last modifier and actor in one). Nobody chosen gets it; the other Super Users do.
     */
    public function testNobodyChosenFallsBackToTheSuperUsers(): void
    {
        $this->users->superUsers = [Notices::ACTOR, 20, 31];

        $options = Notices::options(['notification_send_author' => '1', 'notification_send_modified' => '1']);
        $notice  = Notices::notice(actor: Notices::ACTOR, author: Notices::ACTOR, modifier: Notices::ACTOR);
        $result  = $this->notifier->notify($options, $notice);

        // The actor is left out, 31 is blocked.
        self::assertSame([20], $this->messages->receivers());
        self::assertSame(1, $result->superUserFallbacks);
        self::assertSame(0, $result->itemsWithoutRecipients);
    }

    public function testNoFallbackWhenSomebodyChosenGetsIt(): void
    {
        $this->users->superUsers = [20];

        $result = $this->notifier->notify(Notices::options(['notification_receivers' => ['30']]), Notices::notice());

        self::assertSame([30], $this->messages->receivers());
        self::assertSame(0, $result->superUserFallbacks);
    }

    public function testTheFallbackAlsoCoversChosenUsersWhoCannotReceiveIt(): void
    {
        $this->users->superUsers = [20];

        $result = $this->notifier->notify(Notices::options(['notification_receivers' => ['31']]), Notices::notice());

        self::assertSame([20], $this->messages->receivers());
        self::assertSame(1, $result->superUserFallbacks);
    }

    public function testTheFallbackCanBeSwitchedOff(): void
    {
        $this->users->superUsers = [20];

        $options = Notices::options(['notification_fallback_super_users' => '0']);
        $result  = $this->notifier->notify($options, Notices::notice());

        self::assertSame([], $this->messages->sent);
        self::assertSame(1, $result->itemsWithoutRecipients);
    }

    public function testNoSuperUserToFallBackOnIsReported(): void
    {
        $this->users->superUsers = [Notices::ACTOR];

        $result = $this->notifier->notify(Notices::options(), Notices::notice());

        self::assertFalse($result->sentAnything());
        self::assertSame(1, $result->itemsWithoutRecipients);
        self::assertSame(0, $result->superUserFallbacks);
    }

    public function testAUserThatDoesNotExistIsSkipped(): void
    {
        $result = $this->notifier->notify(Notices::options(['notification_receivers' => ['999', '20']]), Notices::notice());

        self::assertSame([20], $this->messages->receivers());
        self::assertSame(1, $result->messagesSent);
    }

    public function testAFailingMessageOrMailDoesNotStopTheOthers(): void
    {
        $this->messages->failFor = [30];
        $this->emails->failFor   = [20];

        $options = Notices::options(['notification_delivery' => 'both', 'notification_receivers' => ['20', '30']]);
        $result  = $this->notifier->notify($options, Notices::notice());

        self::assertSame([20], $this->messages->receivers());
        self::assertSame([30], $this->emails->receivers());
        self::assertSame(1, $result->messagesSent);
        self::assertSame(1, $result->emailsSent);
        self::assertSame(['message to 30 failed'], $result->messageErrors);
        self::assertSame(['mail to 20 failed'], $result->emailErrors);
        self::assertTrue($result->sentAnything());
    }

    public function testResultsOfSeveralItemsAddUp(): void
    {
        $options = Notices::options(['notification_receivers' => ['20']]);
        $first   = $this->notifier->notify($options, Notices::notice());
        $second  = $this->notifier->notify(Notices::options(['notification_receivers' => ['31']]), Notices::notice());
        $total   = $first->merge($second);

        self::assertSame(1, $total->messagesSent);
        self::assertSame(1, $total->itemsWithoutRecipients);
    }

    public function testFailuresOfWholeItemsAddUp(): void
    {
        $total = (new Result(failures: ['database gone']))->merge(new Result(messagesSent: 2, failures: ['again']));

        self::assertSame(['database gone', 'again'], $total->failures);
        self::assertSame(2, $total->messagesSent);
    }
}
