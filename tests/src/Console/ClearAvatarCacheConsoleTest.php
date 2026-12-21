<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\src\Console;

use Dice\Dice;
use Friendica\Console\ClearAvatarCache;
use Friendica\Core\L10n;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Test\DatabaseTestCase;
use Friendica\Test\Util\Database\StaticDatabase;
use Friendica\Test\Util\Intercept;
use Friendica\Util\DateTimeFormat;
use Mockery;

class ClearAvatarCacheConsoleTest extends DatabaseTestCase
{
	private const BASE_URL = 'https://cache.example/avatar/';
	private const AVATAR   = 'https://remote.example/avatar.png';

	/** @var string */
	private $basepath;

	protected function setUp(): void
	{
		parent::setUp();

		Intercept::setUp();

		$dice = (new Dice())
			->addRules(include __DIR__ . '/../../../static/dependencies.config.php')
			->addRule(Database::class, ['instanceOf' => StaticDatabase::class, 'shared' => true]);
		DI::init($dice);

		$this->basepath = sys_get_temp_dir() . '/friendica-avatar-test-' . bin2hex(random_bytes(8)) . '/';
		mkdir($this->basepath, 0775);

		DI::config()->set('system', 'avatar_cache', true);
		DI::config()->set('system', 'avatar_cache_path', $this->basepath);
		DI::config()->set('system', 'avatar_cache_url', self::BASE_URL);

		DBA::e('SET FOREIGN_KEY_CHECKS = 0');
	}

	protected function tearDown(): void
	{
		DBA::e('SET FOREIGN_KEY_CHECKS = 1');

		$entries = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->basepath, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST,
		);
		foreach ($entries as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}
		rmdir($this->basepath);

		parent::tearDown();
	}

	public function testLegacyOptionClearsOnlyTheOldFolderStructure(): void
	{
		$legacy  = $this->insertContact(9301, $this->createFiles('abc', 'legacy'));
		$current = $this->insertContact(9302, $this->createFiles((string) $this->getToday(), 'current'));

		// Orphaned files without a contact in the old folder structure
		$this->createFiles('def', 'orphan');

		$l10n = Mockery::mock(L10n::class);
		$l10n->shouldReceive('t')->andReturnUsing(function (string $s, ...$vars): string {
			return empty($vars) ? $s : vsprintf($s, $vars);
		});

		Intercept::reset();
		$console = new ClearAvatarCache(DI::dba(), $l10n, DI::config(), ['consoleTest.php', '--legacy']);
		self::assertSame(0, $console->execute());

		// The contact with the old path is cleared
		self::assertTrue(DBA::exists('contact', ['id' => 9301, 'photo' => '', 'thumb' => '', 'micro' => '']));
		self::assertFileDoesNotExist($this->getFile($legacy['photo']));

		// The contact with the current path stays untouched
		self::assertTrue(DBA::exists('contact', ['id' => 9302, 'photo' => $current['photo']]));
		self::assertFileExists($this->getFile($current['photo']));

		// All folders of the old structure are removed, including orphaned files
		self::assertDirectoryDoesNotExist($this->basepath . 'abc');
		self::assertDirectoryDoesNotExist($this->basepath . 'def');
		self::assertDirectoryExists($this->basepath . $this->getToday());

		self::assertStringContainsString('1 contacts cleared, 2 old folders removed.', Intercept::$cache);
	}

	private function getToday(): int
	{
		return intdiv(time(), 86400);
	}

	/**
	 * Create cache files for all sizes in the given folder
	 *
	 * @return array Links to the files
	 */
	private function createFiles(string $folder, string $name = 'file'): array
	{
		$path = $folder;
		if (preg_match('#^\d{5,}$#', $folder)) {
			$path .= '/abc';
		}
		mkdir($this->basepath . $path, 0775, true);

		$fields = [];
		foreach (['photo' => 320, 'thumb' => 80, 'micro' => 48] as $field => $size) {
			$file = $path . '/' . $name . '-' . $size . '.png';
			file_put_contents($this->basepath . $file, 'image');
			$fields[$field] = self::BASE_URL . $file . '?ts=1';
		}
		return $fields;
	}

	private function getFile(string $avatar): string
	{
		return $this->basepath . substr((string) parse_url($avatar, PHP_URL_PATH), strlen((string) parse_url(self::BASE_URL, PHP_URL_PATH)));
	}

	private function insertContact(int $id, array $fields): array
	{
		DBA::insert('contact', array_merge([
			'id'          => $id,
			'uid'         => 0,
			'url'         => 'https://remote.example/profile/' . $id,
			'nurl'        => 'http://remote.example/profile/' . $id,
			'network'     => 'apub',
			'avatar'      => self::AVATAR,
			'avatar-date' => DateTimeFormat::utcNow(),
			'created'     => DateTimeFormat::utcNow(),
		], $fields));

		return $fields;
	}
}
