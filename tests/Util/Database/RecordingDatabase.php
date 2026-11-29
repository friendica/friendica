<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util\Database;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Database\Definition\ViewDefinition;
use Friendica\Util\Profiler;
use PDO;
use Psr\Log\NullLogger;

/**
 * Database without a server that records every statement passed to p()
 *
 * Every statement succeeds and returns no rows.
 */
class RecordingDatabase extends Database
{
	/** @var array{0: string, 1: array}[] */
	public array $statements = [];

	public function __construct(IManageConfigValues $config, DbaDefinition $dbaDefinition, ViewDefinition $viewDefinition, PDO $connection)
	{
		// The parent constructor connects to a server, so it is skipped on purpose
		$this->config         = $config;
		$this->dbaDefinition  = $dbaDefinition;
		$this->viewDefinition = $viewDefinition;
		$this->logger         = new NullLogger();
		$this->profiler       = new Profiler($config);
		$this->connection     = $connection;
		$this->driver         = self::PDO;
		$this->connected      = true;
	}

	/**
	 * @inheritDoc
	 */
	public function p(string $sql)
	{
		$this->statements[] = [$sql, array_values(DBA::getParam(func_get_args()))];

		return true;
	}
}
