<?php

declare(strict_types=1);

namespace OCA\Pastes\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method int getPasteId()
 * @method void setPasteId(int $v)
 * @method string getShareType()
 * @method void setShareType(string $v)
 * @method string getShareWith()
 * @method void setShareWith(string $v)
 */
class Share extends Entity {
	public const USER = 'user';
	public const GROUP = 'group';

	protected $pasteId;
	protected $shareType;
	protected $shareWith;

	public function __construct() {
		$this->addType('pasteId', 'integer');
	}
}
