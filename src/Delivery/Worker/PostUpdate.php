<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Delivery\Maintenance\PostUpdate as DatabasePostUpdate;

class PostUpdate
{
	public static function execute()
	{
		DatabasePostUpdate::update();
	}
}
