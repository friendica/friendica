<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Core;

use DateTimeImmutable;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleSessions;
use Friendica\Database\Database;
use PHPUnit\Framework\TestCase;
use Friendica\Util\Clock\FrozenClock;

class L10nTest extends TestCase
{
	public static function dataDetectLanguage()
	{
		return [
			'empty' => [
				'server'  => [],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'en',
			],
			'withGet' => [
				'server'  => [],
				'get'     => ['lang' => 'de'],
				'default' => 'en',
				'assert'  => 'de',
			],
			'withPipe' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'en-gb'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'en-gb',
			],
			'withoutPipe' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'fr'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'fr',
			],
			'withQuality1' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'fr;q=0.5,de'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'de',
			],
			'withQuality2' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'fr;q=0.5,de;q=0.2'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'fr',
			],
			'withLangOverride' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'fr;q=0.5,de;q=0.2'],
				'get'     => ['lang' => 'it'],
				'default' => 'en',
				'assert'  => 'it',
			],
			'withQualityAndPipe' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'fr;q=0.5,de;q=0.2,nb-no;q=0.7'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'nb-no',
			],
			'withQualityAndInvalid' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'fr;q=0.5,bla;q=0.2,nb-no;q=0.7'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'nb-no',
			],
			'withQualityAndInvalid2' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'blu;q=0.9,bla;q=0.2,nb-no;q=0.7'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'nb-no',
			],
			'withQualityAndInvalidAndAbsolute' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'blu;q=0.9,de,nb-no;q=0.7'],
				'get'     => [],
				'default' => 'en',
				'assert'  => 'de',
			],
			'withInvalidGet' => [
				'server'  => ['HTTP_ACCEPT_LANGUAGE' => 'blu;q=0.9,nb-no;q=0.7'],
				'get'     => ['lang' => 'blu'],
				'default' => 'en',
				'assert'  => 'nb-no',
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataDetectLanguage')]
	public function testDetectLanguage(array $server, array $get, string $default, string $assert): void
	{
		self::assertEquals($assert, L10n::detectLanguage($server, $get, $default));
	}

	public static function dataToDirectoryName(): array
	{
		return [
			'directory name'            => ['da-dk', 'da-dk'],
			'parent code'               => ['da', 'da-dk'],
			'mixed case'                => ['da-DK', 'da-dk'],
			'underscore'                => ['fi_FI', 'fi-fi'],
			'finnish parent'            => ['fi', 'fi-fi'],
			'norwegian parent'          => ['nb', 'nb-no'],
			'portuguese parent'         => ['pt', 'pt-br'],
			'unknown region'            => ['pt-PT', 'pt-br'],
			'first variant is used'     => ['zh', 'zh-cn'],
			'second variant is kept'    => ['zh-tw', 'zh-tw'],
			'english parent'            => ['en', 'en-gb'],
			'english us is kept'        => ['en-us', 'en-us'],
			'english variant is kept'   => ['en-gb', 'en-gb'],
			'language without variants' => ['de', 'de'],
			'region of such language'   => ['de-AT', 'de'],
			'surrounding whitespace'    => [' fr ', 'fr'],
			'empty'                     => ['', ''],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataToDirectoryName')]
	public function testToDirectoryName(string $lang, string $assert): void
	{
		self::assertSame($assert, L10n::toDirectoryName($lang));
	}

	public static function dataNormaliseLocale(): array
	{
		return [
			'lookup returns supported locale' => [
				'locale' => 'de-DE',
				'server' => [],
				'assert' => 'de',
			],
			'valid unsupported locale falls back to language only' => [
				'locale' => 'zu-ZA',
				'server' => [],
				'assert' => 'zu',
			],
			'invalid locale falls back to default' => [
				'locale' => '***',
				'server' => [],
				'assert' => 'en-US',
			],
			'unknown language falls back to default' => [
				'locale' => 'zz-ZZ',
				'server' => [],
				'assert' => 'en-US',
			],
			'null locale falls back to system default' => [
				'locale' => null,
				'server' => [],
				'assert' => 'en-US',
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataNormaliseLocale')]
	public function testNormaliseLocale(?string $locale, array $server, string $assert): void
	{
		unset($_GET['lang']);

		$l10n = $this->createL10n($server);

		self::assertSame($assert, $l10n->normaliseLocale($locale));
	}

	public function testTranslationCount(): void
	{
		unset($_GET['lang']);

		$l10n = $this->createL10n([]);

		self::assertSame(0, $l10n->getTranslationCount());

		$l10n->t('');
		self::assertSame(0, $l10n->getTranslationCount(), 'Empty texts are not translated');

		$l10n->t('Example');
		self::assertSame(1, $l10n->getTranslationCount());

		$l10n->tt('Like', 'Likes', 2);
		self::assertSame(2, $l10n->getTranslationCount());
	}

	public static function dataRelativeTime(): array
	{
		return [
			'now' => [
				'date'     => '2026-12-11 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'jetzt',
			],
			'seconds' => [
				'date'     => '2026-12-11 11:59:30',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 30 Sek.',
			],
			'one minute' => [
				'date'     => '2026-12-11 11:59:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 1 Min.',
			],
			'hours' => [
				'date'     => '2026-12-11 10:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 2 Std.',
			],
			'hours long' => [
				'date'     => '2026-12-11 10:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => false,
				'assert'   => 'vor 2 Stunden',
			],
			'hours on the previous calendar day' => [
				'date'     => '2026-12-10 22:00:00',
				'now'      => '2026-12-11 07:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 9 Std.',
			],
			'yesterday' => [
				'date'     => '2026-12-10 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'gestern',
			],
			'day before yesterday' => [
				'date'     => '2026-12-09 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vorgestern',
			],
			'day before yesterday within 48 hours' => [
				'date'     => '2026-12-09 22:00:00',
				'now'      => '2026-12-11 07:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vorgestern',
			],
			'yesterday in the timezone of the user' => [
				'date'     => '2026-12-09 23:30:00',
				'now'      => '2026-12-11 07:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'gestern',
			],
			'tomorrow' => [
				'date'     => '2026-12-12 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'morgen',
			],
			'days' => [
				'date'     => '2026-12-08 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 3 Tagen',
			],
			'one week' => [
				'date'     => '2026-12-01 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 1 Woche',
			],
			'months' => [
				'date'     => '2026-06-11 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => "vor 6\u{00A0}Monaten",
			],
			'one year' => [
				'date'     => '2025-12-11 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 1 Jahr',
			],
			'years' => [
				'date'     => '2011-12-11 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'vor 15 Jahren',
			],
			'future hours' => [
				'date'     => '2026-12-11 14:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'de',
				'short'    => true,
				'assert'   => 'in 2 Std.',
			],
			'english hours' => [
				'date'     => '2026-12-11 10:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'en-US',
				'short'    => true,
				'assert'   => '2 hr. ago',
			],
			'english yesterday' => [
				'date'     => '2026-12-10 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'en-US',
				'short'    => true,
				'assert'   => 'yesterday',
			],
			'english days without term for the day before yesterday' => [
				'date'     => '2026-12-09 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'en-US',
				'short'    => true,
				'assert'   => '2 days ago',
			],
			'russian plural form' => [
				'date'     => '2011-12-11 12:00:00',
				'now'      => '2026-12-11 12:00:00',
				'language' => 'ru',
				'short'    => false,
				'assert'   => '15 лет назад',
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataRelativeTime')]
	public function testRelativeTime(string $date, string $now, string $language, bool $short, string $assert): void
	{
		unset($_GET['lang']);

		$l10n = $this->createL10n([], ['language' => $language, 'timezone' => 'Europe/Berlin'], new DateTimeImmutable($now . ' UTC'));

		self::assertSame($assert, $l10n->relativeTime($date . ' UTC', $short));
		self::assertSame(1, $l10n->getDateFormatCount());
	}

	public static function dataSkeleton(): array
	{
		return [
			'german'  => ['de', '19. Dezember 2025'],
			'english' => ['en-us', 'December 19, 2025'],
			'french'  => ['fr', '19 décembre 2025'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataSkeleton')]
	public function testFormatDateTimeBySkeleton(string $language, string $assert): void
	{
		unset($_GET['lang']);

		$l10n = $this->createL10n([], ['language' => $language, 'timezone' => 'America/New_York']);
		$date = new DateTimeImmutable('2025-12-19 01:43', new \DateTimeZone('Europe/Berlin'));

		self::assertSame($assert, $l10n->formatDateTimeBySkeleton($date, 'yMMMMd'));
	}

	public function testFormatDateTimeBySkeletonWithLocale(): void
	{
		unset($_GET['lang']);

		$l10n = $this->createL10n([], ['language' => 'en-us', 'timezone' => 'America/New_York']);
		$date = new DateTimeImmutable('2025-12-19 01:43', new \DateTimeZone('Europe/Berlin'));

		self::assertSame('19. Dezember 2025', $l10n->formatDateTimeBySkeleton($date, 'yMMMMd', 'de'));
	}

	private function createL10n(array $server, array $sessionValues = [], ?DateTimeImmutable $now = null): L10n
	{
		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')
			->willReturnCallback(static function (string $cat, ?string $key = null) {
				if ($cat === 'system' && $key === 'language') {
					return 'en-US';
				}

				if ($cat === 'addons') {
					return [];
				}

				return null;
			});

		$session = $this->createMock(IHandleSessions::class);
		$session->method('get')
			->willReturnCallback(static function (string $name) use ($sessionValues) {
				if (array_key_exists($name, $sessionValues)) {
					return $sessionValues[$name];
				}

				if ($name === 'authenticated') {
					return false;
				}

				return null;
			});

		return new L10n($config, $this->createStub(Database::class), $session, $server, [], new FrozenClock($now ?? new DateTimeImmutable('now', new \DateTimeZone('UTC'))));
	}
}
