<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Support;

use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;
use Yepr\Plugin\Workflow\Notificationext\Notification\UserDirectory;

/**
 * Users and groups in memory.
 */
final class FakeUserDirectory implements UserDirectory
{
    /** @var array<int, Recipient> */
    private array $users = [];

    /** @var array<int, list<int>> group ID => user IDs */
    private array $groups = [];

    /** @var list<list<int>> */
    public array $groupQueries = [];

    /** @var list<int> */
    public array $superUsers = [];

    public function add(Recipient $user, int ...$groups): self
    {
        $this->users[$user->id] = $user;

        foreach ($groups as $group) {
            $this->groups[$group][] = $user->id;
        }

        return $this;
    }

    public function membersOfGroups(array $groups): array
    {
        $this->groupQueries[] = $groups;

        $members = [];

        foreach ($groups as $group) {
            foreach ($this->groups[$group] ?? [] as $id) {
                if (!$this->users[$id]->blocked) {
                    $members[$id] = $id;
                }
            }
        }

        ksort($members);

        return array_values($members);
    }

    public function recipients(array $ids): array
    {
        $recipients = [];

        foreach ($ids as $id) {
            if (isset($this->users[$id])) {
                $recipients[] = $this->users[$id];
            }
        }

        return $recipients;
    }

    public function superUsers(): array
    {
        return $this->superUsers;
    }

    /**
     * A user who can receive everything, unless told otherwise. Without access to the
     * administrator by default only when they may not read private messages.
     */
    public static function user(
        int $id,
        string $language = 'en-GB',
        string $email = 'auto',
        bool $blocked = false,
        bool $mayReceiveMessages = true,
        bool $inboxLocked = false,
        ?bool $backendAccess = null
    ): Recipient {
        return new Recipient(
            $id,
            'User ' . $id,
            $email === 'auto' ? 'user' . $id . '@example.invalid' : $email,
            $blocked,
            $mayReceiveMessages,
            $inboxLocked,
            $language,
            // Who may read private messages may log in to the administrator.
            $backendAccess ?? $mayReceiveMessages
        );
    }
}
