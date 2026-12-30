<?php

declare(strict_types=1);

namespace OCA\Pastes\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<Paste> */
class PasteMapper extends QBMapper {
	/** Everything but the content, for lists. */
	private const META = ['id', 'owner', 'title', 'language', 'visibility', 'token', 'expires_at', 'burn', 'created_at', 'updated_at'];

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'pst_pastes', Paste::class);
	}

	public function find(int $id): Paste {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	public function findByToken(string $token): Paste {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
		return $this->findEntity($qb);
	}

	/** @return list<Paste> without content */
	public function findOwnedBy(string $uid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...self::META)->from($this->getTableName())
			->where($qb->expr()->eq('owner', $qb->createNamedParameter($uid)))
			->orderBy('updated_at', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * @param list<int> $ids
	 * @return list<Paste> without content
	 */
	public function findIds(array $ids): array {
		$out = [];
		foreach (array_chunk($ids, 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select(...self::META)->from($this->getTableName())
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			array_push($out, ...$this->findEntities($qb));
		}
		usort($out, fn (Paste $a, Paste $b) => $b->getUpdatedAt() <=> $a->getUpdatedAt());
		return $out;
	}

	/** Deletes a burn-after-reading paste. True for exactly one of any number of concurrent callers. */
	public function claimBurn(int $id): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('burn', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement() === 1;
	}

	public function deleteById(int $id): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/** @return list<int> */
	public function expiredIds(int $now): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->lte('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)));
		$res = $qb->executeQuery();
		$ids = array_map('intval', $res->fetchAll(\PDO::FETCH_COLUMN));
		$res->closeCursor();
		return $ids;
	}
}
