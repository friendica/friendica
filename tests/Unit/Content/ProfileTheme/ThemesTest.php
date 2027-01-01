<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\AppHelper;
use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use PHPUnit\Framework\TestCase;

class ThemesTest extends TestCase
{
	private const UID = 42;

	/** @var array<string, mixed> */
	private array $values = [];

	private function createThemes(): Themes
	{
		$appHelper = self::createStub(AppHelper::class);
		$appHelper->method('getBasePath')->willReturn(dirname(__DIR__, 4));

		$pConfig = self::createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturnCallback(fn (int $uid, string $cat, string $key, mixed $default = null): mixed => $this->values["$uid:$cat:$key"] ?? $default);
		$pConfig->method('set')->willReturnCallback(function (int $uid, string $cat, string $key, mixed $value): bool {
			$this->values["$uid:$cat:$key"] = $value;
			return true;
		});
		$pConfig->method('delete')->willReturnCallback(function (int $uid, string $cat, string $key): bool {
			unset($this->values["$uid:$cat:$key"]);
			return true;
		});

		return new Themes($appHelper, $pConfig);
	}

	public function testProvidedTheme(): void
	{
		$themes = $this->createThemes();
		self::assertSame('', $themes->getSelected(self::UID));

		$themes->select(self::UID, 'default');

		self::assertSame('default', $themes->getSelected(self::UID));
		self::assertStringContainsString('{block:Posts}', $themes->getHtml(self::UID));
	}

	public function testFilesAreNotDeliveredByTheWebServer(): void
	{
		self::assertSame([], array_diff(['default', 'minimal', 'shermy', 'simple'], $this->createThemes()->getProvided()));
		self::assertSame([], glob(dirname(__DIR__, 4) . '/view/profile_themes/*.htm*'));
	}

	public function testUnknownNamesAreNeverSelected(): void
	{
		$themes = $this->createThemes();

		foreach (['../../index', '../profile_themes/default', 'default.tpl', 'missing', Themes::OWN, ''] as $name) {
			$themes->select(self::UID, 'default');
			$themes->select(self::UID, $name);
			self::assertSame('', $themes->getSelected(self::UID));
		}

		// A theme that had been removed from the server
		$this->values[self::UID . ':system:profile_theme'] = 'missing';
		self::assertSame('', $themes->getSelected(self::UID));
	}

	public function testOwnTheme(): void
	{
		$themes = $this->createThemes();
		$themes->saveOwn(self::UID, 'My theme');
		$themes->select(self::UID, Themes::OWN);

		self::assertSame('My theme', $themes->getHtml(self::UID));
		self::assertSame(false, $themes->hasOwn(self::UID + 1));

		$themes->deleteOwn(self::UID);

		self::assertSame('', $themes->getSelected(self::UID));
	}

	public function testOptions(): void
	{
		$themes = $this->createThemes();
		$themes->saveOwn(self::UID, 'My theme');
		$themes->select(self::UID, Themes::OWN);
		$themes->saveOptions(self::UID, Themes::OWN, ['text:intro' => 'Hi']);
		$themes->saveOptions(self::UID, 'default', ['text:intro' => 'Hello']);

		self::assertSame(['text:intro' => 'Hi'], $themes->getOptions(self::UID));

		$themes->deleteOwn(self::UID);
		$themes->select(self::UID, 'default');
		self::assertSame(['text:intro' => 'Hello'], $themes->getOptions(self::UID));

		$themes->saveOptions(self::UID, 'default', []);
		self::assertSame([], $themes->getOptions(self::UID));
		self::assertArrayNotHasKey(self::UID . ':profile_theme:options', $this->values);
	}
}
