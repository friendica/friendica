<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * An addon with a bootstrap.php may use nothing of the core but Friendica\Contracts
 *
 * @implements Rule<FileNode>
 */
final class AddonContractsRule implements Rule
{
	public function getNodeType(): string
	{
		return FileNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->belongsToABootstrapAddon($scope->getFile())) {
			return [];
		}

		$errors = [];

		// only the first use of a class per file, so one comment covers a gap that is known
		foreach ((new NodeFinder())->findInstanceOf($node->getNodes(), Name::class) as $name) {
			$class = $name->toString();

			if (isset($errors[$class]) || !str_starts_with($class, 'Friendica\\') || str_starts_with($class, 'Friendica\\Contracts\\')) {
				continue;
			}

			$errors[$class] = RuleErrorBuilder::message(sprintf('Addons with a bootstrap.php may only use Friendica\\Contracts, not %s.', $class))
				->identifier('friendica.addonContracts')
				->line($name->getStartLine())
				->build();
		}

		return array_values($errors);
	}

	private function belongsToABootstrapAddon(string $file): bool
	{
		return preg_match('#^(.*/addon/[^/]+)/#', $file, $matches) === 1 && is_file($matches[1] . '/bootstrap.php');
	}
}
