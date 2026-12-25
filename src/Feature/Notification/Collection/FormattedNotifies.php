<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Notification\Collection;

use Friendica\Base\BaseCollection;
use Friendica\Feature\Notification\ValueObject;

/**
 * @deprecated 2022.05 Use \Friendica\Feature\Notification\Collection\FormattedNotifications instead
 */
class FormattedNotifies extends BaseCollection
{
	/**
	 * @return ValueObject\FormattedNotify
	 */
	public function current(): ValueObject\FormattedNotify
	{
		return parent::current();
	}
}
