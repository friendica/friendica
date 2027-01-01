<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Config\Model;

use Friendica\Core\Config\Model\ReadOnlyFileConfig;
use Friendica\Core\Config\ValueObject\Cache;
use PHPUnit\Framework\TestCase;

class ReadOnlyFileConfigTest extends TestCase
{
	/**
	 * Test the configuration load without result
	 */
	public function testLoadWrong(): void
	{
		$config = new ReadOnlyFileConfig(new Cache());
		self::assertInstanceOf(Cache::class, $config->getCache()); // @phpstan-ignore staticMethod.alreadyNarrowedType

		self::assertEmpty($config->getCache()->getAll());
	}

	public static function dataTestCat(): array
	{
		return [
			'test_with_hashmap' => [
				'data' => [
					'test_with_hashmap' => [
						'notifyall' => [
							'last_update' => 1671051565,
							'admin'       => true,
						],
						'blockbot' => [
							'last_update' => 1658952852,
							'admin'       => true,
						],
					],
					'config' => [
						'register_policy' => 2,
						'register_text'   => '',
						'sitename'        => 'Friendica Social Network23',
						'hostname'        => 'friendica.local',
						'private_addons'  => false,
					],
					'system' => [
						'dbclean_expire_conversation' => 90,
					],
				],
				'category'  => 'test_with_hashmap',
				'assertion' => [
					'notifyall' => [
						'last_update' => 1671051565,
						'admin'       => true,
					],
					'blockbot' => [
						'last_update' => 1658952852,
						'admin'       => true,
					],
				],
			],
			'test_with_keys' => [
				'data' => [
					'test_with_keys' => [
						[
							'last_update' => 1671051565,
							'admin'       => true,
						],
						[
							'last_update' => 1658952852,
							'admin'       => true,
						],
					],
					'config' => [
						'register_policy' => 2,
						'register_text'   => '',
						'sitename'        => 'Friendica Social Network23',
						'hostname'        => 'friendica.local',
						'private_addons'  => false,
					],
					'system' => [
						'dbclean_expire_conversation' => 90,
					],
				],
				'category'  => 'test_with_keys',
				'assertion' => [
					[
						'last_update' => 1671051565,
						'admin'       => true,
					],
					[
						'last_update' => 1658952852,
						'admin'       => true,
					],
				],
			],
			'test_with_inner_array' => [
				'data' => [
					'test_with_inner_array' => [
						'notifyall' => [
							'last_update' => 1671051565,
							'admin'       => [
								'yes' => true,
								'no'  => 1.5,
							],
						],
						'blogbot' => [
							'last_update' => 1658952852,
							'admin'       => true,
						],
					],
					'config' => [
						'register_policy' => 2,
						'register_text'   => '',
						'sitename'        => 'Friendica Social Network23',
						'hostname'        => 'friendica.local',
						'private_addons'  => false,
					],
					'system' => [
						'dbclean_expire_conversation' => 90,
					],
				],
				'category'  => 'test_with_inner_array',
				'assertion' => [
					'notifyall' => [
						'last_update' => 1671051565,
						'admin'       => [
							'yes' => true,
							'no'  => 1.5,
						],
					],
					'blogbot' => [
						'last_update' => 1658952852,
						'admin'       => true,
					],
				],
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTestCat')]
	public function testGetCategory(array $data, string $category, array $assertion): void
	{
		$config = new ReadOnlyFileConfig(new Cache($data));

		self::assertEquals($assertion, $config->get($category));
	}
}
