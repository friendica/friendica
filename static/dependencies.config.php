<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * The configuration defines "complex" dependencies inside Friendica
 * So this classes shouldn't be simple or their dependencies are already defined here.
 *
 * This kind of dependencies are NOT required to be defined here:
 *   - $a = new ClassA(new ClassB());
 *   - $a = new ClassA();
 *   - $a = new ClassA(Configuration $configuration);
 *
 * This kind of dependencies SHOULD be defined here:
 *   - $a = new ClassA();
 *     $b = $a->create();
 *
 *   - $a = new ClassA($creationPassedVariable);
 *
 * @link https://r.je/dice
 */

use Dice\Dice;

/**
 * @param string $basepath The base path of the Friendica installation without trailing slash
 */
return (fn (string $basepath, array $getVars, array $serverVars, array $cookieVars): array => [
	'*' => [
		// marks all class result as shared for other creations, so there's just
		// one instance for the whole execution
		'shared' => true,
	],
	// Inherited by every module, so BaseModule doesn't need DI:: for modules that don't pass the dispatcher on.
	// Keep it before rules for module subclasses, Dice merges a rule with its parent rule when the rule is added.
	\Friendica\Delivery\Module\BaseModule::class => [
		'call' => [
			['setEventDispatcher', [[Dice::INSTANCE => \Psr\EventDispatcher\EventDispatcherInterface::class]]],
		],
	],
	\Friendica\Base\Addon\AddonHelper::class => [
		'instanceOf' => \Friendica\Base\Addon\AddonManager::class,
	],
	\Friendica\Base\Addon\AddonFactory::class => [
		'constructParams' => [
			$basepath . '/addon',
		],
	],
	\Friendica\Delivery\Theme\ThemeHelper::class => [
		'instanceOf'      => \Friendica\Delivery\Theme\ThemeManager::class,
		'constructParams' => [
			[Dice::INSTANCE => Dice::SELF],
		],
	],
	\Friendica\Delivery\Theme\ThemeFactory::class => [
		'constructParams' => [
			$basepath . '/view/theme',
		],
	],
	\Friendica\Base\Util\BasePath::class => [
		'constructParams' => [
			$basepath,
			$serverVars,
		],
	],
	\Friendica\Base\Hooks\Model\DiceInstanceManager::class => [
		'constructParams' => [
			[Dice::INSTANCE => Dice::SELF],
		],
	],
	\Friendica\Base\Hooks\Util\StrategiesFileManager::class => [
		'constructParams' => [
			$basepath,
		],
		'call' => [
			['loadConfig'],
		],
	],
	\Friendica\Base\Hooks\Capability\ICanRegisterStrategies::class => [
		'instanceOf'      => \Friendica\Base\Hooks\Model\DiceInstanceManager::class,
		'constructParams' => [
			[Dice::INSTANCE => Dice::SELF],
		],
	],
	\Friendica\Base\App\AppHelper::class => [
		'instanceOf' => \Friendica\Base\App\AppLegacy::class,
	],
	\Friendica\Base\Hooks\Capability\ICanCreateInstances::class => [
		'instanceOf'      => \Friendica\Base\Hooks\Model\DiceInstanceManager::class,
		'constructParams' => [
			[Dice::INSTANCE => Dice::SELF],
		],
	],
	\Friendica\Base\Config\Util\ConfigFileManager::class => [
		'instanceOf' => \Friendica\Base\Config\Factory\Config::class,
		'call'       => [
			['createConfigFileManager', [
				$basepath,
				$basepath . '/addon',
				$serverVars,
			], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Config\ValueObject\Cache::class => [
		'instanceOf' => \Friendica\Base\Config\Factory\Config::class,
		'call'       => [
			['createCache', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\App\Mode::class => [
		'call' => [
			['determineRunMode', [true, $serverVars], Dice::CHAIN_CALL],
			['determine', [
				$basepath,
			], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Config\Capability\IManageConfigValues::class => [
		'instanceOf'      => \Friendica\Base\Config\Model\DatabaseConfig::class,
		'constructParams' => [
			$serverVars,
		],
	],
	\Friendica\Base\PConfig\Capability\IManagePersonalConfigValues::class => [
		'instanceOf' => \Friendica\Base\PConfig\Factory\PConfig::class,
		'call'       => [
			['create', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Database\Definition\DbaDefinition::class => [
		'constructParams' => [
			$basepath,
		],
		'call' => [
			['load', [false], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Database\Definition\ViewDefinition::class => [
		'constructParams' => [
			$basepath,
		],
		'call' => [
			['load', [false], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Database\Database::class => [
		'constructParams' => [
			[Dice::INSTANCE => \Friendica\Base\Config\Model\ReadOnlyFileConfig::class],
		],
	],
	\Friendica\Base\Database\Capability\IDatabasePlatform::class => [
		'instanceOf' => \Friendica\Base\Database\Platform\MySqlPlatform::class,
	],
	\Friendica\Base\App\BaseURL::class => [
		'constructParams' => [
			$serverVars,
		],
	],
	'$hostname' => [
		'instanceOf'      => \Friendica\Base\App\BaseURL::class,
		'constructParams' => [
			$serverVars,
		],
		'call' => [
			['getHost', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Cache\Type\AbstractCache::class => [
		'constructParams' => [
			[Dice::INSTANCE => '$hostname'],
		],
	],
	\Friendica\Delivery\Http\Page::class => [
		'constructParams' => [
			$basepath,
		],
	],
	\Psr\Log\LoggerInterface::class => [
		'shared'     => false, // LoggerManager::getLogger() will return a shared instance
		'instanceOf' => \Friendica\Base\Logger\LoggerManager::class,
		'call'       => [
			['getLogger', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Logger\LoggerManager::class => [
		'substitutions' => [
			\Friendica\Base\Logger\Factory\LoggerFactory::class => \Friendica\Base\Logger\Factory\DelegatingLoggerFactory::class,
		],
	],
	\Friendica\Base\Logger\Factory\LoggerFactory::class => [
		'instanceOf' => \Friendica\Base\Logger\Factory\DelegatingLoggerFactory::class,
		'call'       => [
			['registerFactory', ['stream', [Dice::INSTANCE => '$StreamLoggerFactory']]],
			['registerFactory', ['syslog', [Dice::INSTANCE => '$SyslogLoggerFactory']]],
		],
	],
	'$StreamLoggerFactory' => [
		'instanceOf'    => \Friendica\Base\Logger\Factory\StreamLoggerFactory::class,
		'substitutions' => [
			\Friendica\Base\Logger\Util\FileSystemUtil::class => \Friendica\Base\Logger\Util\FileSystem::class,
		],
	],
	'$SyslogLoggerFactory' => [
		'instanceOf' => \Friendica\Base\Logger\Factory\SyslogLoggerFactory::class,
	],
	\Psr\EventDispatcher\EventDispatcherInterface::class => [
		'instanceOf' => \Friendica\Base\Event\EventDispatcher::class,
	],
	\Friendica\Base\Logger\Capability\IHaveCallIntrospections::class => [
		'instanceOf'      => \Friendica\Base\Logger\Util\Introspection::class,
		'constructParams' => [
			\Friendica\Base\Logger\Capability\IHaveCallIntrospections::IGNORE_CLASS_LIST,
		],
	],
	\Friendica\Base\Cache\Capability\ICanCache::class => [
		'instanceOf' => \Friendica\Base\Cache\Factory\Cache::class,
		'call'       => [
			['createLocal', [], Dice::CHAIN_CALL],
		],
	],
	'$distributedCache' => [
		'instanceOf' => \Friendica\Base\Cache\Factory\Cache::class,
		'call'       => [
			['createDistributed', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Cache\Capability\ICanCacheInMemory::class => [
		'instanceOf' => \Friendica\Base\Cache\Factory\Cache::class,
		'call'       => [
			['createLocal', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Lock\Capability\ICanLock::class => [
		'instanceOf' => \Friendica\Base\Lock\Factory\Lock::class,
		'call'       => [
			['create', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\App\Arguments::class => [
		'instanceOf' => \Friendica\Base\App\Arguments::class,
		'call'       => [
			['determine', [$serverVars, $getVars], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\System\System::class => [
		'constructParams' => [
			$basepath,
		],
	],
	\Friendica\Delivery\Http\Router::class => [
		'constructParams' => [
			$serverVars,
			__DIR__ . '/routes.config.php',
			null,
		],
	],
	\Friendica\Base\L10n\L10n::class => [
		'constructParams' => [
			$serverVars, $getVars,
		],
	],
	\Friendica\Base\Session\Capability\IHandleSessions::class => [
		'instanceOf' => \Friendica\Domain\User\Session\SessionFactory::class,
		'call'       => [
			['create', [$serverVars], Dice::CHAIN_CALL],
			['start', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Session\Capability\IHandleUserSessions::class => [
		'instanceOf' => \Friendica\Domain\User\Session\UserSession::class,
	],
	\Friendica\Feature\Auth\Cookie::class => [
		'constructParams' => [
			$cookieVars,
		],
	],
	\Friendica\Base\Storage\Capability\ICanWriteToStorage::class => [
		'instanceOf' => \Friendica\Base\Storage\Repository\StorageManager::class,
		'call'       => [
			['getBackend', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\KeyValueStorage\Capability\IManageKeyValuePairs::class => [
		'instanceOf' => \Friendica\Base\KeyValueStorage\Factory\KeyValueStorage::class,
		'call'       => [
			['create', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests::class => [
		'instanceOf' => \Friendica\Base\Network\HTTPClient\Factory\HttpClient::class,
		'call'       => [
			['createClient', [], Dice::CHAIN_CALL],
		],
	],
	\Friendica\Base\Logger\Parsed\ParsedLogIterator::class => [
		'constructParams' => [
			[Dice::INSTANCE => \Friendica\Base\Util\ReversedFileReader::class],
		],
	],
	\Friendica\Base\Queue\Repository\Process::class => [
		'constructParams' => [
			$serverVars,
		],
	],
	\Friendica\Base\App\Request::class => [
		'constructParams' => [
			$serverVars,
		],
	],
	\Psr\Clock\ClockInterface::class => [
		'instanceOf' => \Friendica\Base\Util\Clock\SystemClock::class,
	],
	\Friendica\Delivery\Module\Special\HTTPException::class => [
		'constructParams' => [
			$serverVars,
		],
	],
	\Friendica\Delivery\Module\Api\ApiResponse::class => [
		'constructParams' => [
			$serverVars,
			$getVars['callback'] ?? '',
		],
	],
	\Friendica\Base\Util\IPasswordExposedChecker::class => [
		'instanceOf' => \Friendica\Base\Util\HibpPasswordExposedChecker::class,
	],
])(
	dirname(__FILE__, 2),
	$_GET,
	$_SERVER,
	$_COOKIE
);
