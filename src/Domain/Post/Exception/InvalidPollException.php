<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Domain\Post\Exception;

/**
 * The data of a new or edited poll isn't valid. The message is translated and can be shown to the user.
 */
class InvalidPollException extends \DomainException
{
	public function __construct(string $message = '', ?\Throwable $previous = null)
	{
		parent::__construct($message, 422, $previous);
	}
}
