<?php

declare(strict_types=1);

namespace OCA\Pastes\Service;

use OCA\Pastes\Db\Share;
use OCP\IGroupManager;
use OCP\IUserManager;

/** Finds Nextcloud users and groups to share with. */
class DirectoryService {
	private const LIMIT = 10;

	public function __construct(
		private IUserManager $users,
		private IGroupManager $groups,
	) {
	}

	/** @return list<array{type:string, with:string, displayName:string}> */
	public function search(string $q): array {
		$out = [];
		foreach ($this->groups->search($q, self::LIMIT) as $g) {
			$out[] = ['type' => Share::GROUP, 'with' => $g->getGID(), 'displayName' => $g->getDisplayName()];
		}
		foreach ($this->users->searchDisplayName($q, self::LIMIT) as $u) {
			$out[] = ['type' => Share::USER, 'with' => $u->getUID(), 'displayName' => $u->getDisplayName()];
		}
		return $out;
	}

	/** The user's or group's display name, or null if it doesn't exist. */
	public function displayName(string $type, string $with): ?string {
		return match ($type) {
			Share::USER => $this->users->get($with)?->getDisplayName(),
			Share::GROUP => $this->groups->get($with)?->getDisplayName(),
			default => null,
		};
	}

	public function isInGroup(string $uid, string $gid): bool {
		return $this->groups->isInGroup($uid, $gid);
	}

	/** @return list<string> */
	public function groupIds(string $uid): array {
		$u = $this->users->get($uid);
		return $u === null ? [] : array_values($this->groups->getUserGroupIds($u));
	}
}
