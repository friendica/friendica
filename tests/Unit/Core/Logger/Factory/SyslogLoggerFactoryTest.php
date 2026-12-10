<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Logger\Factory;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Logger\Capability\IHaveCallIntrospections;
use Friendica\Base\Logger\Capability\LogChannel;
use Friendica\Base\Logger\Exception\LogLevelException;
use Friendica\Base\Logger\Factory\SyslogLoggerFactory;
use Friendica\Base\Logger\Type\SyslogLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

class SyslogLoggerFactoryTest extends TestCase
{
	public function testCreateLoggerReturnsPsrLogger(): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnMap([
			['system', 'syslog_flags', null, SyslogLogger::DEFAULT_FLAGS],
			['system', 'syslog_facility', null, SyslogLogger::DEFAULT_FACILITY],
		]);

		$factory = new SyslogLoggerFactory(
			$config,
			$this->createStub(IHaveCallIntrospections::class),
		);

		$this->assertInstanceOf( // @phpstan-ignore method.alreadyNarrowedType
			LoggerInterface::class,
			$factory->createLogger(LogLevel::DEBUG, LogChannel::DEFAULT),
		);
	}

	public function testCreateLoggerWithInvalidLoglevelThrowsException(): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnMap([
			['system', 'syslog_flags', null, SyslogLogger::DEFAULT_FLAGS],
			['system', 'syslog_facility', null, SyslogLogger::DEFAULT_FACILITY],
		]);

		$factory = new SyslogLoggerFactory(
			$config,
			$this->createStub(IHaveCallIntrospections::class),
		);

		$this->expectException(LogLevelException::class);
		$this->expectExceptionMessage('The log level "unsupported-loglevel" is not supported by "Friendica\Base\Logger\Type\SyslogLogger".');

		$factory->createLogger('unsupported-loglevel', LogChannel::DEFAULT);
	}
}
