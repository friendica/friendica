<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * Fired when connector settings are saved, to notify addons about the submitted request data.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface ConnectorSettingsPostEvent
{
	final public const NAME = 'friendica.data.connector_settings_post';

	/** @return array<string, mixed> the submitted form */
	public function getRequestArray(): array;
}
