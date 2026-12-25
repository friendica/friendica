<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\Capabilities;

use Friendica\Base\BaseEntity;

interface ICanCreateFromTableRow
{
	/**
	 * Returns the corresponding Entity given a table row record
	 *
	 * @param array $row
	 * @return BaseEntity
	 */
	public function createFromTableRow(array $row);
}
