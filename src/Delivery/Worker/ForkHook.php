<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Hooks\Hook;

class ForkHook
{
	public static function execute($name, $hook, $data)
	{
		Hook::callSingle($name, $hook, $data);
	}
}
