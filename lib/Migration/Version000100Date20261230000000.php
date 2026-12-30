<?php

declare(strict_types=1);

namespace OCA\Pastes\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000100Date20261230000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('pst_pastes')) {
			$t = $schema->createTable('pst_pastes');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('owner', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('title', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('content', Types::TEXT, ['notnull' => false]);
			$t->addColumn('language', Types::STRING, ['notnull' => false, 'length' => 32]);
			$t->addColumn('visibility', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('password_hash', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('token', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('expires_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('burn', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['owner'], 'pst_p_owner');
			$t->addIndex(['expires_at'], 'pst_p_expires');
			$t->addUniqueIndex(['token'], 'pst_p_token');
		}

		if (!$schema->hasTable('pst_shares')) {
			$t = $schema->createTable('pst_shares');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('paste_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('share_type', Types::STRING, ['notnull' => true, 'length' => 8]);
			$t->addColumn('share_with', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['paste_id'], 'pst_s_paste');
			$t->addIndex(['share_type', 'share_with'], 'pst_s_with');
		}

		return $schema;
	}
}
