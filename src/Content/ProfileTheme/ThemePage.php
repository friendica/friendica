<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Content\ProfileTheme\ValueObject\Page;
use Friendica\Content\ProfileTheme\ValueObject\Post;
use Friendica\Content\ProfileTheme\ValueObject\RenderedPage;
use Psr\Log\LoggerInterface;

/**
 * Renders the pages of a blog with the theme of its owner.
 */
final readonly class ThemePage
{
	private const ITEMS_PER_PAGE = 10;

	/** Custom emojis have the size of the text on all pages, themes don't know them */
	private const EMOJI_STYLE = '<style>span.emoji.mastodon img { display: inline; width: auto; height: 1.2em; margin: 0; vertical-align: middle; }</style>';

	public function __construct(
		private BlogInfoBuilder $infoBuilder,
		private BlogPageBuilder $pageBuilder,
		private TumblrThemeParser $parser,
		private TumblrScopeBuilder $scopeBuilder,
		private TumblrThemeRenderer $renderer,
		private Themes $themes,
		private ThemeOptions $options,
		private LoggerInterface $logger,
	) {}

	/**
	 * @param array  $owner Result of User::getOwnerDataByNick()
	 * @param string $tag   Only posts with this hashtag, empty for all posts
	 */
	public function renderIndex(array $owner, int $page, string $tag = ''): RenderedPage
	{
		return $this->render($owner, $this->pageBuilder->buildIndex($owner, $page, self::ITEMS_PER_PAGE, $tag, $this->usesTotal($owner)));
	}

	/**
	 * @param array $owner Result of User::getOwnerDataByNick()
	 *
	 * @return ?RenderedPage null if the date doesn't exist
	 */
	public function renderDay(array $owner, int $year, int $month, int $day, int $page): ?RenderedPage
	{
		if (!checkdate($month, $day, $year)) {
			return null;
		}

		$date = sprintf('%04d-%02d-%02d', $year, $month, $day);

		return $this->render($owner, $this->pageBuilder->buildDay($owner, $date, $page, self::ITEMS_PER_PAGE, $this->usesTotal($owner)));
	}

	/**
	 * @param array $owner Result of User::getOwnerDataByNick()
	 *
	 * @return ?RenderedPage null if the post doesn't exist or isn't public
	 */
	public function renderPermalink(array $owner, string $guid): ?RenderedPage
	{
		$data = $this->pageBuilder->buildPermalink($owner, $guid);

		return $data !== null ? $this->render($owner, $data) : null;
	}

	private function usesTotal(array $owner): bool
	{
		return preg_match('/TotalPages|block:JumpPagination/i', $this->themes->getHtml($owner['uid'])) === 1;
	}

	/**
	 * @param array{page: Page, posts: list<Post>} $data
	 */
	private function render(array $owner, array $data): RenderedPage
	{
		$theme = $this->themes->getHtml($owner['uid']);
		$scope = $this->scopeBuilder->build($this->infoBuilder->build($owner, stripos($theme, 'block:Follow') !== false), $data['page'], $data['posts']);

		try {
			$parsed = $this->parser->parse($theme);
			$html   = $this->renderer->render($parsed, $scope, $this->options->getChanged($parsed, $this->themes->getOptions($owner['uid'])));
		} catch (\OverflowException $e) {
			$this->logger->notice('Theme can not be rendered', ['uid' => $owner['uid'], 'exception' => $e]);
			$html = $this->renderer->render($this->parser->parse($this->themes->getFallbackHtml()), $scope);
		}

		return new RenderedPage(preg_replace('~(?=</head>)~i', self::EMOJI_STYLE, $html, 1), $owner['net-publish'] && $data['page']->isIndexable);
	}
}
