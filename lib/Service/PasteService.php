<?php

declare(strict_types=1);

namespace OCA\Pastes\Service;

use OCA\Pastes\Db\Paste;
use OCA\Pastes\Db\PasteMapper;
use OCA\Pastes\Db\Share;
use OCA\Pastes\Db\ShareMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;

class PasteService {
	public const MAX_BYTES = 1024 * 1024;
	public const MAX_SHARES = 100;
	public const EXPIRY = ['1h' => 3600, '1d' => 86400, '1w' => 7 * 86400, '1m' => 30 * 86400, 'never' => null];

	// What a visitor still has to do before the content is handed out.
	public const OPEN = 'open';
	public const CONFIRM = 'confirm';   // burn after reading: explicit reveal
	public const LOCKED = 'password';

	public function __construct(
		private PasteMapper $pastes,
		private ShareMapper $shares,
		private DirectoryService $directory,
		private IHasher $hasher,
		private ISecureRandom $random,
		private ITimeFactory $time,
	) {
	}

	// ---- reading by link ----

	/**
	 * The single access check for every way to read a paste.
	 * @return self::OPEN|self::CONFIRM|self::LOCKED
	 * @throws LoginRequired the visitor is signed out and might have access once signed in
	 * @throws NotFound
	 */
	public function authorize(Paste $p, ?string $uid): string {
		if ($uid !== null && $p->getOwner() === $uid) {
			return self::OPEN;
		}
		switch ($p->getVisibility()) {
			case Paste::PUBLIC:
				break;
			case Paste::PASSWORD:
				return self::LOCKED;
			case Paste::RESTRICTED:
				if ($uid === null) {
					throw new LoginRequired('Sign in to open this paste');
				}
				if (!$this->isSharedWith($p, $uid)) {
					throw new NotFound('Paste not found');
				}
				break;
			default:
				throw $uid === null ? new LoginRequired('Sign in to open this paste') : new NotFound('Paste not found');
		}
		return $p->getBurn() ? self::CONFIRM : self::OPEN;
	}

	public function getByToken(string $token): Paste {
		try {
			return $this->alive($this->pastes->findByToken($token));
		} catch (DoesNotExistException) {
			throw new NotFound('Paste not found');
		}
	}

	/** What a visitor sees on opening the link. No title or content until nothing more is needed. */
	public function peek(string $token, ?string $uid): array {
		$p = $this->getByToken($token);
		$state = $this->authorize($p, $uid);
		if ($state !== self::OPEN) {
			return ['state' => $state, 'burn' => (bool)$p->getBurn()];
		}
		return ['state' => self::OPEN, 'paste' => $this->read($p, $uid)];
	}

	/**
	 * Hands out the content after the visitor confirmed or typed the password. Burns the paste if it is set to.
	 * @throws Forbidden wrong password
	 */
	public function open(string $token, ?string $uid, #[\SensitiveParameter] string $password): array {
		$p = $this->getByToken($token);
		$state = $this->authorize($p, $uid);
		if ($state === self::LOCKED && !$this->hasher->verify($password, (string)$p->getPasswordHash())) {
			throw new Forbidden('Wrong password');
		}
		$out = $this->read($p, $uid);
		if ($state !== self::OPEN && $p->getBurn()) {
			if (!$this->pastes->claimBurn($p->getId())) {
				throw new NotFound('Paste not found');
			}
			$this->shares->deleteByPaste($p->getId());
			$out['burned'] = true;
		}
		return ['state' => self::OPEN, 'paste' => $out];
	}

	/** @throws Forbidden the paste needs a password or a confirmation first */
	public function raw(string $token, ?string $uid): string {
		$p = $this->getByToken($token);
		if ($this->authorize($p, $uid) !== self::OPEN) {
			throw new Forbidden('Open this paste in the browser');
		}
		return (string)$p->getContent();
	}

	// ---- the user's own pastes ----

	/** @return array{mine: list<array>, shared: list<array>} */
	public function listFor(string $uid): array {
		$mine = array_filter($this->pastes->findOwnedBy($uid), fn (Paste $p) => !$this->isExpired($p));
		$ids = $this->shares->pasteIdsFor($uid, $this->directory->groupIds($uid));
		$shared = array_filter($this->pastes->findIds($ids), fn (Paste $p) => !$this->isExpired($p)
			&& $p->getOwner() !== $uid && $p->getVisibility() === Paste::RESTRICTED);
		return [
			'mine' => array_map($this->meta(...), array_values($mine)),
			'shared' => array_map($this->meta(...), array_values($shared)),
		];
	}

	/** The paste with everything its owner can edit. */
	public function getOwned(int $id, string $uid): array {
		$p = $this->owned($id, $uid);
		$shares = [];
		foreach ($this->shares->findByPaste($id) as $s) {
			$shares[] = [
				'type' => $s->getShareType(),
				'with' => $s->getShareWith(),
				'displayName' => $this->directory->displayName($s->getShareType(), $s->getShareWith()) ?? $s->getShareWith(),
			];
		}
		return $this->meta($p) + ['content' => $p->getContent(), 'hasPassword' => $p->getPasswordHash() !== null, 'shares' => $shares];
	}

	/** @param list<array{type:string, with:string}> $shares */
	public function create(string $uid, string $title, string $content, string $language, string $visibility,
		#[\SensitiveParameter] string $password, array $shares, string $expires, bool $burn): array {
		$p = new Paste();
		$p->setOwner($uid);
		$p->setToken($this->random->generate(20, ISecureRandom::CHAR_ALPHANUMERIC));
		$p->setCreatedAt($this->time->getTime());
		return $this->save($p, $title, $content, $language, $visibility, $password, $shares, $expires, $burn);
	}

	/** An empty $password or $expires keeps the current one. */
	public function update(int $id, string $uid, string $title, string $content, string $language, string $visibility,
		#[\SensitiveParameter] string $password, array $shares, string $expires, bool $burn): array {
		return $this->save($this->owned($id, $uid), $title, $content, $language, $visibility, $password, $shares, $expires, $burn);
	}

	public function delete(int $id, string $uid): void {
		$p = $this->owned($id, $uid);
		$this->shares->deleteByPaste($id);
		$this->pastes->delete($p);
	}

	private function save(Paste $p, string $title, string $content, string $language, string $visibility,
		#[\SensitiveParameter] string $password, array $shares, string $expires, bool $burn): array {
		$isNew = $p->getId() === null;
		$title = trim($title);
		if (mb_strlen($title) > 255) {
			throw new BadRequest('The title is too long');
		}
		if (trim($content) === '') {
			throw new BadRequest('The paste is empty');
		}
		if (strlen($content) > self::MAX_BYTES) {
			throw new BadRequest('The paste is larger than 1 MB');
		}
		if (str_contains($title . $content, "\0") || !mb_check_encoding($title . $content, 'UTF-8')) {
			throw new BadRequest('Only text can be pasted');
		}
		if (!preg_match('/^[a-z0-9+#_-]{0,32}$/D', $language)) {
			throw new BadRequest('Unknown language');
		}
		if (!in_array($visibility, Paste::VISIBILITIES, true)) {
			throw new BadRequest('Unknown visibility');
		}
		if ($expires === '' && $isNew) {
			$expires = 'never';
		}
		if ($expires !== '' && !array_key_exists($expires, self::EXPIRY)) {
			throw new BadRequest('Unknown expiration');
		}

		$hash = null;
		if ($visibility === Paste::PASSWORD) {
			if (strlen($password) > 256) {
				throw new BadRequest('The password is too long');
			}
			$hash = $password !== '' ? $this->hasher->hash($password) : $p->getPasswordHash();
			if ($hash === null) {
				throw new BadRequest('Enter a password');
			}
		}
		$targets = $visibility === Paste::RESTRICTED ? $this->targets($p, $shares) : [];

		$p->setTitle($title);
		$p->setContent($content);
		$p->setLanguage($language);
		$p->setPasswordHash($hash);
		$p->setBurn($burn && $visibility !== Paste::PRIVATE ? 1 : 0);
		$p->setUpdatedAt($this->time->getTime());
		if ($expires !== '') {
			$ttl = self::EXPIRY[$expires];
			$p->setExpiresAt($ttl === null ? null : $this->time->getTime() + $ttl);
		}
		$p->setVisibility($visibility);
		if ($isNew) {
			$p = $this->pastes->insert($p);
		} else {
			$this->shares->deleteByPaste($p->getId());
			$this->pastes->update($p);
		}
		foreach ($targets as [$type, $with]) {
			$s = new Share();
			$s->setPasteId($p->getId());
			$s->setShareType($type);
			$s->setShareWith($with);
			$this->shares->insert($s);
		}
		return $this->getOwned($p->getId(), $p->getOwner());
	}

	/** @return list<array{string, string}> validated, without duplicates or the owner */
	private function targets(Paste $p, array $shares): array {
		$out = [];
		foreach ($shares as $s) {
			$type = is_array($s) ? ($s['type'] ?? null) : null;
			$with = is_array($s) ? ($s['with'] ?? null) : null;
			if (!is_string($type) || !is_string($with) || $this->directory->displayName($type, $with) === null) {
				throw new BadRequest('Unknown user or group');
			}
			if ($type !== Share::USER || $with !== $p->getOwner()) {
				$out["$type:$with"] = [$type, $with];
			}
		}
		if ($out === []) {
			throw new BadRequest('Pick at least one user or group');
		}
		if (count($out) > self::MAX_SHARES) {
			throw new BadRequest('Too many users or groups');
		}
		return array_values($out);
	}

	private function owned(int $id, string $uid): Paste {
		try {
			$p = $this->alive($this->pastes->find($id));
		} catch (DoesNotExistException) {
			throw new NotFound('Paste not found');
		}
		if ($p->getOwner() !== $uid) {
			throw new NotFound('Paste not found');
		}
		return $p;
	}

	private function isSharedWith(Paste $p, string $uid): bool {
		foreach ($this->shares->findByPaste($p->getId()) as $s) {
			if ($s->getShareType() === Share::USER
				? $s->getShareWith() === $uid
				: $this->directory->isInGroup($uid, $s->getShareWith())) {
				return true;
			}
		}
		return false;
	}

	private function isExpired(Paste $p): bool {
		return $p->getExpiresAt() !== null && $p->getExpiresAt() <= $this->time->getTime();
	}

	private function alive(Paste $p): Paste {
		if ($this->isExpired($p)) {
			throw new NotFound('Paste not found');
		}
		return $p;
	}

	/** For readers. The author's name is only shown to signed-in users. */
	private function read(Paste $p, ?string $uid): array {
		return [
			'title' => $p->getTitle() ?? '',
			'content' => $p->getContent() ?? '',
			'language' => $p->getLanguage() ?? '',
			'createdAt' => $p->getCreatedAt(),
			'updatedAt' => $p->getUpdatedAt(),
			'expiresAt' => $p->getExpiresAt(),
			'burn' => (bool)$p->getBurn(),
			// Whether /raw/<token> works for this reader's audience, or the browser has to build it.
			'rawLink' => !$p->getBurn() && $p->getVisibility() !== Paste::PASSWORD,
			'ownerName' => $uid === null ? null : ($this->directory->displayName(Share::USER, $p->getOwner()) ?? $p->getOwner()),
			'ownedId' => $uid === $p->getOwner() ? $p->getId() : null,
			'visibility' => $uid === $p->getOwner() ? $p->getVisibility() : null,
		];
	}

	private function meta(Paste $p): array {
		return [
			'id' => $p->getId(),
			'token' => $p->getToken(),
			'title' => $p->getTitle() ?? '',
			'language' => $p->getLanguage() ?? '',
			'visibility' => $p->getVisibility(),
			'burn' => (bool)$p->getBurn(),
			'createdAt' => $p->getCreatedAt(),
			'updatedAt' => $p->getUpdatedAt(),
			'expiresAt' => $p->getExpiresAt(),
			'ownerName' => $this->directory->displayName(Share::USER, $p->getOwner()) ?? $p->getOwner(),
		];
	}
}
