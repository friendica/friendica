<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util\Database;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Database\Capability\IDatabasePlatform;
use Friendica\Database\Database;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Database\Definition\ViewDefinition;
use Friendica\Util\Profiler;
use Psr\Log\NullLogger;

/**
 * Database on top of RecordingPdo, without a server
 */
class RecordingDatabase extends Database
{
	public function __construct(IManageConfigValues $config, DbaDefinition $dbaDefinition, ViewDefinition $viewDefinition, IDatabasePlatform $platform, RecordingPdo $connection)
	{
		// The parent constructor connects to a server, so it is skipped on purpose
		$this->config         = $config;
		$this->dbaDefinition  = $dbaDefinition;
		$this->viewDefinition = $viewDefinition;
		$this->platform       = $platform;
		$this->logger         = new NullLogger();
		$this->profiler       = new Profiler($config);
		$this->connection     = $connection;
		$this->driver         = self::PDO;
		$this->connected      = true;
	}
}
