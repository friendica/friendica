<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util;

use Psr\Log\AbstractLogger;

/**
 * Keeps all records in memory
 */
final class RecordingLogger extends AbstractLogger
{
	/** @var array{level: string, message: string, context: array}[] */
	public array $records = [];

	public function log($level, string|\Stringable $message, array $context = []): void
	{
		$this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
	}
}
