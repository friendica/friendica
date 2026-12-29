<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired before a media with an embeddable player is displayed.
 *
 * Can be used by addons to block players that can't be used on other sites, or
 * to allow a player that is blocked by default. Media with a blocked player is
 * displayed with a link to its page.
 *
 * @internal
 */
final class BlockPlayerEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.block_player';

	/**
	 * @internal
	 */
	public function __construct(
		private readonly string $url,
		private readonly string $playerUrl,
		private readonly string $embedHtml,
		private bool $blocked,
	) {
		parent::__construct(self::NAME);
	}

	public function getUrl(): string
	{
		return $this->url;
	}

	public function getPlayerUrl(): string
	{
		return $this->playerUrl;
	}

	public function getEmbedHtml(): string
	{
		return $this->embedHtml;
	}

	public function isBlocked(): bool
	{
		return $this->blocked;
	}

	public function setBlocked(bool $blocked): void
	{
		$this->blocked = $blocked;
	}
}
