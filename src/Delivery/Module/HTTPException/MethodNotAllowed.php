<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\HTTPException;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Network\HTTPException\MethodNotAllowedException;

class MethodNotAllowed extends BaseModule
{
	protected function content(array $request = []): string
	{
		throw new MethodNotAllowedException($this->t('Method Not Allowed.'));
	}
}
