<?php

declare(strict_types=1);

namespace OCA\Pastes\Tests\Unit;

use OCA\Pastes\Db\Paste;
use OCA\Pastes\Db\PasteMapper;
use OCA\Pastes\Db\Share;
use OCA\Pastes\Db\ShareMapper;
use OCA\Pastes\Service\BadRequest;
use OCA\Pastes\Service\DirectoryService;
use OCA\Pastes\Service\Forbidden;
use OCA\Pastes\Service\LoginRequired;
use OCA\Pastes\Service\NotFound;
use OCA\Pastes\Service\PasteService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MemPastes extends PasteMapper {
	/** @var array<int, Paste> */
	public array $rows = [];
	public function __construct() {
	}
	public function insert(Entity $e): Entity {
		$e->setId(count($this->rows) + 1);
		return $this->rows[$e->getId()] = $e;
	}
	public function update(Entity $e): Entity {
		return $this->rows[$e->getId()] = $e;
	}
	public function delete(Entity $e): Entity {
		unset($this->rows[$e->getId()]);
		return $e;
	}
	public function find(int $id): Paste {
		return $this->rows[$id] ?? throw new DoesNotExistException('');
	}
	public function findByToken(string $token): Paste {
		foreach ($this->rows as $p) {
			if ($p->getToken() === $token) {
				return $p;
			}
		}
		throw new DoesNotExistException('');
	}
	public function findOwnedBy(string $uid): array {
		return array_values(array_filter($this->rows, fn ($p) => $p->getOwner() === $uid));
	}
	public function findIds(array $ids): array {
		return array_values(array_intersect_key($this->rows, array_flip($ids)));
	}
	public function claimBurn(int $id): bool {
		$hit = isset($this->rows[$id]) && $this->rows[$id]->getBurn() === 1;
		unset($this->rows[$id]);
		return $hit;
	}
}

final class MemShares extends ShareMapper {
	/** @var list<Share> */
	public array $rows = [];
	public function __construct() {
	}
	public function insert(Entity $e): Entity {
		return $this->rows[] = $e;
	}
	public function findByPaste(int $pasteId): array {
		return array_values(array_filter($this->rows, fn ($s) => $s->getPasteId() === $pasteId));
	}
	public function deleteByPaste(int $pasteId): void {
		$this->rows = array_values(array_filter($this->rows, fn ($s) => $s->getPasteId() !== $pasteId));
	}
	public function pasteIdsFor(string $uid, array $groupIds): array {
		return array_map(fn ($s) => $s->getPasteId(), array_values(array_filter($this->rows, fn ($s) => $s->getShareType() === 'user'
			? $s->getShareWith() === $uid : in_array($s->getShareWith(), $groupIds, true))));
	}
}

final class MemDirectory extends DirectoryService {
	private const USERS = ['alice', 'bob', 'carol', 'dave'];
	private const GROUPS = ['team' => ['carol']];
	public function __construct() {
	}
	public function displayName(string $type, string $with): ?string {
		return match ($type) {
			'user' => in_array($with, self::USERS, true) ? ucfirst($with) : null,
			'group' => isset(self::GROUPS[$with]) ? ucfirst($with) : null,
			default => null,
		};
	}
	public function isInGroup(string $uid, string $gid): bool {
		return in_array($uid, self::GROUPS[$gid] ?? [], true);
	}
	public function groupIds(string $uid): array {
		return array_keys(array_filter(self::GROUPS, fn ($m) => in_array($uid, $m, true)));
	}
}

final class PasteServiceTest extends TestCase {
	private MemPastes $pastes;
	private MemShares $shares;
	private PasteService $service;
	private int $now = 1_800_000_000;

	protected function setUp(): void {
		$this->pastes = new MemPastes();
		$this->shares = new MemShares();
		$hasher = $this->createStub(IHasher::class);
		$hasher->method('hash')->willReturnCallback(fn ($m) => "h:$m");
		$hasher->method('verify')->willReturnCallback(fn ($m, $h) => "h:$m" === $h);
		$random = $this->createStub(ISecureRandom::class);
		$n = 0;
		$random->method('generate')->willReturnCallback(function () use (&$n) {
			return 'tok' . ++$n;
		});
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);
		$this->service = new PasteService($this->pastes, $this->shares, new MemDirectory(), $hasher, $random, $time);
	}

	/** alice's paste; restricted ones are shared with bob and the group "team" (carol). dave has no share. */
	private function paste(string $visibility, bool $burn = false, string $expires = 'never', string $password = 'pw'): array {
		return $this->service->create('alice', 'Secret title', 'SECRET', '', $visibility, $password,
			[['type' => 'user', 'with' => 'bob'], ['type' => 'group', 'with' => 'team']], $expires, $burn);
	}

	public static function matrix(): array {
		$L = LoginRequired::class;
		$N = NotFound::class;
		$rows = [
			'private' => ['alice' => 'open', 'bob' => $N, 'carol' => $N, 'dave' => $N, '' => $L],
			'restricted' => ['alice' => 'open', 'bob' => 'open', 'carol' => 'open', 'dave' => $N, '' => $L],
			'password' => ['alice' => 'open', 'bob' => 'password', 'carol' => 'password', 'dave' => 'password', '' => 'password'],
			'public' => ['alice' => 'open', 'bob' => 'open', 'carol' => 'open', 'dave' => 'open', '' => 'open'],
		];
		$out = [];
		foreach ($rows as $vis => $who) {
			foreach ($who as $uid => $expected) {
				$out["$vis/" . ($uid ?: 'anonymous')] = [$vis, $uid ?: null, $expected];
			}
		}
		return $out;
	}

	#[DataProvider('matrix')]
	public function testAccess(string $visibility, ?string $uid, string $expected): void {
		$t = $this->paste($visibility)['token'];
		$got = [];
		foreach (['peek', 'raw', 'open'] as $how) {
			try {
				$r = $how === 'open' ? $this->service->open($t, $uid, 'nope') : $this->service->$how($t, $uid);
				$got[$how] = is_array($r) ? $r['state'] : 'open';
				$this->assertSame($got[$how] === 'open', str_contains(json_encode($r), 'SECRET'), "$how leaks or withholds content");
				if ($got[$how] !== 'open') {
					$this->assertStringNotContainsString('title', json_encode($r));
				}
			} catch (\Exception $e) {
				$got[$how] = $e::class;
			}
		}
		$locked = $expected === 'password';
		$this->assertSame(['peek' => $expected, 'raw' => $locked ? Forbidden::class : $expected, 'open' => $locked ? Forbidden::class : $expected], $got);
	}

	public function testPassword(): void {
		$p = $this->paste('password');
		$this->assertSame('SECRET', $this->service->open($p['token'], null, 'pw')['paste']['content']);
		$this->assertStringNotContainsString('h:pw', json_encode([$p, $this->service->listFor('alice'), $this->service->open($p['token'], null, 'pw')]));
	}

	public function testPasswordIsKeptOnEditAndClearedOnVisibilityChange(): void {
		$p = $this->paste('password');
		$edit = fn (string $vis) => $this->service->update($p['id'], 'alice', '', 'NEW', '', $vis, '', [], '', false);
		$edit('password');
		$this->assertSame('NEW', $this->service->open($p['token'], null, 'pw')['paste']['content']);
		$edit('private');
		$this->expectException(BadRequest::class);
		$edit('password');
	}

	public function testPasswordRequired(): void {
		$this->expectException(BadRequest::class);
		$this->paste('password', password: '');
	}

	public function testExpiry(): void {
		$p = $this->paste('public', expires: '1h');
		$this->now += 3599;
		$this->assertSame('open', $this->service->peek($p['token'], null)['state']);
		$this->now += 1;
		$this->assertSame([], $this->service->listFor('alice')['mine']);
		foreach ([fn () => $this->service->peek($p['token'], null), fn () => $this->service->raw($p['token'], 'alice'),
			fn () => $this->service->open($p['token'], null, ''), fn () => $this->service->getOwned($p['id'], 'alice')] as $fn) {
			try {
				$fn();
				$this->fail('expired paste still readable');
			} catch (NotFound) {
			}
		}
	}

	public function testEditKeepsExpiryUnlessChanged(): void {
		$p = $this->paste('public', expires: '1d');
		$this->now += 100;
		$edit = fn (string $x) => $this->service->update($p['id'], 'alice', '', 'x', '', 'public', '', [], $x, false)['expiresAt'];
		$this->assertSame($p['expiresAt'], $edit(''));
		$this->assertSame($this->now + 3600, $edit('1h'));
		$this->assertNull($edit('never'));
	}

	public static function burnable(): array {
		return [['public', null, ''], ['password', null, 'pw'], ['restricted', 'bob', '']];
	}

	#[DataProvider('burnable')]
	public function testBurn(string $visibility, ?string $reader, string $password): void {
		$t = $this->paste($visibility, burn: true)['token'];
		// The owner and link previews don't use it up, and previews learn nothing.
		$this->service->open($t, 'alice', '');
		$this->assertStringNotContainsString('ecret', json_encode($this->service->peek($t, $reader)));
		try {
			$this->service->raw($t, $reader);
			$this->fail('raw must not serve burn pastes');
		} catch (Forbidden) {
		}
		$r = $this->service->open($t, $reader, $password);
		$this->assertSame('SECRET', $r['paste']['content']);
		$this->assertTrue($r['paste']['burned']);
		$this->assertSame([], $this->shares->rows);
		$this->expectException(NotFound::class);
		$this->service->open($t, $reader, $password);
	}

	public function testWrongPasswordDoesNotBurn(): void {
		$t = $this->paste('password', burn: true)['token'];
		try {
			$this->service->open($t, null, 'nope');
			$this->fail();
		} catch (Forbidden) {
		}
		$this->assertSame('SECRET', $this->service->open($t, null, 'pw')['paste']['content']);
	}

	public function testLosingTheBurnRaceGivesNothing(): void {
		$t = $this->paste('public', burn: true)['token'];
		$stale = clone $this->pastes->findByToken($t);
		$this->service->open($t, null, '');
		$racer = $this->createStub(PasteMapper::class);
		$racer->method('findByToken')->willReturn($stale);
		$racer->method('claimBurn')->willReturn(false);
		(new \ReflectionProperty(PasteService::class, 'pastes'))->setValue($this->service, $racer);
		$this->expectException(NotFound::class);
		$this->service->open($t, null, '');
	}

	public function testListsAndTightening(): void {
		$p = $this->paste('restricted');
		$this->assertCount(1, $this->service->listFor('bob')['shared']);
		$this->assertCount(1, $this->service->listFor('carol')['shared']);
		$this->assertCount(0, $this->service->listFor('dave')['shared']);
		$this->assertCount(0, $this->service->listFor('alice')['shared']);
		$this->service->update($p['id'], 'alice', '', 'x', '', 'private', '', [], '', false);
		$this->assertCount(0, $this->service->listFor('bob')['shared']);
		$this->expectException(NotFound::class);
		$this->service->peek($p['token'], 'bob');
	}

	public function testOnlyTheOwnerManages(): void {
		$id = $this->paste('restricted')['id'];
		foreach ([fn () => $this->service->getOwned($id, 'bob'), fn () => $this->service->delete($id, 'bob'),
			fn () => $this->service->update($id, 'bob', '', 'x', '', 'public', '', [], '', false)] as $fn) {
			try {
				$fn();
				$this->fail('non-owner could manage the paste');
			} catch (NotFound) {
			}
		}
		$this->assertCount(1, $this->pastes->rows);
	}

	public function testAuthorOnlyShownToSignedInReaders(): void {
		$t = $this->paste('public')['token'];
		$this->assertStringNotContainsStringIgnoringCase('alice', json_encode($this->service->peek($t, null)));
		$this->assertSame('Alice', $this->service->peek($t, 'dave')['paste']['ownerName']);
	}

	public static function invalid(): array {
		$user = [['type' => 'user', 'with' => 'bob']];
		return [
			'empty' => ['  ', '', 'public', $user, ''],
			'too big' => [str_repeat('x', 1024 * 1024 + 1), '', 'public', $user, ''],
			'binary' => ["a\0b", '', 'public', $user, ''],
			'language' => ['x', '"><script>', 'public', $user, ''],
			'visibility' => ['x', '', 'everyone', $user, ''],
			'expires' => ['x', '', 'public', $user, '9y'],
			'no shares' => ['x', '', 'restricted', [], ''],
			'only self' => ['x', '', 'restricted', [['type' => 'user', 'with' => 'alice']], ''],
			'unknown group' => ['x', '', 'restricted', [['type' => 'group', 'with' => 'ghosts']], ''],
			'malformed share' => ['x', '', 'restricted', ['bob'], ''],
		];
	}

	#[DataProvider('invalid')]
	public function testInvalid(string $content, string $language, string $visibility, array $shares, string $expires): void {
		$this->expectException(BadRequest::class);
		$this->service->create('alice', '', $content, $language, $visibility, '', $shares, $expires, false);
	}
}
