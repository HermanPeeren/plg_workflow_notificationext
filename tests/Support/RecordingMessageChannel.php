<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Support;

use Yepr\Plugin\Workflow\Notificationext\Notification\MessageChannel;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;

/**
 * Records the private messages; fails for the users told to.
 */
final class RecordingMessageChannel implements MessageChannel
{
    /** @var list<array{to: int, from: int, language: string, subject: string, body: string}> */
    public array $sent = [];

    /** @var list<int> */
    public array $failFor = [];

    public function send(Recipient $to, int $fromId, string $subject, string $body): void
    {
        if (\in_array($to->id, $this->failFor, true)) {
            throw new \RuntimeException('message to ' . $to->id . ' failed');
        }

        $this->sent[] = ['to' => $to->id, 'from' => $fromId, 'language' => $to->language, 'subject' => $subject, 'body' => $body];
    }

    /**
     * @return  list<int>
     */
    public function receivers(): array
    {
        return array_column($this->sent, 'to');
    }
}
