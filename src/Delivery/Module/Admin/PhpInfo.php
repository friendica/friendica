<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Admin;

use Friendica\Base\System\System;
use Friendica\Delivery\Module\BaseAdmin;

class PhpInfo extends BaseAdmin
{
	protected function rawContent(array $request = []): never
	{
		self::checkAdminAccess();

		self::checkFormSecurityTokenForbiddenOnError('phpinfo', 't');

		phpinfo();
		System::exit();
	}
}
