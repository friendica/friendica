<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Architecture;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;

/**
 * The number of `DI::` uses in src/ may only go down.
 *
 * deptrac can't see a new use in a class that already uses `DI`, its baseline lists class pairs.
 * Names are resolved by php-parser, so aliases and group imports count too.
 */
class ServiceLocatorTest extends TestCase
{
	/** Static calls, property and constant fetches on `Friendica\DI` in src/. */
	private const DI_USES = 6372;

	public function testDiUsesOnlyGoDown(): void
	{
		$uses = self::countDiUses(realpath(__DIR__ . '/../../../src'));

		self::assertLessThanOrEqual(self::DI_USES, $uses, 'New DI:: use in src/, inject the service instead (php-architecture.md, dependency injection).');
		self::assertSame(self::DI_USES, $uses, sprintf('Fewer DI:: uses in src/, lower DI_USES in %s to %d.', self::class, $uses));
	}

	private static function countDiUses(string $src): int
	{
		$parser = (new ParserFactory())->createForHostVersion();
		$finder = new NodeFinder();
		$uses   = 0;
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() !== 'php' || $file->getPathname() === $src . '/DI.php') {
				continue;
			}

			$traverser = new NodeTraverser(new NameResolver());
			$ast       = $traverser->traverse($parser->parse(file_get_contents($file->getPathname())) ?? []);

			$uses += count($finder->find($ast, fn (Node $node): bool => ($node instanceof Node\Expr\StaticCall || $node instanceof Node\Expr\StaticPropertyFetch || $node instanceof Node\Expr\ClassConstFetch)
				&& $node->class instanceof Node\Name
				&& strcasecmp($node->class->toString(), \Friendica\DI::class) === 0));
		}

		return $uses;
	}
}
