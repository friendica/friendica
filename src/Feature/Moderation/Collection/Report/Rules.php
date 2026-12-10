<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Moderation\Collection\Report;

class Rules extends \Friendica\Base\BaseCollection
{
	/**
	 * @return \Friendica\Feature\Moderation\Entity\Report\Rule
	 */
	public function current(): \Friendica\Feature\Moderation\Entity\Report\Rule
	{
		return parent::current();
	}
}
