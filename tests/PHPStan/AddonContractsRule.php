<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Checks the limits of an addon with a bootstrap.php, see doc/en/developer/addon-architecture.md
 *
 * @implements Rule<FileNode>
 */
final readonly class AddonContractsRule implements Rule
{
	/** Composer package => namespace of the third-party interfaces an addon may use */
	public const RELEASED_PACKAGES = [
		'psr/clock'     => 'Psr\\Clock\\',
		'psr/container' => 'Psr\\Container\\',
		'psr/log'       => 'Psr\\Log\\',
	];

	private const SUPERGLOBALS = ['GLOBALS', '_COOKIE', '_ENV', '_FILES', '_GET', '_POST', '_REQUEST', '_SERVER', '_SESSION'];

	/** Functions that work on the request or the response behind the back of the addon system */
	private const FORBIDDEN_FUNCTIONS = '/^(header|header_remove|http_response_code|setcookie|setrawcookie|session_\w+)$/';

	public function __construct(private ReflectionProvider $reflectionProvider) {}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$addonPath = $this->getBootstrapAddonPath($scope->getFile());
		if ($addonPath === null) {
			return [];
		}

		$finder = new NodeFinder();
		$nodes  = $node->getNodes();

		$errors = $classErrors = $functionErrors = [];

		// Names of functions and constants are no class names
		$noClassNames = [];

		foreach ($finder->findInstanceOf($nodes, Expr\ConstFetch::class) as $constant) {
			$noClassNames[spl_object_id($constant->name)] = true;
		}

		foreach ($finder->findInstanceOf($nodes, Expr\FuncCall::class) as $call) {
			if (!$call->name instanceof Name) {
				continue;
			}

			$noClassNames[spl_object_id($call->name)] = true;

			$error = $this->checkFunction($call->name, $addonPath);
			if ($error !== null) {
				$functionErrors[] = $this->error($error[0], $error[1], $call->getStartLine());
			}
		}

		// Only the first use of a class per file, so one comment covers a gap that is known
		foreach ($finder->findInstanceOf($nodes, Name::class) as $name) {
			$class = $name->toString();

			if (isset($classErrors[$class]) || isset($noClassNames[spl_object_id($name)])) {
				continue;
			}

			$error = $this->checkClass($class, $addonPath);
			if ($error !== null) {
				$classErrors[$class] = $this->error($error[0], $error[1], $name->getStartLine());
			}
		}

		foreach ($finder->findInstanceOf($nodes, Expr\Variable::class) as $variable) {
			if (is_string($variable->name) && in_array($variable->name, self::SUPERGLOBALS, true)) {
				$errors[] = $this->error('must not use $' . $variable->name . '.', 'friendica.addonSuperglobals', $variable->getStartLine());
			}
		}

		foreach ($finder->findInstanceOf($nodes, Node\Stmt\Global_::class) as $global) {
			$errors[] = $this->error('must not use the global keyword.', 'friendica.addonSuperglobals', $global->getStartLine());
		}

		foreach ($finder->findInstanceOf($nodes, Expr\Exit_::class) as $exit) {
			$errors[] = $this->error('must not use exit or die.', 'friendica.addonForbiddenCall', $exit->getStartLine());
		}

		$errors = array_merge(array_values($classErrors), $functionErrors, $errors);

		return $errors;
	}

	/**
	 * @return array{string, string}|null message and identifier
	 */
	private function checkClass(string $class, string $addonPath): ?array
	{
		if (str_starts_with($class, 'Friendica\\Contracts\\')) {
			return null;
		}

		if (str_starts_with($class, 'Friendica\\')) {
			return ['may only use Friendica\\Contracts, not ' . $class . '.', 'friendica.addonContracts'];
		}

		foreach (self::RELEASED_PACKAGES as $namespace) {
			if (str_starts_with($class, $namespace)) {
				return null;
			}
		}

		if (!$this->reflectionProvider->hasClass($class) || !$this->belongsToTheCore($this->reflectionProvider->getClass($class)->getFileName(), $addonPath)) {
			return null;
		}

		return ['may only use the released third-party interfaces, not ' . $class . '.', 'friendica.addonThirdParty'];
	}

	/**
	 * @return array{string, string}|null message and identifier
	 */
	private function checkFunction(Name $name, string $addonPath): ?array
	{
		// An unqualified name in a namespace means the function of the namespace, if there is one
		$namespacedName = $name->getAttribute('namespacedName');
		if ($namespacedName instanceof Name && $this->reflectionProvider->hasFunction($namespacedName, null)) {
			$name = $namespacedName;
		}

		if (preg_match(self::FORBIDDEN_FUNCTIONS, $name->toLowerString()) === 1) {
			return ['must not call ' . $name->toLowerString() . '().', 'friendica.addonForbiddenCall'];
		}

		if (!$this->reflectionProvider->hasFunction($name, null)) {
			return null;
		}

		$function = $this->reflectionProvider->getFunction($name, null);
		if (!$this->belongsToTheCore($function->getFileName(), $addonPath)) {
			return null;
		}

		return ['must not call ' . $function->getName() . '(), it is no function of the addon or of PHP.', 'friendica.addonCoreFunction'];
	}

	/**
	 * True for a file of Friendica or its libraries. PHP and its extensions have no file.
	 */
	private function belongsToTheCore(?string $file, string $addonPath): bool
	{
		if ($file === null) {
			return false;
		}

		$file = (string) realpath($file);

		return str_starts_with($file, dirname(__DIR__, 2) . '/') && !str_starts_with($file, $addonPath . '/');
	}

	private function getBootstrapAddonPath(string $file): ?string
	{
		if (preg_match('#^(.*/addon/[^/]+)/#', $file, $matches) !== 1 || !is_file($matches[1] . '/bootstrap.php')) {
			return null;
		}

		return (string) realpath($matches[1]);
	}

	private function error(string $message, string $identifier, int $line): IdentifierRuleError
	{
		return RuleErrorBuilder::message('Addons with a bootstrap.php ' . $message)
			->identifier($identifier)
			->line($line)
			->build();
	}
}
