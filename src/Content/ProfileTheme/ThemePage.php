<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Module\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Creates the responses for the pages of a blog that are rendered with a theme.
 *
 * @phpstan-import-type Page from TumblrScopeBuilder
 * @phpstan-import-type Post from TumblrScopeBuilder
 */
final readonly class ThemePage
{
	private const ITEMS_PER_PAGE = 10;

	/**
	 * Themes can contain any HTML. The sandbox gives the page an origin of its own, so that it has no access to the
	 * session of the visitor. Scripts, forms and frames are blocked.
	 */
	private const CONTENT_SECURITY_POLICY = 'sandbox allow-popups allow-popups-to-escape-sandbox allow-downloads; '
		. "default-src 'none'; img-src * data:; media-src *; style-src * 'unsafe-inline'; font-src * data:; "
		. "base-uri 'none'; form-action 'none'; frame-ancestors 'self'";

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
		private IManageConfigValues $config,
		private IHandleUserSessions $session,
		private LoggerInterface $logger,
	) {}

	/**
	 * Checks if the owner uses a theme and if the current visitor is allowed to see the blog
	 *
	 * @param array $owner Result of User::getOwnerDataByNick()
	 */
	public function isAvailable(array $owner): bool
	{
		if ($owner['account_removed'] || $this->themes->getSelected($owner['uid']) === '') {
			return false;
		}

		return $this->session->isAuthenticated() || (!$this->config->get('system', 'block_public') && !$owner['hidewall']);
	}

	/**
	 * @param array  $owner Result of User::getOwnerDataByNick()
	 * @param string $tag   Only posts with this hashtag, empty for all posts
	 */
	public function createIndex(array $owner, int $page, string $tag = ''): ResponseInterface
	{
		return $this->createResponse($owner, $this->pageBuilder->buildIndex($owner, $page, self::ITEMS_PER_PAGE, $tag, $this->usesTotal($owner)));
	}

	/**
	 * @param array $owner Result of User::getOwnerDataByNick()
	 *
	 * @return ?ResponseInterface null if the date doesn't exist
	 */
	public function createDay(array $owner, int $year, int $month, int $day, int $page): ?ResponseInterface
	{
		if (!checkdate($month, $day, $year)) {
			return null;
		}

		$date = sprintf('%04d-%02d-%02d', $year, $month, $day);

		return $this->createResponse($owner, $this->pageBuilder->buildDay($owner, $date, $page, self::ITEMS_PER_PAGE, $this->usesTotal($owner)));
	}

	/**
	 * @param array $owner Result of User::getOwnerDataByNick()
	 *
	 * @return ?ResponseInterface null if the post doesn't exist or isn't public
	 */
	public function createPermalink(array $owner, string $guid): ?ResponseInterface
	{
		$data = $this->pageBuilder->buildPermalink($owner, $guid);

		return $data !== null ? $this->createResponse($owner, $data) : null;
	}

	private function usesTotal(array $owner): bool
	{
		return preg_match('/TotalPages|block:JumpPagination/i', $this->themes->getHtml($owner['uid'])) === 1;
	}

	/**
	 * @param array{page: Page, posts: list<Post>} $data
	 */
	private function createResponse(array $owner, array $data): ResponseInterface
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

		$response = new Response();
		$response->setType(Response::TYPE_BLANK, 'text/html; charset=utf-8');
		$response->setHeader(self::CONTENT_SECURITY_POLICY, 'Content-Security-Policy');
		if (!$owner['net-publish']) {
			$response->setHeader('noindex, noarchive', 'X-Robots-Tag');
		}
		$response->addContent(preg_replace('~(?=</head>)~i', self::EMOJI_STYLE, $html, 1));

		return $response->generate();
	}
}
