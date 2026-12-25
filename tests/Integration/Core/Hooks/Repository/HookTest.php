<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Core\Hooks\Repository;

use Friendica\Base\Hooks\Repository\Hook;
use Friendica\Base\Database\Database;
use Friendica\Test\FixtureTestCase;

class HookTest extends FixtureTestCase
{
	private const NAME = 'zzrepotest';
	private const FILE = 'addon/zzrepotest/zzrepotest.php';

	private function repository(): Hook
	{
		return new Hook($this->dice->create(Database::class));
	}

	/** @return array{hook: string, file: string, function: string}[] */
	private function ownRows(): array
	{
		return array_values(array_filter($this->repository()->selectAll(), static fn (array $row): bool => $row['hook'] === self::NAME));
	}

	public function testInsertedRowsAreSelectedByPriority(): void
	{
		$this->assertTrue($this->repository()->insert(self::NAME, self::FILE, 'a_low', 1));
		$this->assertTrue($this->repository()->insert(self::NAME, self::FILE, 'b_high', 10));

		$this->assertSame([
			['hook' => self::NAME, 'file' => self::FILE, 'function' => 'b_high'],
			['hook' => self::NAME, 'file' => self::FILE, 'function' => 'a_low'],
		], $this->ownRows());
	}

	public function testExistsKnowsTheRow(): void
	{
		$this->assertFalse($this->repository()->exists(self::NAME, self::FILE, 'first'));

		$this->repository()->insert(self::NAME, self::FILE, 'first', 0);

		$this->assertTrue($this->repository()->exists(self::NAME, self::FILE, 'first'));
		$this->assertFalse($this->repository()->exists(self::NAME, self::FILE, 'other'));
	}

	public function testDeleteRemovesOnlyTheRowsOfTheCondition(): void
	{
		$this->repository()->insert(self::NAME, self::FILE, 'first', 0);
		$this->repository()->insert(self::NAME, 'addon/other/other.php', 'second', 0);

		$this->assertTrue($this->repository()->delete(['`file` LIKE ?', 'addon/zzrepotest/%']));

		$this->assertSame(['second'], array_column($this->ownRows(), 'function'));
	}
}
