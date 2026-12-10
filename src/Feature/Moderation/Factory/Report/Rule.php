<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Moderation\Factory\Report;

use Friendica\Base\Capabilities\ICanCreateFromTableRow;

class Rule extends \Friendica\Base\BaseFactory implements ICanCreateFromTableRow
{
	public function createFromTableRow(array $row): \Friendica\Feature\Moderation\Entity\Report\Rule
	{
		return new \Friendica\Feature\Moderation\Entity\Report\Rule(
			$row['line-id'],
			$row['text'],
		);
	}
}
