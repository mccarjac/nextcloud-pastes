<?php

declare(strict_types=1);

namespace OCA\Pastes\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<Share> */
class ShareMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'pst_shares', Share::class);
	}

	/** @return list<Share> */
	public function findByPaste(int $pasteId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('paste_id', $qb->createNamedParameter($pasteId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function deleteByPaste(int $pasteId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('paste_id', $qb->createNamedParameter($pasteId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByTarget(string $type, string $with): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('share_type', $qb->createNamedParameter($type)))
			->andWhere($qb->expr()->eq('share_with', $qb->createNamedParameter($with)));
		$qb->executeStatement();
	}

	/**
	 * Paste ids shared with the user directly or through one of their groups.
	 * @param list<string> $groupIds
	 * @return list<int>
	 */
	public function pasteIdsFor(string $uid, array $groupIds): array {
		$qb = $this->db->getQueryBuilder();
		$or = [$qb->expr()->andX(
			$qb->expr()->eq('share_type', $qb->createNamedParameter(Share::USER)),
			$qb->expr()->eq('share_with', $qb->createNamedParameter($uid)),
		)];
		if ($groupIds !== []) {
			$or[] = $qb->expr()->andX(
				$qb->expr()->eq('share_type', $qb->createNamedParameter(Share::GROUP)),
				$qb->expr()->in('share_with', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_STR_ARRAY)),
			);
		}
		$qb->selectDistinct('paste_id')->from($this->getTableName())->where($qb->expr()->orX(...$or));
		$res = $qb->executeQuery();
		$ids = array_map('intval', $res->fetchAll(\PDO::FETCH_COLUMN));
		$res->closeCursor();
		return $ids;
	}
}
