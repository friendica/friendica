<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\PConfig\Type;

use Friendica\Core\PConfig\Type\PreloadPConfig;
use Friendica\Test\PConfigTestCase;

class PreloadPConfigTest extends PConfigTestCase
{
	public function getInstance()
	{
		return new PreloadPConfig($this->configCache, $this->configModel);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataConfigLoad')]
	public function testLoad(int $uid, array $data, array $possibleCats, array $load): void
	{
		$this->expectIsConnected(true, 1);
		$this->expectModelCalls('load', [[[$uid, null], $data]]);

		parent::testLoad($uid, $data, $possibleCats, $load);

		// Assert that every category is loaded everytime
		foreach ($data as $cat => $values) {
			self::assertConfig($uid, $cat, $values);
		}
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataDoubleLoad')]
	public function testCacheLoadDouble(int $uid, array $data1, array $data2, array $expect): void
	{
		$this->expectIsConnected(true, 1);
		$this->expectModelCalls('load', [[[$uid, null], $data1]]);

		parent::testCacheLoadDouble($uid, $data1, $data2, $expect);

		// Assert that every category is loaded everytime and is NOT overwritten
		foreach ($data1 as $cat => $values) {
			self::assertConfig($uid, $cat, $values);
		}
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testSetGetWithoutDB(int $uid, $data): void
	{
		$this->expectIsConnected(false, 3);

		parent::testSetGetWithoutDB($uid, $data);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testSetGetWithDB(int $uid, $data): void
	{
		$this->expectIsConnected(true, 2);
		$this->expectModelCalls('load', [[[$uid, null], ['config' => []]]]);

		parent::testSetGetWithDB($uid, $data);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testGetWithRefresh(int $uid, $data): void
	{
		$this->expectIsConnected(true, 2);
		// constructor loading
		$this->expectModelCalls('load', [[[$uid, null], ['config' => []]]]);
		// mocking one get
		$this->expectModelCalls('get', [[[$uid, 'test', 'it'], $data]]);

		parent::testGetWithRefresh($uid, $data);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testDeleteWithoutDB(int $uid, $data): void
	{
		$this->expectIsConnected(false, 4);

		parent::testDeleteWithoutDB($uid, $data);
	}

	public function testDeleteWithDB(): void
	{
		$this->expectIsConnected(true, 5);
		// constructor loading
		$this->expectModelCalls('load', [[[1042, null], ['config' => []]]]);

		parent::testDeleteWithDB();
	}
}
