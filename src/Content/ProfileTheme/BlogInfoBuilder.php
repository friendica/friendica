<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\App\BaseURL;
use Friendica\Content\ProfileTheme\Repository\FollowedContacts;
use Friendica\Content\Text\BBCode;
use Friendica\Core\L10n;
use Friendica\Model\User;
use Friendica\Util\Proxy;
use Psr\Clock\ClockInterface;

/**
 * Collects the data of the owner of a blog.
 *
 * @phpstan-import-type Blog from TumblrScopeBuilder
 */
final readonly class BlogInfoBuilder
{
	public function __construct(
		private ThemeUrls $urls,
		private BaseURL $baseUrl,
		private FollowedContacts $followedContacts,
		private L10n $l10n,
		private ClockInterface $clock,
	) {}

	/**
	 * @param array $owner        Result of User::getOwnerDataByNick()
	 * @param bool  $withFollowed The followed contacts are only provided when this is set
	 *
	 * @return Blog
	 */
	public function build(array $owner, bool $withFollowed): array
	{
		$firstYear   = substr($owner['register_date'], 0, 4);
		$currentYear = $this->clock->now()->format('Y');

		return [
			'name'        => $owner['nickname'],
			'title'       => $owner['name'],
			'description' => BBCode::convert($owner['about'], false),
			'url'         => $this->urls->getHome($owner['nickname']),
			'feed'        => $this->urls->getFeed($owner['nickname']),
			'favicon'     => $this->baseUrl . '/favicon.ico',
			'avatar'      => User::getAvatarUrl($owner),
			'header'      => User::getBannerUrl($owner),
			'pages'       => [],
			'years'       => $firstYear === $currentYear ? $currentYear : $firstYear . '-' . $currentYear,
			'language'    => (string) \Locale::getDisplayLanguage($this->l10n->getCurrentLang(), 'en'),
			'followed'    => $withFollowed && !$owner['hide-friends'] ? $this->buildFollowed($owner['uid']) : [],
		];
	}

	/**
	 * @return list<array{name: string, title: string, url: string, avatar: string}>
	 */
	private function buildFollowed(int $uid): array
	{
		return array_map(fn (array $contact): array => [
			'name'   => $contact['nick'],
			'title'  => $contact['name'],
			'url'    => $contact['url'],
			'avatar' => $this->baseUrl . '/photo/contact/' . Proxy::PIXEL_SMALL . '/' . $contact['id'],
		], array_values($this->followedContacts->select($uid)));
	}
}
