<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired before a URL is probed.
 *
 * Can be used by addons to replace the URL of a page with a URL that can be
 * probed, e.g. the URL of a feed that isn't linked on the page.
 *
 * @internal
 */
final class ProbeUrlEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.probe_url';

	/**
	 * @internal
	 */
	public function __construct(
		private string $url,
	) {
		parent::__construct(self::NAME);
	}

	public function getUrl(): string
	{
		return $this->url;
	}

	public function setUrl(string $url): void
	{
		$this->url = $url;
	}
}
