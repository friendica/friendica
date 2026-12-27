<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\PConfig\Type;

use Friendica\Core\PConfig\Type\JitPConfig;
use Friendica\Test\PConfigTestCase;

class JitPConfigTest extends PConfigTestCase
{
	public function getInstance()
	{
		return new JitPConfig($this->configCache, $this->configModel);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataConfigLoad')]
	public function testLoad(int $uid, array $data, array $possibleCats, array $load): void
	{
		$this->expectIsConnected(true, count($load));
		$this->expectModelCalls('load', array_map(
			fn (string $cat): array => [[$uid, $cat], [$cat => $data[$cat]]],
			$load,
		));

		parent::testLoad($uid, $data, $possibleCats, $load);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataDoubleLoad')]
	public function testCacheLoadDouble(int $uid, array $data1, array $data2, array $expect): void
	{
		$this->expectIsConnected(true, count($data1) + count($data2));

		$loads = [];
		foreach ([$data1, $data2] as $categories) {
			foreach ($categories as $cat => $data) {
				$loads[] = [[$uid, $cat], [$cat => $data]];
			}
		}
		$this->expectModelCalls('load', $loads);

		parent::testCacheLoadDouble($uid, $data1, $data2, $expect);

		// Assert the expected categories
		foreach ($data2 as $cat => $data) {
			self::assertConfig($uid, $cat, $expect[$cat]);
		}
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testSetGetWithoutDB(int $uid, $data): void
	{
		$this->expectIsConnected(false, 2);

		parent::testSetGetWithoutDB($uid, $data);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testSetGetWithDB(int $uid, $data): void
	{
		$this->expectIsConnected(true, 2);

		parent::testSetGetWithDB($uid, $data);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testGetWithRefresh(int $uid, $data): void
	{
		$this->expectIsConnected(true, 3);
		$this->expectModelCalls('get', [
			// mocking one get without result
			[[$uid, 'test', 'it'], null],
			// mocking the data get
			[[$uid, 'test', 'it'], $data],
			// mocking second get
			[[$uid, 'test', 'not'], null],
		]);

		parent::testGetWithRefresh($uid, $data);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testDeleteWithoutDB(int $uid, $data): void
	{
		$this->expectIsConnected(false, 3);

		parent::testDeleteWithoutDB($uid, $data);
	}

	public function testDeleteWithDB(): void
	{
		$this->expectIsConnected(true, 5);
		// mocking one get without result
		$this->expectModelCalls('get', [[[1042, 'test', 'it'], null]]);

		parent::testDeleteWithDB();
	}
}
