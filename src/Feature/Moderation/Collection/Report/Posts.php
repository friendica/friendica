<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Moderation\Collection\Report;

class Posts extends \Friendica\Base\BaseCollection
{
	/**
	 * @return \Friendica\Feature\Moderation\Entity\Report\Post
	 */
	public function current(): \Friendica\Feature\Moderation\Entity\Report\Post
	{
		return parent::current();
	}
}
