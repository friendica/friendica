<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Module;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Checks that every link to a help page points to an existing file below doc/.
 *
 * The lookup order is the one of {@see \Friendica\Module\Help}: page language, English, doc/ itself.
 */
class HelpLinksTest extends TestCase
{
	/** Matches quoted and Markdown links, but no links completed by a Smarty variable. */
	private const HELP_LINK = '~["\'(]/?help/([\w/.-]++)(?!\{\{)~';

	/** Translated pages that have no English original on purpose. */
	private const WITHOUT_ORIGINAL = [
		'doc/de/readme.md',
		'doc/de/developer/guide.md',
	];

	/** @return array<string, array{string, string}> */
	public static function linkSourceProvider(): array
	{
		return [
			'PHP code'     => ['src', 'php'],
			'legacy pages' => ['mod', 'php'],
			'templates'    => ['view/templates', 'tpl'],
			'theme code'   => ['view/theme', 'php'],
			'theme markup' => ['view/theme', 'tpl'],
			'help pages'   => ['doc', 'md'],
		];
	}

	#[DataProvider('linkSourceProvider')]
	public function testHelpLinksPointToExistingPages(string $directory, string $extension): void
	{
		$files = self::files($directory, $extension);
		self::assertNotEmpty($files);

		$dead = [];
		foreach ($files as $file) {
			preg_match_all(self::HELP_LINK, (string) file_get_contents(self::basePath() . $file), $matches);

			foreach (array_unique($matches[1]) as $page) {
				if (!self::pageExists($page, self::language($file))) {
					$dead[] = $file . ' -> help/' . $page;
				}
			}
		}

		self::assertSame([], $dead);
	}

	/** Without the same path in doc/en, a link either misses the translation or is dead for everybody else. */
	public function testTranslatedPagesUseTheEnglishPath(): void
	{
		$orphans = [];
		foreach (self::files('doc', 'md') as $file) {
			$language = self::language($file);
			$original = 'doc/en/' . substr($file, strlen('doc/' . $language . '/'));

			if ($language !== 'en' && !file_exists(self::basePath() . $original)) {
				$orphans[] = $file;
			}
		}

		self::assertEqualsCanonicalizing(self::WITHOUT_ORIGINAL, $orphans);
	}

	private static function pageExists(string $page, string $language): bool
	{
		foreach (["doc/$language/", 'doc/en/', 'doc/'] as $directory) {
			if (file_exists(self::basePath() . $directory . $page . '.md')) {
				return true;
			}
		}

		return false;
	}

	/** Everything outside of a translation has to work with the English pages. */
	private static function language(string $file): string
	{
		return preg_match('~^doc/([a-z]{2}(?:-[a-z]+)?)/~', $file, $matches) ? $matches[1] : 'en';
	}

	/** @return string[] Paths relative to the repository root */
	private static function files(string $directory, string $extension): array
	{
		$files    = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(self::basePath() . $directory, FilesystemIterator::SKIP_DOTS),
		);

		foreach ($iterator as $file) {
			if ($file->getExtension() === $extension) {
				$files[] = substr($file->getPathname(), strlen(self::basePath()));
			}
		}

		sort($files);

		return $files;
	}

	private static function basePath(): string
	{
		return dirname(__DIR__, 3) . '/';
	}
}
