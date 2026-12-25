<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Contact;

use Friendica\Base\Config\Capability\IManageConfigValues;

class Header
{
	public function __construct(private readonly IManageConfigValues $config) {}

	/**
	 * Returns the Mastodon banner path relative to the Friendica folder.
	 *
	 * Ensures the existence of a leading slash.
	 *
	 * @return string
	 */
	public function getMastodonBannerPath(): string
	{
		return '/' . ltrim((string) $this->config->get('api', 'mastodon_banner'), '/');
	}
}
