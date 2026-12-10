<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Addon;

use Dice\Dice;
use Friendica\Base\Addon\LegacyNameDice;
use Friendica\Base\Lock\Capability\ICanLock;
use PHPUnit\Framework\TestCase;

class LegacyNameDiceTest extends TestCase
{
	// Concatenated, so tools don't turn the old name into a class constant.
	private const OLD_LOCK = 'Friendica\\Core\\Lock\\Capability\\' . 'ICanLock';

	/** A class implementing ICanLock without constructor arguments. */
	private function lockClass(): string
	{
		return $this->createStub(ICanLock::class)::class;
	}

	private function dice(): LegacyNameDice
	{
		$dice = (new LegacyNameDice())->addRules([
			ICanLock::class => ['instanceOf' => $this->lockClass(), 'shared' => true],
		]);
		self::assertInstanceOf(LegacyNameDice::class, $dice);

		return $dice;
	}

	public function testOldNameGetsTheSharedInstance(): void
	{
		$dice = $this->dice();

		self::assertSame($dice->create(ICanLock::class), $dice->create(self::OLD_LOCK));
	}

	public function testOldConstructorTypeGetsTheRule(): void
	{
		// An addon class written against the old names; eval keeps the old type away from static analysis.
		if (!class_exists(__NAMESPACE__ . '\\OldLockUser', false)) {
			eval('namespace ' . __NAMESPACE__ . '; final class OldLockUser { public function __construct(public \\' . self::OLD_LOCK . ' $lock) {} }');
		}
		$dice = $this->dice();

		self::assertSame($dice->create(ICanLock::class), $dice->create(__NAMESPACE__ . '\\OldLockUser')->lock);
	}

	public function testChainCallMayReturnAScalar(): void
	{
		$dice = (new LegacyNameDice())->addRule('$count', ['instanceOf' => \ArrayObject::class, 'call' => [['count', [], Dice::CHAIN_CALL]]]);

		self::assertSame(0, $dice->create('$count'));
	}

	public function testRuleWithOldNamesApplies(): void
	{
		$lockClass = $this->lockClass();
		$dice      = (new LegacyNameDice())->addRule(self::OLD_LOCK, ['instanceOf' => $lockClass, 'shared' => true]);

		self::assertInstanceOf($lockClass, $dice->create(ICanLock::class));
	}
}
