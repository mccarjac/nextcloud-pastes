<?php

declare(strict_types=1);

namespace OCA\Pastes\BackgroundJob;

use OCA\Pastes\Db\PasteMapper;
use OCA\Pastes\Db\ShareMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/** Deletes expired pastes. Reads already refuse them, so this is only cleanup. */
class ExpireJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private PasteMapper $pastes,
		private ShareMapper $shares,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
	}

	protected function run($argument): void {
		foreach ($this->pastes->expiredIds($this->time->getTime()) as $id) {
			$this->shares->deleteByPaste($id);
			$this->pastes->deleteById($id);
		}
	}
}
