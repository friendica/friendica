<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired when connector settings are saved, to notify addons about the submitted request data.
 *
 * @internal
 */
final class ConnectorSettingsPostEvent extends AbstractEvent implements \Friendica\Contracts\Event\ConnectorSettingsPostEvent
{
	/**
	 * @internal
	 *
	 * @param array $request The submitted request data
	 */
	public function __construct(
		private readonly array $request,
	) {
		parent::__construct(self::NAME);
	}

	/**
	 * @return array The submitted request data
	 */
	public function getRequestArray(): array
	{
		return $this->request;
	}
}
