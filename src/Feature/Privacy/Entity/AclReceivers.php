<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Privacy\Entity;

use Friendica\Base\BaseEntity;

class AclReceivers extends BaseEntity
{
	public function __construct(protected array $allowContacts = [], protected array $allowCircles = [], protected array $denyContacts = [], protected array $denyCircles = []) {}

	public function isEmpty(): bool
	{
		return empty($this->allowContacts) && empty($this->allowCircles) && empty($this->denyContacts) && empty($this->denyCircles);
	}
}
