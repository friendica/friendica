<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Auth\TwoFactor\Exception;

use Exception;

class TrustedBrowserNotFoundException extends \RuntimeException
{
	public function __construct(string $message = '', ?Exception $previous = null)
	{
		parent::__construct($message, 404, $previous);
	}
}
