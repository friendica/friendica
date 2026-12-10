<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test;

use Dice\Dice;
use Friendica\Base\App\Arguments;
use Friendica\Delivery\Http\Router;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Config\Factory\Config;
use Friendica\Base\Config\Util\ConfigFileManager;
use Friendica\Base\Session\Capability\IHandleSessions;
use Friendica\Base\Session\Type\Memory;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBStructure;
use Friendica\DI;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Test\Util\Database\StaticDatabase;
use Friendica\Test\Util\OfflineHttpClient;
use Friendica\Test\Util\VFSTrait;

trait FixtureTestTrait
{
	use VFSTrait;
	use DatabaseTestTrait;

	/** @var Dice */
	protected $dice;

	/** @var string Database class to use for the test connection */
	protected string $databaseClass = StaticDatabase::class;

	/**
	 * Create variables used by tests.
	 */
	protected function setUpFixtures(): void
	{
		$this->setUpVfsDir();
		$this->setUpDb();

		$server                   = $_SERVER;
		$server['REQUEST_METHOD'] = Router::GET;

		$this->dice = (new Dice())
			->addRules(include __DIR__ . '/../static/dependencies.config.php')
			->addRule(ConfigFileManager::class, [
				'instanceOf' => Config::class,
				'call'       => [['createConfigFileManager', [$this->root->url(), $this->root->url() . '/addon', $server,], Dice::CHAIN_CALL]]])
			->addRule(Database::class, ['instanceOf' => $this->databaseClass, 'shared' => true])
			->addRule(IHandleSessions::class, ['instanceOf' => Memory::class, 'shared' => true, 'call' => null])
			// Fixture hosts like friendica.local don't exist, so never touch DNS or the network.
			->addRule(ICanSendHttpRequests::class, ['instanceOf' => OfflineHttpClient::class, 'shared' => true, 'call' => null])
			->addRule(Arguments::class, [
				'instanceOf' => Arguments::class,
				'call'       => [
					['determine', [$server, $_GET], Dice::CHAIN_CALL],
				],
			]);
		DI::init($this->dice, true);

		$config = $this->dice->create(IManageConfigValues::class);
		$config->set('database', 'disable_pdo', true);

		/** @var Database $dba */
		$dba = $this->dice->create(Database::class);
		$dba->setTestmode(true);

		DBStructure::checkInitialValues();

		// Load the API dataset for the whole API
		$this->loadFixture(__DIR__ . '/Fixtures/api.fixture.php', $dba);
	}

	protected function tearDownFixtures(): void
	{
		$this->tearDownDb();
	}

	protected function useHttpMethod(string $method = Router::GET)
	{
		$server                   = $_SERVER;
		$server['REQUEST_METHOD'] = $method;

		$this->dice = $this->dice
			->addRule(Arguments::class, [
				'instanceOf' => Arguments::class,
				'call'       => [
					['determine', [$server, $_GET], Dice::CHAIN_CALL],
				],
			]);

		DI::init($this->dice);
	}
}
