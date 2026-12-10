<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Privacy\Entity;

use Friendica\Base\BaseEntity;

class AddressedReceivers extends BaseEntity
{
	public function __construct(protected array $to = [], protected array $cc = [], protected array $bcc = [], protected array $audience = [], protected array $attributed = []) {}

	public function isEmpty(): bool
	{
		return empty($this->to) && empty($this->cc) && empty($this->bcc) && empty($this->audience) && empty($this->attributed);
	}
}
