<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Support;

use Yepr\Plugin\Workflow\Notificationext\Notification\EmailChannel;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;

/**
 * Records the emails; fails for the users told to.
 */
final class RecordingEmailChannel implements EmailChannel
{
    /** @var list<array{to: int, email: string, language: string, data: array<string, string>, unsafe: list<string>}> */
    public array $sent = [];

    /** @var list<int> */
    public array $failFor = [];

    public function send(Recipient $to, array $data, array $unsafeTags): void
    {
        if (\in_array($to->id, $this->failFor, true)) {
            throw new \RuntimeException('mail to ' . $to->id . ' failed');
        }

        $this->sent[] = ['to' => $to->id, 'email' => $to->email, 'language' => $to->language, 'data' => $data, 'unsafe' => $unsafeTags];
    }

    /**
     * @return  list<int>
     */
    public function receivers(): array
    {
        return array_column($this->sent, 'to');
    }
}
