<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\Content\Post\Repository\PostMedia;
use Friendica\Content\ProfileTheme\BlogInfoBuilder;
use Friendica\Content\ProfileTheme\BlogPageBuilder;
use Friendica\Content\ProfileTheme\Repository\BlogPosts;
use Friendica\Content\ProfileTheme\Repository\FollowedContacts;
use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Content\ProfileTheme\ThemeHtmlRenderer;
use Friendica\Content\ProfileTheme\ThemeOptions;
use Friendica\Content\ProfileTheme\ThemePage;
use Friendica\Content\ProfileTheme\ThemePostBuilder;
use Friendica\Content\ProfileTheme\ThemeUrls;
use Friendica\Content\ProfileTheme\TumblrScopeBuilder;
use Friendica\Content\ProfileTheme\TumblrThemeParser;
use Friendica\Content\ProfileTheme\TumblrThemeRenderer;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;

class ThemePageTest extends TestCase
{
	private const OWNER = ['uid' => 42, 'account_removed' => 0, 'hidewall' => 0];

	private function createPage(bool $enabled, bool $blockPublic, bool $authenticated): ThemePage
	{
		$pConfig = self::createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturn($enabled ? 'default' : '');

		$config = self::createStub(IManageConfigValues::class);
		$config->method('get')->willReturn($blockPublic);

		$appHelper = self::createStub(AppHelper::class);
		$appHelper->method('getBasePath')->willReturn(dirname(__DIR__, 4));

		$session = self::createStub(IHandleUserSessions::class);
		$session->method('isAuthenticated')->willReturn($authenticated);

		$database    = self::createStub(Database::class);
		$l10n        = self::createStub(L10n::class);
		$baseUrl     = self::createStub(BaseURL::class);
		$urls        = new ThemeUrls($baseUrl);
		$postBuilder = new ThemePostBuilder(self::createStub(ThemeHtmlRenderer::class), $urls, $baseUrl, $l10n, $session);

		return new ThemePage(
			new BlogInfoBuilder($urls, $baseUrl, new FollowedContacts($database), $l10n, self::createStub(ClockInterface::class)),
			new BlogPageBuilder(new BlogPosts($database), self::createStub(PostMedia::class), $postBuilder, $urls, $session),
			new TumblrThemeParser(),
			new TumblrScopeBuilder(),
			new TumblrThemeRenderer($l10n),
			new Themes($appHelper, $pConfig),
			new ThemeOptions(),
			$config,
			$session,
			new NullLogger(),
		);
	}

	public static function dataAvailable(): array
	{
		return [
			'enabled'                    => [true, true, false, false, []],
			'disabled'                   => [false, false, false, true, []],
			'removed account'            => [false, true, false, true, ['account_removed' => 1]],
			'blocked public, guest'      => [false, true, true, false, []],
			'blocked public, known user' => [true, true, true, true, []],
			'hidden profile, guest'      => [false, true, false, false, ['hidewall' => 1]],
			'hidden profile, known user' => [true, true, false, true, ['hidewall' => 1]],
		];
	}

	#[DataProvider('dataAvailable')]
	public function testIsAvailable(bool $expected, bool $enabled, bool $blockPublic, bool $authenticated, array $owner): void
	{
		self::assertSame($expected, $this->createPage($enabled, $blockPublic, $authenticated)->isAvailable($owner + self::OWNER));
	}
}
