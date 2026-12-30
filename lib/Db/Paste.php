<?php

declare(strict_types=1);

namespace OCA\Pastes\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method string getOwner()
 * @method void setOwner(string $v)
 * @method ?string getTitle()
 * @method void setTitle(?string $v)
 * @method ?string getContent()
 * @method void setContent(?string $v)
 * @method ?string getLanguage()
 * @method void setLanguage(?string $v)
 * @method string getVisibility()
 * @method void setVisibility(string $v)
 * @method ?string getPasswordHash()
 * @method void setPasswordHash(?string $v)
 * @method string getToken()
 * @method void setToken(string $v)
 * @method ?int getExpiresAt()
 * @method void setExpiresAt(?int $v)
 * @method int getBurn()
 * @method void setBurn(int $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class Paste extends Entity {
	public const PRIVATE = 'private';
	public const RESTRICTED = 'restricted';
	public const PASSWORD = 'password';
	public const PUBLIC = 'public';
	public const VISIBILITIES = [self::PRIVATE, self::RESTRICTED, self::PASSWORD, self::PUBLIC];

	protected $owner;
	protected $title;
	protected $content;
	protected $language;
	protected $visibility;
	protected $passwordHash;
	protected $token;
	protected $expiresAt;
	protected $burn = 0;
	protected $createdAt = 0;
	protected $updatedAt = 0;

	public function __construct() {
		$this->addType('expiresAt', 'integer');
		$this->addType('burn', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}
}
