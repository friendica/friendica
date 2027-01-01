<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\App\BaseURL;

/**
 * The URLs of the pages that are rendered with a theme.
 */
final readonly class ThemeUrls
{
	public function __construct(private BaseURL $baseUrl) {}

	public function getHome(string $nickname): string
	{
		return $this->baseUrl . '/~' . rawurlencode($nickname);
	}

	/**
	 * @param string $url URL of the first page
	 */
	public function getPage(string $url, int $page): string
	{
		return $page > 1 ? $url . '?page=' . $page : $url;
	}

	public function getDay(string $nickname, \DateTimeInterface $day): string
	{
		return $this->getHome($nickname) . '/day/' . $day->format('Y/m/d');
	}

	/**
	 * @return string The regular page of the post, there it's possible to interact with it
	 */
	public function getDisplay(string $guid): string
	{
		return $this->baseUrl . '/display/' . rawurlencode($guid);
	}

	public function getPost(string $nickname, string $guid): string
	{
		return $this->getHome($nickname) . '/post/' . rawurlencode($guid);
	}

	public function getTag(string $nickname, string $tag): string
	{
		return $this->getHome($nickname) . '/tagged/' . rawurlencode($tag);
	}

	public function getFeed(string $nickname): string
	{
		return $this->baseUrl . '/feed/' . rawurlencode($nickname) . '/';
	}
}
