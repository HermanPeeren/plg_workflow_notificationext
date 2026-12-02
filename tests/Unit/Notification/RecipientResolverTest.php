<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Unit\Notification;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Notificationext\Notification\Delivery;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;
use Yepr\Plugin\Workflow\Notificationext\Notification\RecipientResolver;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\FakeUserDirectory;
use Yepr\Plugin\Workflow\Notificationext\Tests\Support\Notices;

/**
 * Who is notified, for each combination of options; and how.
 */
final class RecipientResolverTest extends TestCase
{
    private const ACTOR    = Notices::ACTOR;
    private const AUTHOR   = Notices::AUTHOR;
    private const MODIFIER = Notices::MODIFIER;

    public function testNothingChosenNobodyNotified(): void
    {
        self::assertSame([], RecipientResolver::candidates(Notices::options(), Notices::notice(), []));
    }

    public function testSingleUsers(): void
    {
        $options = Notices::options(['notification_receivers' => ['20', '21']]);

        self::assertSame([20, 21], RecipientResolver::candidates($options, Notices::notice(), []));
    }

    public function testGroupMembers(): void
    {
        self::assertSame([30, 31], RecipientResolver::candidates(Notices::options(), Notices::notice(), [30, 31]));
    }

    public function testAUserInTheListAndInAGroupIsNotifiedOnce(): void
    {
        $options = Notices::options(['notification_receivers' => ['20', '30']]);

        self::assertSame([20, 30, 31], RecipientResolver::candidates($options, Notices::notice(), [30, 31]));
    }

    public function testTheAuthor(): void
    {
        $options = Notices::options(['notification_send_author' => '1']);

        self::assertSame([self::AUTHOR], RecipientResolver::candidates($options, Notices::notice(), []));
    }

    public function testTheLastModifier(): void
    {
        $options = Notices::options(['notification_send_modified' => '1']);

        self::assertSame([self::MODIFIER], RecipientResolver::candidates($options, Notices::notice(), []));
    }

    public function testAuthorWhoIsAlsoTheLastModifierIsNotifiedOnce(): void
    {
        $options = Notices::options(['notification_send_author' => '1', 'notification_send_modified' => '1']);
        $notice  = Notices::notice(author: 10, modifier: 10);

        self::assertSame([10], RecipientResolver::candidates($options, $notice, []));
    }

    public function testAnItemNeverModifiedHasNoModifierToNotify(): void
    {
        $options = Notices::options(['notification_send_modified' => '1']);

        self::assertSame([], RecipientResolver::candidates($options, Notices::notice(modifier: 0), []));
    }

    public function testAnItemWithoutKnownAuthorHasNoAuthorToNotify(): void
    {
        $options = Notices::options(['notification_send_author' => '1']);

        self::assertSame([], RecipientResolver::candidates($options, Notices::notice(author: 0), []));
    }

    public function testTheCurrentUser(): void
    {
        $options = Notices::options(['notification_send_current_user' => '1']);

        self::assertSame([self::ACTOR], RecipientResolver::candidates($options, Notices::notice(), []));
    }

    public function testWithoutCurrentUserTheActorIsLeftOutOfTheGroups(): void
    {
        self::assertSame([30], RecipientResolver::candidates(Notices::options(), Notices::notice(), [self::ACTOR, 30]));
    }

    public function testWithoutCurrentUserTheActorIsLeftOutOfTheSingleUsers(): void
    {
        $options = Notices::options(['notification_receivers' => [(string) self::ACTOR, '20']]);

        self::assertSame([20], RecipientResolver::candidates($options, Notices::notice(), []));
    }

    /**
     * Core's plugin, and the plugin this one replaces, left the actor out of the groups
     * but still notified them as author or modifier. Now "No" means no.
     */
    public function testWithoutCurrentUserTheActorIsLeftOutAsAuthorAndAsModifier(): void
    {
        $options = Notices::options(['notification_send_author' => '1', 'notification_send_modified' => '1']);
        $notice  = Notices::notice(author: self::ACTOR, modifier: self::ACTOR);

        self::assertSame([], RecipientResolver::candidates($options, $notice, []));
    }

    public function testWithCurrentUserTheActorWhoIsAlsoAuthorAndInAGroupIsNotifiedOnce(): void
    {
        $options = Notices::options([
            'notification_send_author'       => '1',
            'notification_send_current_user' => '1',
        ]);

        self::assertSame(
            [self::ACTOR, 30],
            RecipientResolver::candidates($options, Notices::notice(author: self::ACTOR), [self::ACTOR, 30])
        );
    }

    public function testWithoutAUserNobodyIsTheCurrentUser(): void
    {
        $options = Notices::options(['notification_send_current_user' => '1', 'notification_send_author' => '1']);

        // From the command line: no user performed the transition.
        self::assertSame([self::AUTHOR], RecipientResolver::candidates($options, Notices::notice(actor: 0), []));
    }

    public function testOrderUsersGroupsAuthorModifierCurrentUser(): void
    {
        $options = Notices::options([
            'notification_receivers'         => ['20'],
            'notification_send_author'       => '1',
            'notification_send_modified'     => '1',
            'notification_send_current_user' => '1',
        ]);

        self::assertSame(
            [20, 30, self::AUTHOR, self::MODIFIER, self::ACTOR],
            RecipientResolver::candidates($options, Notices::notice(), [30])
        );
    }

    /**
     * @return  iterable<string, array{bool, bool, bool}>
     */
    public static function combinations(): iterable
    {
        foreach ([false, true] as $author) {
            foreach ([false, true] as $modifier) {
                foreach ([false, true] as $current) {
                    $name = \sprintf(
                        'author %s, modifier %s, current user %s',
                        $author ? 'yes' : 'no',
                        $modifier ? 'yes' : 'no',
                        $current ? 'yes' : 'no'
                    );

                    yield $name => [$author, $modifier, $current];
                }
            }
        }
    }

    /**
     * Every combination of the three switches, with a single user and a group that
     * holds the actor and the author too.
     */
    #[DataProvider('combinations')]
    public function testEveryCombination(bool $author, bool $modifier, bool $current): void
    {
        $options = Notices::options([
            'notification_receivers'         => ['20'],
            'notification_send_author'       => $author ? '1' : '0',
            'notification_send_modified'     => $modifier ? '1' : '0',
            'notification_send_current_user' => $current ? '1' : '0',
        ]);

        $expected = [20, 30, self::AUTHOR];

        if ($modifier) {
            $expected[] = self::MODIFIER;
        }

        if ($current) {
            $expected[] = self::ACTOR;
        }

        $actual = RecipientResolver::candidates($options, Notices::notice(), [30, self::ACTOR, self::AUTHOR]);

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    public function testPrivateMessagesOnlyToThoseWhoCanReadThem(): void
    {
        $recipients = [
            FakeUserDirectory::user(20),
            FakeUserDirectory::user(21, blocked: true),
            FakeUserDirectory::user(22, mayReceiveMessages: false),
            FakeUserDirectory::user(23, inboxLocked: true),
            FakeUserDirectory::user(24, email: ''),
        ];

        $plan = RecipientResolver::plan($recipients, Delivery::Message);

        self::assertSame([20, 24], self::ids($plan->messages));
        self::assertSame([], $plan->emails);
    }

    public function testEmailsOnlyToActiveUsersWithAnAddress(): void
    {
        $recipients = [
            FakeUserDirectory::user(20),
            FakeUserDirectory::user(21, blocked: true),
            FakeUserDirectory::user(22, mayReceiveMessages: false),
            FakeUserDirectory::user(23, inboxLocked: true),
            FakeUserDirectory::user(24, email: ''),
        ];

        $plan = RecipientResolver::plan($recipients, Delivery::Email);

        self::assertSame([], $plan->messages);
        // A locked inbox and no access to private messages do not matter for an email.
        self::assertSame([20, 22, 23], self::ids($plan->emails));
    }

    public function testBothGivesEachUserWhatTheyCanReceive(): void
    {
        $recipients = [
            FakeUserDirectory::user(20),
            FakeUserDirectory::user(22, mayReceiveMessages: false),
            FakeUserDirectory::user(24, email: ''),
            FakeUserDirectory::user(25, email: '', inboxLocked: true),
        ];

        $plan = RecipientResolver::plan($recipients, Delivery::Both);

        self::assertSame([20, 24], self::ids($plan->messages));
        self::assertSame([20, 22], self::ids($plan->emails));
        self::assertSame([20, 24, 22], self::ids($plan->recipients()));
        self::assertFalse($plan->isEmpty());
    }

    public function testMessageOrEmailSendsAnEmailToWhoCannotGetAMessage(): void
    {
        $recipients = [
            FakeUserDirectory::user(20),
            FakeUserDirectory::user(22, mayReceiveMessages: false),
            FakeUserDirectory::user(23, inboxLocked: true),
            FakeUserDirectory::user(24, email: ''),
            FakeUserDirectory::user(25, mayReceiveMessages: false, email: ''),
            FakeUserDirectory::user(26, blocked: true),
        ];

        $plan = RecipientResolver::plan($recipients, Delivery::MessageOrEmail);

        self::assertSame([20, 24], self::ids($plan->messages));
        self::assertSame([22, 23], self::ids($plan->emails));
    }

    public function testNobodyWhoCanReceiveAnythingIsAnEmptyPlan(): void
    {
        $plan = RecipientResolver::plan([FakeUserDirectory::user(25, email: '', inboxLocked: true)], Delivery::Both);

        self::assertTrue($plan->isEmpty());
        self::assertSame([], $plan->recipients());
    }

    public function testARecipientTwiceInTheListGetsOneOfEach(): void
    {
        $user = FakeUserDirectory::user(20);
        $plan = RecipientResolver::plan([$user, $user], Delivery::Both);

        self::assertSame([20], self::ids($plan->messages));
        self::assertSame([20], self::ids($plan->emails));
    }

    /**
     * @param   list<Recipient>  $recipients
     *
     * @return  list<int>
     */
    private static function ids(array $recipients): array
    {
        return array_map(static fn (Recipient $recipient): int => $recipient->id, $recipients);
    }
}
