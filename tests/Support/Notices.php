<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Support;

use Yepr\Plugin\Workflow\Notificationext\Notification\Notice;
use Yepr\Plugin\Workflow\Notificationext\Notification\TransitionOptions;

/**
 * Notices and options for the tests.
 *
 * The cast: user 1 performs the transition, user 10 wrote the item, user 11 modified it last.
 */
final class Notices
{
    public const ACTOR    = 1;
    public const AUTHOR   = 10;
    public const MODIFIER = 11;

    public static function notice(
        int $actor = self::ACTOR,
        int $author = self::AUTHOR,
        int $modifier = self::MODIFIER,
        string $title = 'An article',
        string $actorName = 'Ann Actor',
        string $siteUrl = '',
        string $siteEditUrl = ''
    ): Notice {
        return new Notice(
            7,
            $title,
            $author,
            $modifier,
            'Publish',
            'COM_WORKFLOW_BASIC_STAGE',
            $actor,
            $actorName,
            'Test site',
            'http://localhost/site/',
            'http://localhost/site/administrator/index.php?option=com_content&task=article.edit&id=7',
            $siteUrl,
            $siteEditUrl
        );
    }

    /**
     * Options with everything off except "send" (as a private message); switch on what a
     * test needs.
     *
     * @param  array<string, mixed>  $options
     */
    public static function options(array $options = []): TransitionOptions
    {
        return TransitionOptions::fromArray($options + [
            'notification_send_mail'         => '1',
            'notification_delivery'          => 'message',
            'notification_send_author'       => '0',
            'notification_send_modified'     => '0',
            'notification_send_current_user' => '0',
        ]);
    }
}
