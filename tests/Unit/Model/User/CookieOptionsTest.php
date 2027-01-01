<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Model\User;

use Friendica\App\BaseURL;
use Friendica\App\Request;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Model\User;
use Friendica\Model\User\Cookie;
use phpmock\phpunit\PHPMock;
use PHPUnit\Framework\TestCase;

final class CookieOptionsTest extends TestCase
{
	use PHPMock;

	public function testCookieIsLimitedToTheOwnSite(): void
	{
		$options = [];
		$this->getFunctionMock(User::class, 'setcookie')->expects(self::exactly(2))
			->willReturnCallback(function (string $name, string $value, array $sent) use (&$options): bool {
				$options[] = $sent;
				return true;
			});

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(static fn (string $cat, ?string $key = null, mixed $default = null): mixed => $default ?? 'key');
		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('getScheme')->willReturn('https');

		$cookie = new Cookie(new Request($config, ['REMOTE_ADDR' => '127.0.0.1']), $config, $baseUrl);
		$cookie->set('uid', 1);
		$cookie->clear();

		foreach ($options as $sent) {
			self::assertSame('Lax', $sent['samesite']);
			self::assertTrue($sent['httponly']);
			self::assertTrue($sent['secure']);
		}
	}
}
