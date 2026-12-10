<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Server\Collection;

class UserGServers extends \Friendica\Base\BaseCollection
{
	public function current(): \Friendica\Domain\Server\Entity\UserGServer
	{
		return parent::current();
	}
}
