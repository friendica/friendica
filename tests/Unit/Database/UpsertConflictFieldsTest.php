<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every insert with INSERT_UPDATE into a table with more than one unique key names the key that decides about the update.
 *
 * PostgreSQL needs this key for ON CONFLICT, MySQL ignores it.
 */
class UpsertConflictFieldsTest extends TestCase
{
	private const PATHS = ['src', 'mod', 'update.php', 'tests/src', 'tests/Functional', 'tests/Integration'];

	public function testUpsertsNameTheirUniqueKey(): void
	{
		$basePath = dirname(__DIR__, 3);
		$keys     = $this->uniqueKeys(require $basePath . '/static/dbstructure.config.php');
		$parser   = (new ParserFactory())->createForNewestSupportedVersion();
		$finder   = new NodeFinder();
		$errors   = [];
		$upserts  = 0;

		foreach (self::PATHS as $path) {
			$files = is_dir($basePath . '/' . $path) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basePath . '/' . $path)) : [new \SplFileInfo($basePath . '/' . $path)];
			foreach ($files as $file) {
				if ($file->getExtension() !== 'php') {
					continue;
				}

				$path = substr($file->getPathname(), strlen($basePath) + 1);
				$ast  = $parser->parse(file_get_contents($file->getPathname())) ?? [];

				foreach ($finder->find($ast, $this->isUpsert(...)) as $call) {
					/** @var Node\Expr\MethodCall|Node\Expr\StaticCall|Node\Expr\NullsafeMethodCall $call */
					++$upserts;
					$location = $path . ':' . $call->getStartLine();

					$table = $this->tableName($call->getArgs()[0]->value, $finder->findInstanceOf($ast, Node\PropertyItem::class));
					if ($table === null) {
						$errors[] = $location . ' table name is no string literal or $table_name property';
						continue;
					}

					if (!isset($keys[$table])) {
						continue;
					}

					$fields = $this->conflictFields($call);
					if ($fields === null) {
						$errors[] = $location . ' conflict fields are no array of string literals';
					} elseif ($fields === [] && count($keys[$table]) > 1) {
						$errors[] = $location . ' ' . $table . ' has more than one unique key, pass the fields of one';
					} elseif ($fields !== [] && !in_array($fields, $keys[$table], true)) {
						$errors[] = $location . ' ' . implode(', ', $fields) . ' is no unique key of ' . $table;
					}
				}
			}
		}

		self::assertGreaterThan(0, $upserts, 'No insert with INSERT_UPDATE found, the test is broken');
		self::assertSame([], $errors);
	}

	/**
	 * @param array<string, array{indexes?: array<string, string[]>}> $definition
	 *
	 * @return array<string, list<string[]>> Sorted fields of the primary and unique keys per table
	 */
	private function uniqueKeys(array $definition): array
	{
		$keys = [];
		foreach ($definition as $table => $structure) {
			foreach ($structure['indexes'] ?? [] as $name => $columns) {
				if ($name !== 'PRIMARY') {
					if (($columns[0] ?? '') !== 'UNIQUE') {
						continue;
					}
					$columns = array_slice($columns, 1);
				}

				$fields = array_map(fn (string $column): string => preg_replace('/\(\d+\)$/', '', $column), $columns);
				sort($fields);
				$keys[$table][] = $fields;
			}
		}

		return $keys;
	}

	private function isUpsert(Node $node): bool
	{
		if (!($node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\StaticCall || $node instanceof Node\Expr\NullsafeMethodCall)) {
			return false;
		}

		if (!$node->name instanceof Node\Identifier || $node->name->toLowerString() !== 'insert' || $node->isFirstClassCallable()) {
			return false;
		}

		$mode = $node->getArgs()[2]->value ?? null;
		if (!$mode instanceof Node\Expr\ClassConstFetch || !$mode->name instanceof Node\Identifier) {
			return false;
		}

		return in_array($mode->name->toString(), ['INSERT_UPDATE', 'Update'], true);
	}

	/**
	 * @param Node\PropertyItem[] $properties Properties of the file
	 */
	private function tableName(Node\Expr $table, array $properties): ?string
	{
		if ($table instanceof Node\Scalar\String_) {
			return $table->value;
		}

		if (!$table instanceof Node\Expr\StaticPropertyFetch || !$table->name instanceof Node\VarLikeIdentifier) {
			return null;
		}

		foreach ($properties as $property) {
			if ($property->name->toString() === $table->name->toString() && $property->default instanceof Node\Scalar\String_) {
				return $property->default->value;
			}
		}

		return null;
	}

	/**
	 * @return ?string[] Sorted fields, null if they can't be read statically
	 */
	private function conflictFields(Node\Expr\MethodCall|Node\Expr\StaticCall|Node\Expr\NullsafeMethodCall $call): ?array
	{
		$argument = $call->getArgs()[3]->value ?? null;
		if ($argument === null) {
			return [];
		}

		if (!$argument instanceof Node\Expr\Array_) {
			return null;
		}

		$fields = [];
		foreach ($argument->items as $item) {
			if (!$item?->value instanceof Node\Scalar\String_) {
				return null;
			}
			$fields[] = $item->value->value;
		}
		sort($fields);

		return $fields;
	}
}
