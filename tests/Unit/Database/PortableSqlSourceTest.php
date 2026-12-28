<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Hand written SQL has to run on every supported database server.
 *
 * @see doc/en/developer/php-architecture.md, section 10.6
 */
final class PortableSqlSourceTest extends TestCase
{
	/**
	 * The platform classes build the SQL of a single database server.
	 */
	private const EXCLUDED_PATH = '/src/Database/Platform/';

	/**
	 * @return array<string, array{string}>
	 */
	public static function dataForbiddenSql(): array
	{
		return [
			'use LIMIT ? OFFSET ?'           => ['/\bLIMIT\s+(\?|\d+)\s*,/'],
			'use COALESCE()'                 => ['/\bIFNULL\s*\(/'],
			'bind a date'                    => ['/\bUTC_(TIMESTAMP|DATE|TIME)\b/'],
			'use POSITION() and SUBSTRING()' => ['/\b(SUBSTRING_INDEX|FIND_IN_SET)\s*\(/'],
			'use buildParameter()'           => ['/\bORDER BY RAND\(\)/'],
			'use the aggregate itself'       => ['/\bHAVING\s+`?[a-z]/'],
		];
	}

	#[DataProvider('dataForbiddenSql')]
	public function testSourceContainsNoMySqlOnlySyntax(string $pattern): void
	{
		$findings = [];

		foreach ($this->sourceFiles() as $file => $lines) {
			foreach (preg_grep($pattern, $lines) as $number => $line) {
				$findings[] = $file . ':' . ($number + 1) . ' ' . trim($line);
			}
		}

		self::assertSame([], $findings);
	}

	/**
	 * @return iterable<string, string[]> Lines of the files, keyed by their relative path
	 */
	private function sourceFiles(): iterable
	{
		$root = dirname(__DIR__, 3);

		yield '/update.php' => file($root . '/update.php');

		foreach (['/src', '/mod', '/static'] as $directory) {
			foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . $directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
				$path = substr((string) $file->getPathname(), strlen($root));
				if ($file->getExtension() === 'php' && !str_starts_with($path, self::EXCLUDED_PATH)) {
					yield $path => file($file->getPathname());
				}
			}
		}
	}
}
