<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Util;

use Friendica\Base\Config\Model\ReadOnlyFileConfig;
use Friendica\Base\Config\Util\ConfigFileManager;
use Friendica\Base\Config\ValueObject\Cache;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Base\Database\Definition\ViewDefinition;
use Friendica\Base\Database\Platform\MySqlPlatform;
use Friendica\Test\DatabaseTestTrait;
use Friendica\Test\Util\Database\StaticDatabase;

trait CreateDatabaseTrait
{
	use DatabaseTestTrait;
	use VFSTrait;

	/** @var Database|null */
	protected $dba = null;

	public function getDbInstance(): Database
	{
		if (isset($this->dba)) {
			return $this->dba;
		}

		$configFileManager = new ConfigFileManager(
			$this->root->url(),
			$this->root->url() . '/addon',
			$this->root->url() . '/config',
			$this->root->url() . '/static',
		);
		$config = new ReadOnlyFileConfig(new Cache([
			'database' => [
				'disable_pdo' => true,
			],
		]));

		$database = new StaticDatabase($config, (new DbaDefinition($this->root->url()))->load(), (new ViewDefinition($this->root->url()))->load(), new MySqlPlatform());
		$database->setTestmode(true);

		return $database;
	}
}
