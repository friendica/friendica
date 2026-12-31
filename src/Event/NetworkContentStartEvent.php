<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * This event is fired when the network timeline starts being rendered.
 *
 * @internal
 */
final class NetworkContentStartEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.network_content_start';

	/**
	 * @internal
	 *
	 * @param string $query
	 */
	public function __construct(private readonly string $query)
	{
		parent::__construct(self::NAME);
	}

	public function getQuery(): string
	{
		return $this->query;
	}
}
