<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Relationship\FriendSuggest\Exception;

class FriendSuggestNotFoundException extends \OutOfBoundsException
{
	public function __construct($message = '', ?\Throwable $previous = null)
	{
		parent::__construct($message, 404, $previous);
	}
}
