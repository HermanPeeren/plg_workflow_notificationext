<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Notificationext\Tests\Support;

use Yepr\Plugin\Workflow\Notificationext\Notification\ItemAccess;
use Yepr\Plugin\Workflow\Notificationext\Notification\Recipient;

/**
 * Permissions set by the test. Everybody has the view level Public (1), unless told otherwise.
 */
final class FakeItemAccess implements ItemAccess
{
    /**
     * What was asked: method, user ID and the component, level or asset.
     *
     * @var  list<array{string, int, string|int}>
     */
    public array $asked = [];

    /**
     * @param  list<int>              $managers    May log in to the administrator and manage the component
     * @param  array<int, list<int>>  $viewLevels  Per user ID; others have [1]
     * @param  list<int>              $editors     core.edit
     * @param  list<int>              $ownEditors  core.edit.own
     */
    public function __construct(
        private readonly array $managers = [],
        private readonly array $viewLevels = [],
        private readonly array $editors = [],
        private readonly array $ownEditors = []
    ) {
    }

    public function mayManage(Recipient $receiver, string $component): bool
    {
        $this->asked[] = ['manage', $receiver->id, $component];

        return $component !== '' && \in_array($receiver->id, $this->managers, true);
    }

    public function mayView(Recipient $receiver, int $accessLevel): bool
    {
        $this->asked[] = ['view', $receiver->id, $accessLevel];

        return \in_array($accessLevel, $this->viewLevels[$receiver->id] ?? [1], true);
    }

    public function mayEdit(Recipient $receiver, string $asset, int $authorId): bool
    {
        $this->asked[] = ['edit', $receiver->id, $asset];

        return \in_array($receiver->id, $this->editors, true)
            || ($authorId === $receiver->id && \in_array($receiver->id, $this->ownEditors, true));
    }
}
