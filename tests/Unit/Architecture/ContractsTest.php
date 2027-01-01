<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Architecture;

use FilesystemIterator;
use Friendica\App\BaseURL;
use Friendica\Content\Item as ContentItem;
use Friendica\Contracts\Service as Contracts;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Service\Addon\AddonTemplates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * Friendica\Contracts is what addons and themes may depend on, so it holds no code
 */
class ContractsTest extends TestCase
{
	private const EVENTS   = 'Friendica\\Contracts\\Event\\';
	private const SERVICES = 'Friendica\\Contracts\\Service\\';

	/** Who in the core provides a service contract */
	private const PROVIDERS = [
		Contracts\BaseUrl::class        => BaseURL::class,
		Contracts\Config::class         => IManageConfigValues::class,
		Contracts\ContentItem::class    => ContentItem::class,
		Contracts\HttpClient::class     => ICanSendHttpRequests::class,
		Contracts\HttpResponse::class   => ICanHandleHttpResponses::class,
		Contracts\L10n::class           => L10n::class,
		Contracts\PersonalConfig::class => IManagePersonalConfigValues::class,
		Contracts\Templates::class      => AddonTemplates::class,
		Contracts\UserSession::class    => IHandleUserSessions::class,
	];

	/** @return array<string, array{0: class-string}> */
	public static function dataContracts(): array
	{
		$root      = dirname(__DIR__, 3) . '/src/Contracts';
		$contracts = [];

		/** @var SplFileInfo $file */
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
			$name = str_replace('/', '\\', substr($file->getPathname(), strlen($root) + 1, -strlen('.php')));

			$contracts[$name] = ['Friendica\\Contracts\\' . $name];
		}

		return $contracts;
	}

	/** @param class-string $contract */
	#[DataProvider('dataContracts')]
	public function testAContractIsAnInterfaceAnEnumOrAValueObject(string $contract): void
	{
		$reflection = new ReflectionClass($contract);

		$this->assertTrue(
			$reflection->isInterface() || $reflection->isEnum() || ($reflection->isFinal() && $reflection->isReadOnly()),
			$contract,
		);
	}

	/**
	 * Deptrac only knows the classes in src/, it doesn't report third party classes
	 *
	 * @param class-string $contract
	 */
	#[DataProvider('dataContracts')]
	public function testAContractUsesNoThirdPartyClass(string $contract): void
	{
		$foreign = [];

		foreach (\PhpToken::tokenize((string) file_get_contents((string) (new ReflectionClass($contract))->getFileName())) as $token) {
			$name = ltrim($token->text, '\\');

			if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && str_contains($name, '\\') && !preg_match('/^(Friendica\\\\Contracts|Psr)(\\\\|$)/', $name)) {
				$foreign[] = $name;
			}
		}

		$this->assertSame([], $foreign, $contract);
	}

	/** @return array<string, array{0: class-string}> */
	public static function dataEventContracts(): array
	{
		return array_filter(self::dataContracts(), static fn (array $contract): bool => str_starts_with($contract[0], self::EVENTS));
	}

	/** @param class-string $contract */
	#[DataProvider('dataEventContracts')]
	public function testAnEventContractIsImplementedByTheEventOfTheSameName(string $contract): void
	{
		$event = 'Friendica\\Event\\' . substr($contract, strlen(self::EVENTS));

		$this->assertTrue(is_subclass_of($event, $contract), $event);
	}

	/** @return array<string, array{0: class-string}> */
	public static function dataServiceContracts(): array
	{
		return array_filter(self::dataContracts(), static fn (array $contract): bool => str_starts_with($contract[0], self::SERVICES));
	}

	/** @param class-string $contract */
	#[DataProvider('dataServiceContracts')]
	public function testAServiceContractIsProvidedByTheCore(string $contract): void
	{
		$this->assertArrayHasKey($contract, self::PROVIDERS, 'Name the class or interface of the core that provides it');
		$this->assertTrue(is_subclass_of(self::PROVIDERS[$contract], $contract), self::PROVIDERS[$contract]);
	}
}
