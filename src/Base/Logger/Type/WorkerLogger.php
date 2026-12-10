<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\Logger\Type;

use Friendica\Base\Logger\Capability\DefaultContextLogger;
use Friendica\Base\Logger\Exception\LoggerException;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Stringable;

/**
 * A Logger for specific worker tasks, which adds a worker id to it.
 * Uses the decorator pattern (https://en.wikipedia.org/wiki/Decorator_pattern)
 */
class WorkerLogger implements LoggerInterface, DefaultContextLogger
{
	/** @var int Length of the unique worker id */
	public const WORKER_ID_LENGTH = 7;

	/**
	 * @var string the current worker ID
	 */
	private $workerId;

	/**
	 * @var string The called function name
	 */
	private $functionName;

	private array $defaultContext = [];

	/**
	 * @param LoggerInterface $logger       The logger for worker entries
	 *
	 * @throws LoggerException
	 */
	public function __construct(private readonly LoggerInterface $logger)
	{
		try {
			$this->workerId = Strings::getRandomHex(self::WORKER_ID_LENGTH);
		} catch (\Exception $exception) {
			throw new LoggerException('Cannot generate random Hex.', $exception);
		}

		$this->defaultContext = [
			'worker_id'  => $this->workerId,
			'worker_cmd' => null,
		];
	}

	/**
	 * @return array The old context that will be replaced with the new context
	 */
	public function replaceDefaultContext(array $defaultContext): array
	{
		$oldContext           = $this->defaultContext;
		$this->defaultContext = $defaultContext;

		return $oldContext;
	}

	/**
	 * Sets the function name for additional logging
	 *
	 * @param string $functionName
	 *
	 * @throws LoggerException
	 */
	public function setFunctionName(string $functionName)
	{
		$this->functionName = $functionName;
		try {
			$this->workerId = Strings::getRandomHex(self::WORKER_ID_LENGTH);
		} catch (\Exception $exception) {
			throw new LoggerException('Cannot generate random Hex.', $exception);
		}

		$this->defaultContext = [
			'worker_id'  => $this->workerId,
			'worker_cmd' => $this->functionName,
		];
	}

	/**
	 * Adds the default context for each log entry
	 */
	private function addDefaultContext(array $context): array
	{
		return $context + $this->defaultContext;
	}

	/**
	 * Returns the worker ID
	 *
	 * @return string
	 */
	public function getWorkerId(): string
	{
		return $this->workerId;
	}

	/**
	 * System is unusable.
	 *
	 * @return void
	 */
	public function emergency(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->emergency($message, $context);
	}

	/**
	 * Action must be taken immediately.
	 *
	 * Example: Entire website down, database unavailable, etc. This should
	 * trigger the SMS alerts and wake you up.
	 *
	 * @return void
	 */
	public function alert(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->alert($message, $context);
	}

	/**
	 * Critical conditions.
	 *
	 * Example: Application component unavailable, unexpected exception.
	 *
	 * @return void
	 */
	public function critical(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->critical($message, $context);
	}

	/**
	 * Runtime errors that do not require immediate action but should typically
	 * be logged and monitored.
	 *
	 * @return void
	 */
	public function error(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->error($message, $context);
	}

	/**
	 * Exceptional occurrences that are not errors.
	 *
	 * Example: Use of deprecated APIs, poor use of an API, undesirable things
	 * that are not necessarily wrong.
	 *
	 * @return void
	 */
	public function warning(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->warning($message, $context);
	}

	/**
	 * Normal but significant events.
	 *
	 * @return void
	 */
	public function notice(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->notice($message, $context);
	}

	/**
	 * Interesting events.
	 *
	 * Example: User logs in, SQL logs.
	 *
	 * @return void
	 */
	public function info(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->info($message, $context);
	}

	/**
	 * Detailed debug information.
	 *
	 * @return void
	 */
	public function debug(string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->debug($message, $context);
	}

	/**
	 * Logs with an arbitrary level.
	 *
	 * @param mixed $level
	 *
	 * @return void
	 */
	public function log($level, string|Stringable $message, array $context = [])
	{
		$context = $this->addDefaultContext($context);
		$this->logger->log($level, $message, $context);
	}
}
