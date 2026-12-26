<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Core\Logger\Type;

use Friendica\Core\Logger\Type\ProfilerLogger;
use Friendica\Test\LoggerDataTrait;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ProfilerLoggerTest extends TestCase
{
	use LoggerDataTrait;

	private LoggerInterface&MockObject $logger;
	private Profiler&MockObject $profiler;

	protected function setUp(): void
	{
		parent::setUp();

		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->profiler = $this->createMock(Profiler::class);
	}

	/**
	 * Test if the profiler is profiling data
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testProfiling($function, $message, array $context): void
	{
		$logger = new ProfilerLogger($this->logger, $this->profiler);

		$this->logger->expects(self::once())->method($function)->with($message, $context);
		$this->profiler->expects(self::once())->method('startRecording')->with('file');
		$this->profiler->expects(self::once())->method('stopRecording');
		$logger->$function($message, $context);
	}

	/**
	 * Test the log() function
	 */
	public function testProfilingLog(): void
	{
		$logger = new ProfilerLogger($this->logger, $this->profiler);

		$this->logger->expects(self::once())->method('log')->with(LogLevel::WARNING, 'test', ['a' => 'context']);
		$this->profiler->expects(self::once())->method('startRecording')->with('file');
		$this->profiler->expects(self::once())->method('stopRecording');

		$logger->log(LogLevel::WARNING, 'test', ['a' => 'context']);
	}
}
