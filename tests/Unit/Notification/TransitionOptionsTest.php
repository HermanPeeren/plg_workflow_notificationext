<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Unit\Notification;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Notificationext\Notification\Delivery;
use Yepr\Plugin\Workflow\Notificationext\Notification\TransitionOptions;

/**
 * The transition's options, as Joomla stores them, into settings.
 */
final class TransitionOptionsTest extends TestCase
{
    public function testMissingOptionsMeanNothingIsSent(): void
    {
        $options = TransitionOptions::fromArray([]);

        self::assertFalse($options->enabled);
        self::assertSame(Delivery::MessageOrEmail, $options->delivery);
        self::assertSame('', $options->text);
        self::assertSame([], $options->groups);
        self::assertSame([], $options->users);
        self::assertFalse($options->author);
        self::assertFalse($options->modifier);
        self::assertFalse($options->currentUser);
    }

    public function testStoredOptionsAreRead(): void
    {
        $options = TransitionOptions::fromArray([
            'notification_send_mail'         => '1',
            'notification_delivery'          => 'both',
            'notification_text'              => "  Please check\n",
            'notification_groups'            => ['4', '7'],
            'notification_receivers'         => ['42', '43'],
            'notification_send_author'       => '1',
            'notification_send_modified'     => 1,
            'notification_send_current_user' => true,
        ]);

        self::assertTrue($options->enabled);
        self::assertSame(Delivery::Both, $options->delivery);
        self::assertSame('Please check', $options->text);
        self::assertSame([4, 7], $options->groups);
        self::assertSame([42, 43], $options->users);
        self::assertTrue($options->author);
        self::assertTrue($options->modifier);
        self::assertTrue($options->currentUser);
    }

    /**
     * @return  iterable<string, array{mixed, bool}>
     */
    public static function flags(): iterable
    {
        yield 'string 1' => ['1', true];
        yield 'string 0' => ['0', false];
        yield 'int 1' => [1, true];
        yield 'int 0' => [0, false];
        yield 'true' => [true, true];
        yield 'false' => [false, false];
        yield 'empty' => ['', false];
        yield 'null' => [null, false];
        yield 'an array' => [['1'], false];
        yield 'nonsense' => ['maybe', false];
    }

    #[DataProvider('flags')]
    public function testFlags(mixed $value, bool $expected): void
    {
        self::assertSame($expected, TransitionOptions::fromArray(['notification_send_mail' => $value])->enabled);
    }

    /**
     * @return  iterable<string, array{mixed, list<int>}>
     */
    public static function idLists(): iterable
    {
        yield 'nothing' => [null, []];
        yield 'empty string' => ['', []];
        yield 'one ID' => ['5', [5]];
        yield 'one int' => [5, [5]];
        yield 'a list' => [['3', '1', '2'], [3, 1, 2]];
        yield 'duplicates once' => [['3', 3, '3'], [3]];
        yield 'zero and negative dropped' => [['0', '-4', 2], [2]];
        yield 'not a number dropped' => [['abc', '1 OR 1=1', '2.5', '9'], [9]];
        yield 'core default of the group field' => ['0', []];
    }

    /**
     * @param  list<int>  $expected
     */
    #[DataProvider('idLists')]
    public function testIdLists(mixed $value, array $expected): void
    {
        self::assertSame($expected, TransitionOptions::ids($value));
    }

    public function testTextMustBeText(): void
    {
        self::assertSame('', TransitionOptions::fromArray(['notification_text' => ['a']])->text);
    }

    /**
     * @return  iterable<string, array{mixed, Delivery}>
     */
    public static function deliveries(): iterable
    {
        yield 'message' => ['message', Delivery::Message];
        yield 'email' => ['email', Delivery::Email];
        yield 'both' => ['both', Delivery::Both];
        yield 'message, else email' => ['message_or_email', Delivery::MessageOrEmail];
        yield 'upper case' => ['EMAIL', Delivery::Email];
        yield 'missing: private message, else email' => [null, Delivery::MessageOrEmail];
        yield 'unknown' => ['pigeon', Delivery::MessageOrEmail];
        yield 'not a string' => [['message'], Delivery::MessageOrEmail];
    }

    #[DataProvider('deliveries')]
    public function testDelivery(mixed $value, Delivery $expected): void
    {
        self::assertSame($expected, TransitionOptions::fromArray(['notification_delivery' => $value])->delivery);
    }

    public function testWhatEachDeliverySends(): void
    {
        self::assertTrue(Delivery::Message->sendsMessage());
        self::assertFalse(Delivery::Message->sendsEmail());
        self::assertFalse(Delivery::Email->sendsMessage());
        self::assertTrue(Delivery::Email->sendsEmail());
        self::assertTrue(Delivery::Both->sendsMessage());
        self::assertTrue(Delivery::Both->sendsEmail());
        self::assertTrue(Delivery::MessageOrEmail->sendsMessage());
        self::assertTrue(Delivery::MessageOrEmail->sendsEmail());
        self::assertTrue(Delivery::MessageOrEmail->emailsOnlyWithoutMessage());
        self::assertFalse(Delivery::Both->emailsOnlyWithoutMessage());
    }

    /**
     * @return  iterable<string, array{array<string, mixed>, bool}>
     */
    public static function receivers(): iterable
    {
        yield 'nobody' => [[], false];
        yield 'only the Super Users fallback' => [['notification_fallback_super_users' => '1'], false];
        yield 'a group' => [['notification_groups' => ['4']], true];
        yield 'a user' => [['notification_receivers' => ['42']], true];
        yield 'the author' => [['notification_send_author' => '1'], true];
        yield 'the last modifier' => [['notification_send_modified' => '1'], true];
        yield 'the current user' => [['notification_send_current_user' => '1'], true];
        yield 'an invalid group' => [['notification_groups' => ['0', 'x']], false];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    #[DataProvider('receivers')]
    public function testHasReceivers(array $options, bool $expected): void
    {
        self::assertSame($expected, TransitionOptions::fromArray($options + ['notification_send_mail' => '1'])->hasReceivers());
    }

    public function testTheSuperUsersFallbackIsOnUnlessSwitchedOff(): void
    {
        self::assertTrue(TransitionOptions::fromArray(['notification_send_mail' => '1'])->superUsers);
        self::assertTrue(TransitionOptions::fromArray(['notification_fallback_super_users' => '1'])->superUsers);
        self::assertFalse(TransitionOptions::fromArray(['notification_fallback_super_users' => '0'])->superUsers);
    }
}
