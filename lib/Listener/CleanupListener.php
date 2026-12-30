<?php

declare(strict_types=1);

namespace OCA\Pastes\Listener;

use OCA\Pastes\Db\PasteMapper;
use OCA\Pastes\Db\Share;
use OCA\Pastes\Db\ShareMapper;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * Drops a deleted user's pastes, and shares with deleted users or groups, so that a
 * later account or group with the same id doesn't inherit access.
 * @template-implements IEventListener<Event>
 */
class CleanupListener implements IEventListener {
	public function __construct(
		private PasteMapper $pastes,
		private ShareMapper $shares,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$uid = $event->getUser()->getUID();
			foreach ($this->pastes->findOwnedBy($uid) as $p) {
				$this->shares->deleteByPaste($p->getId());
				$this->pastes->delete($p);
			}
			$this->shares->deleteByTarget(Share::USER, $uid);
		} elseif ($event instanceof GroupDeletedEvent) {
			$this->shares->deleteByTarget(Share::GROUP, $event->getGroup()->getGID());
		}
	}
}
