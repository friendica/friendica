<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * @internal Proof of concept, no BC promise yet
 */
interface ConnectorSettingsPostEvent
{
	public const NAME = 'friendica.data.connector_settings_post';

	/** @return array<string, mixed> the submitted form */
	public function getRequestArray(): array;
}
