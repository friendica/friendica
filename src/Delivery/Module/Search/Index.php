<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Search;

use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Feature;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Delivery\Content\Text\HTML;
use Friendica\Delivery\Content\Widget\SidebarMenu;
use Friendica\Base\Cache\Enum\Duration;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Feature\Search\Directory as Search;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Delivery\Module\BaseSearch;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Network;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Domain\Post\Content;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\App\Request;
use Friendica\Delivery\Content\Widget\SavedSearches;
use Friendica\Base\Network\HTTPException\TooManyRequestsException;
use Friendica\Delivery\Content\Widget\TrendingTags;

class Index extends BaseSearch
{
	/** @var string  */
	private $remoteAddress;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, Request $request, private readonly ConversationRenderer $conversationRenderer, private readonly SidebarMenu $sidebarMenu, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->remoteAddress = $request->getRemoteAddress();
	}

	protected function content(array $request = []): string
	{
		if (isset($request['tag'])) {
			$tag    = true;
			$search = '#' . trim(rawurldecode($request['tag']));
		} else {
			$tag    = false;
			$search = isset($request['q']) ? trim(rawurldecode($request['q'])) : '';
		}

		if (DI::config()->get('system', 'block_public') && !DI::userSession()->isAuthenticated()) {
			throw new ForbiddenException(DI::l10n()->t('Public access denied.'));
		}

		if (DI::config()->get('system', 'local_search') && !DI::userSession()->isAuthenticated()) {
			throw new ForbiddenException(DI::l10n()->t('Only logged in users are permitted to perform a search.'));
		}

		if (DI::config()->get('system', 'permit_crawling') && !DI::userSession()->isAuthenticated()) {
			// Default values:
			// 10 requests are "free", after the 11th only a call per minute is allowed

			$free_crawls = intval(DI::config()->get('system', 'free_crawls'));
			if ($free_crawls == 0) {
				$free_crawls = 10;
			}

			$crawl_permit_period = intval(DI::config()->get('system', 'crawl_permit_period'));
			if ($crawl_permit_period == 0) {
				$crawl_permit_period = 10;
			}

			$remote = $this->remoteAddress;
			$result = DI::cache()->get('remote_search:' . $remote);
			if (!is_null($result)) {
				$resultdata = json_decode($result);
				if (($resultdata->time > (time() - $crawl_permit_period)) && ($resultdata->accesses > $free_crawls)) {
					throw new TooManyRequestsException(DI::l10n()->t('Only one search per minute is permitted for not logged in users.'));
				}
				DI::cache()->set('remote_search:' . $remote, json_encode(['time' => time(), 'accesses' => $resultdata->accesses + 1]), Duration::HOUR);
			} else {
				DI::cache()->set('remote_search:' . $remote, json_encode(['time' => time(), 'accesses' => 1]), Duration::HOUR);
			}
		}

		if (DI::userSession()->getLocalUserId()) {
			if ($this->sidebarMenu->isActive(DI::userSession()->getLocalUserId())) {
				DI::page()['aside'] .= $this->sidebarMenu->getHTML(DI::userSession()->getLocalUserId(), SidebarMenu::SEARCHES);
			} else {
				DI::page()['aside'] .= SavedSearches::getHTML(Search::getSearchPath($search), $search);
			}

			if (($tag || str_starts_with($search, '#')) && Feature::isEnabled(DI::userSession()->getLocalUserId(), Feature::TRENDING_TAGS)) {
				DI::page()['aside'] .= TrendingTags::getHTML();
			}
		}

		Nav::setSelected('search');

		// construct a wrapper for the search header
		$o = Renderer::replaceMacros(Renderer::getMarkupTemplate('content_wrapper.tpl'), [
			'name'        => 'search-header',
			'$title'      => DI::l10n()->t('Search'),
			'$title_size' => 3,
			'$content'    => HTML::search($search, 'search-box', false),
		]);

		if (!$search) {
			return $o;
		}

		if (str_starts_with($search, '#')) {
			$tag    = true;
			$search = substr($search, 1);
		} else {
			if (str_starts_with($search, '@') || str_starts_with($search, '!')) {
				return self::performContactSearch($search);
			}

			self::tryRedirectToPost($search);

			self::tryRedirectToProfile($search);

			if (isset($request['search-option'])) {
				switch ($request['search-option']) {
					case 'fulltext':
						break;
					case 'tags':
						$tag = true;
						break;
					case 'contacts':
						return self::performContactSearch($search, '@');
					case 'groups':
						return self::performContactSearch($search, '!');
				}
			}
		}

		// Don't perform a fulltext or tag search on search results that look like an URL
		// Tags don't look like an URL and the fulltext search does only work with natural words
		if (parse_url($search, PHP_URL_SCHEME) && parse_url($search, PHP_URL_HOST)) {
			$this->logger->info('Skipping tag and fulltext search since the search looks like a URL.', ['q' => $search]);
			$o .= Renderer::replaceMacros(Renderer::getMarkupTemplate('section_title.tpl'), [
				'$title' => DI::l10n()->t('No results.'),
			]);
			return $o;
		}

		$tag = $tag || DI::config()->get('system', 'only_tag_search');

		// Here is the way permissions work in the search module...
		// Only public posts can be shown
		// OR your own posts if you are a logged in member
		// No items will be shown if the member has a blocked profile wall.

		if (DI::mode()->isMobile()) {
			$itemsPerPage = DI::pConfig()->get(
				DI::userSession()->getLocalUserId(),
				'system',
				'itemspage_mobile_network',
				DI::config()->get('system', 'itemspage_network_mobile'),
			);
		} else {
			$itemsPerPage = DI::pConfig()->get(
				DI::userSession()->getLocalUserId(),
				'system',
				'itemspage_network',
				DI::config()->get('system', 'itemspage_network'),
			);
		}

		$last_uriid = isset($request['last_uriid']) ? intval($request['last_uriid']) : 0;

		$pager = new Pager(DI::l10n(), DI::args()->getQueryString(), $itemsPerPage);

		if ($tag) {
			$this->logger->info('Start tag search.', ['q' => $search, 'start' => $pager->getStart(), 'items' => $pager->getItemsPerPage(), 'last' => $last_uriid]);
			$uriids = Tag::getURIIdListByTag($search, DI::userSession()->getLocalUserId(), $pager->getStart(), $pager->getItemsPerPage(), $last_uriid);
			$count  = Tag::countByTag($search, DI::userSession()->getLocalUserId());
		} else {
			$this->logger->info('Start fulltext search.', ['q' => $search]);
			$uriids = Content::getURIIdListBySearch($search, DI::userSession()->getLocalUserId(), $pager->getStart(), $pager->getItemsPerPage(), $last_uriid);
			$count  = Content::countBySearch($search, DI::userSession()->getLocalUserId());
		}

		if (!empty($uriids)) {
			$condition = ["(`uid` = ? OR (`uid` = ? AND NOT `global`))", 0, DI::userSession()->getLocalUserId()];
			$condition = DBA::mergeConditions($condition, ['uri-id' => $uriids]);
			$params    = ['order' => ['uri-id' => true]];
			$items     = Post::toArray(Post::selectForUser(DI::userSession()->getLocalUserId(), Item::DISPLAY_FIELDLIST, $condition, $params));
		}

		if (empty($items)) {
			if (empty($last_uriid)) {
				$o .= Renderer::replaceMacros(Renderer::getMarkupTemplate('section_title.tpl'), [
					'$title' => DI::l10n()->t('No results.'),
				]);
			}
			return $o;
		}

		if ($tag) {
			$title = DI::l10n()->t('Items tagged with: %s', $search);
		} else {
			$title = DI::l10n()->t('Results for: %s', $search);
		}

		$o .= Renderer::replaceMacros(Renderer::getMarkupTemplate('section_title.tpl'), [
			'$title' => $title,
		]);

		$this->logger->info('Start Conversation.', ['q' => $search]);

		$o .= $this->conversationRenderer->renderFlat($items, ConversationRenderer::MODE_SEARCH, false, DI::userSession()->getLocalUserId(), $request);

		if (DI::pConfig()->get(DI::userSession()->getLocalUserId(), 'system', 'infinite_scroll', true)) {
			$o .= HTML::scrollLoader($request);
		} else {
			$o .= $pager->renderMinimal($count);
		}


		return $o;
	}

	/**
	 * URI-IDs of the posts that are newer than the ones shown on the search page, used by the automatic update
	 *
	 * @param array $request Request with the search ('q' or 'tag') and 'first_uriid' of the newest shown post
	 * @return array List of URI-IDs, newest first
	 */
	protected function getNewUriIds(array $request, int $uid, int $limit): array
	{
		if (isset($request['tag'])) {
			$tag    = true;
			$search = trim(rawurldecode($request['tag']));
		} else {
			$tag    = false;
			$search = isset($request['q']) ? trim(rawurldecode($request['q'])) : '';

			if (str_starts_with($search, '#')) {
				$tag    = true;
				$search = substr($search, 1);
			} elseif (str_starts_with($search, '@') || str_starts_with($search, '!')) {
				return [];
			} elseif (isset($request['search-option']) && in_array($request['search-option'], ['contacts', 'groups'])) {
				return [];
			} elseif (isset($request['search-option']) && $request['search-option'] == 'tags') {
				$tag = true;
			}
		}

		// The same as in content(): Neither tag nor fulltext search is done for URLs
		if ($search === '' || (parse_url($search, PHP_URL_SCHEME) && parse_url($search, PHP_URL_HOST))) {
			return [];
		}

		$tag = $tag || DI::config()->get('system', 'only_tag_search');

		$first_uriid = isset($request['first_uriid']) ? intval($request['first_uriid']) : 0;

		if ($tag) {
			return Tag::getURIIdListByTag($search, $uid, 0, $limit, 0, $first_uriid);
		}

		return Content::getURIIdListBySearch($search, $uid, 0, $limit, 0, $first_uriid);
	}

	/**
	 * Tries to redirect to a local profile page based on the input.
	 *
	 * This method separates logged in and anonymous users. Logged in users can trigger contact probes to import
	 * non-existing contacts while anonymous users can only trigger a local lookup.
	 *
	 * Formats matched:
	 * - @user@domain
	 * - user@domain
	 * - Any fully-formed URL
	 *
	 * @param string  $search
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function tryRedirectToProfile(string $search)
	{
		$search = Network::convertToIdn($search);
		$isUrl  = !empty(parse_url($search, PHP_URL_SCHEME));
		$isAddr = (bool) preg_match('/^@?([a-z0-9.-_]+@[a-z0-9.-_:]+)$/i', trim($search), $matches);

		if (!$isUrl && !$isAddr) {
			return;
		}

		if ($isAddr) {
			$search = $matches[1];
		}

		if (DI::userSession()->getLocalUserId()) {
			// User-specific contact URL/address search
			$contact_id = Contact::getIdForURL($search, DI::userSession()->getLocalUserId());
			if (!$contact_id) {
				// User-specific contact URL/address search and probe
				$contact_id = Contact::getIdForURL($search);
			}
		} else {
			// Cheaper local lookup for anonymous users, no probe
			if ($isAddr) {
				$contact = Contact::selectFirst(['id'], ['addr' => $search, 'uid' => 0]);
			} else {
				$contact = Contact::getByURL($search, null, ['id']) ?: ['id' => 0];
			}

			if (DBA::isResult($contact)) {
				$contact_id = $contact['id'];
			}
		}

		if (!empty($contact_id)) {
			DI::baseUrl()->redirect('contact/' . $contact_id);
		}
	}

	/**
	 * Fetch/search a post by URL and redirects to its local representation if it was found.
	 *
	 * @param string  $search
	 * @throws InternalServerErrorException
	 */
	private static function tryRedirectToPost(string $search)
	{
		if (!parse_url($search, PHP_URL_SCHEME) && !preg_match('=^[a-z]+://=', $search)) {
			return;
		}

		$search = Network::convertToIdn($search);

		if (DI::userSession()->getLocalUserId()) {
			// Post URL search
			$item_id = Item::fetchByLink($search, DI::userSession()->getLocalUserId());
			if (!$item_id) {
				// If the user-specific search failed, we search and probe a public post
				$item_id = Item::fetchByLink($search);
			}
		} else {
			// Cheaper local lookup for anonymous users, no probe
			$item_id = Item::searchByLink($search);
		}

		if (!empty($item_id)) {
			$item = Post::selectFirst(['guid'], ['id' => $item_id]);
			if (DBA::isResult($item)) {
				DI::baseUrl()->redirect('display/' . $item['guid']);
			}
		}
	}
}
