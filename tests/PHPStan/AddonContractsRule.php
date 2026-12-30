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
	private const FORBIDDEN_FUNCTIONS = '/^(apache_request_headers|filter_input|filter_input_array|getallheaders|header|header_remove|http_response_code|setcookie|setrawcookie|session_\w+)$/';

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

			$error = $this->checkConstant($constant->name, $scope, $addonPath);
			if ($error !== null) {
				$errors[] = $this->error($error, 'friendica.addonCoreConstant', $constant->getStartLine());
			}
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

		return array_merge(array_values($classErrors), $functionErrors, $errors);
	}

	/**
	 * @return array{string, string}|null message and identifier
	 */
	private function checkClass(string $class, string $addonPath): ?array
	{
		// The namespace itself can be imported as a whole
		if ($class === 'Friendica\\Contracts' || str_starts_with($class, 'Friendica\\Contracts\\')) {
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

		// A polyfill of a library must not hide that PHP brings the class itself, only the running PHP knows that
		// @phpstan-ignore phpstanApi.runtimeReflection
		if ((class_exists($class, false) || interface_exists($class, false)) && (new \ReflectionClass($class))->isInternal()) {
			return null;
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

		if (in_array($name->toLowerString(), get_defined_functions()['internal'], true)) {
			return null;
		}

		$function = $this->reflectionProvider->getFunction($name, null);
		if (!$this->belongsToTheCore($function->getFileName(), $addonPath)) {
			return null;
		}

		return ['must not call ' . $function->getName() . '(), it is no function of the addon or of PHP.', 'friendica.addonCoreFunction'];
	}

	/**
	 * @return string|null the message
	 */
	private function checkConstant(Name $name, Scope $scope, string $addonPath): ?string
	{
		// PHP and its extensions, even if a polyfill declares the constant too
		$constants = get_defined_constants(true);
		unset($constants['user']);
		if (array_key_exists($name->toString(), array_merge(...array_values($constants)))) {
			return null;
		}

		if (!$this->reflectionProvider->hasConstant($name, $scope)) {
			return null;
		}

		$constant = $this->reflectionProvider->getConstant($name, $scope);
		// Without a file the constant has been defined by the running analysis, which loads the core
		if ($constant->getFileName() !== null && !$this->belongsToTheCore($constant->getFileName(), $addonPath)) {
			return null;
		}

		return 'must not use the constant ' . $constant->getName() . ' of the core.';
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
		// An addon may have a folder named addon itself, so every match is a candidate
		preg_match_all('#/addon/[^/]+(?=/)#', $file, $matches, PREG_OFFSET_CAPTURE);

		foreach ($matches[0] as [$match, $offset]) {
			$path = substr($file, 0, $offset + strlen($match));
			if (is_file($path . '/bootstrap.php')) {
				return (string) realpath($path);
			}
		}

		return null;
	}

	private function error(string $message, string $identifier, int $line): IdentifierRuleError
	{
		return RuleErrorBuilder::message('Addons with a bootstrap.php ' . $message)
			->identifier($identifier)
			->line($line)
			->build();
	}
}
