<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Domain\Post\Exception;

/**
 * The poll doesn't exist or isn't visible to the user
 */
class PollNotFoundException extends \OutOfBoundsException
{
	public function __construct(string $message = '', ?\Throwable $previous = null)
	{
		parent::__construct($message, 404, $previous);
	}
}
