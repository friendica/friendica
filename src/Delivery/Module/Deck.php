<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Feature\Channel\Factory\Channel as ChannelFactory;
use Friendica\Feature\Channel\Factory\Community as CommunityFactory;
use Friendica\Feature\Channel\Factory\Network as NetworkFactory;
use Friendica\Feature\Channel\Repository\UserDefinedChannel;
use Friendica\Delivery\Content\Nav;
use Friendica\Feature\Search\Repository\SavedSearch;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Contact\Protocol;
use Friendica\Feature\Search\Directory as Search;
use Friendica\Delivery\Theme\Theme;
use Friendica\Domain\PermissionSet\Circle;
use Friendica\Domain\Contact\Contact;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Shows several timelines and other pages side by side as columns, similar to TweetDeck.
 *
 * Every column is the page itself embedded as an iframe with the "mode=column" template.
 * The list of columns is stored in the browser.
 */
class Deck extends BaseModule
{
	/** @var IHandleUserSessions */
	protected $session;
	/** @var Page */
	protected $page;
	/** @var AppHelper */
	protected $appHelper;

	public function __construct(private readonly NetworkFactory $network, private readonly ChannelFactory $channel, private readonly UserDefinedChannel $userDefinedChannel, private readonly CommunityFactory $community, private readonly SavedSearch $savedSearch, private readonly IManagePersonalConfigValues $pConfig, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IHandleUserSessions $session, Page $page, AppHelper $appHelper, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->session   = $session;
		$this->page      = $page;
		$this->appHelper = $appHelper;
	}

	/**
	 * The deck only works with frio and the themes that are based on it
	 */
	public static function isAvailable(AppHelper $appHelper): bool
	{
		return $appHelper->getCurrentTheme() === 'frio' || $appHelper->getThemeInfoValue('extends') === 'frio';
	}

	protected function content(array $request = []): string
	{
		if (!$this->session->getLocalUserId()) {
			return Login::form('deck');
		}

		if (!self::isAvailable($this->appHelper)) {
			return '<p>' . $this->t('This feature is only available with the frio theme.') . '</p>';
		}

		// The deck is the other view of the home page
		Nav::setSelected('network');

		$this->page->registerStylesheet(Theme::getPathForFile('css/deck.css'));
		$this->page->registerFooterScript(Theme::getPathForFile('js/deck.js'));

		$timelines = $this->getTimelines($this->session->getLocalUserId());
		$pages     = [
			['path' => 'notifications/stream',   'title' => $this->t('Notifications')],
			['path' => 'notifications/system',   'title' => $this->t('System notifications')],
			['path' => 'notifications/personal', 'title' => $this->t('Personal notifications')],
			['path' => 'message',                'title' => $this->t('Messages')],
		];

		$config = [
			'timelines' => $timelines,
			'circles'   => $this->getCircles($this->session->getLocalUserId()),
			'groups'    => $this->getGroups($this->session->getLocalUserId()),
			'searches'  => $this->getSavedSearches($this->session->getLocalUserId()),
			'pages'     => $pages,
			'defaults'  => array_merge(array_slice(array_column($timelines, 'path'), 0, 1), ['notifications/stream']),
			'l10n'      => [
				'search'    => ['prompt' => $this->t('Search term'), 'title' => $this->t('Search')],
				'custom'    => ['prompt' => $this->t('Path of the page, e.g. network/circle/1'), 'title' => $this->t('Custom page')],
				'scrollTop' => $this->t('Scroll to top'),
				'reload'    => $this->t('Reload'),
				'moveLeft'  => $this->t('Move left'),
				'moveRight' => $this->t('Move right'),
				'remove'    => $this->t('Close column'),
				'change'    => $this->t('Change column type'),
			],
		];

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('deck.tpl'), [
			'$config'      => json_encode($config, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
			'$add'         => $this->t('Add column'),
			'$new_post'    => $this->t('New post'),
			'$timeline'    => $this->t('Show a single timeline'),
			'$close'       => $this->t('Close'),
			'$compose_url' => 'compose?mode=column',
		]);
	}

	/**
	 * @return array[] List of ['path', 'title']
	 */
	private function getCircles(int $uid): array
	{
		return array_map(fn (array $circle): array => [
			'path'  => 'network/circle/' . $circle['id'],
			'title' => $circle['name'],
		], Circle::getByUserId($uid));
	}

	/**
	 * Groups the user is following
	 *
	 * @return array[] List of ['path', 'title']
	 */
	private function getGroups(int $uid): array
	{
		$contacts = Contact::selectToArray(
			['id', 'name', 'nick'],
			['uid'     => $uid, 'self' => false, 'blocked' => false, 'archive' => false, 'deleted' => false, 'pending' => false,
				'network' => Protocol::FEDERATED, 'contact-type' => Contact::TYPE_COMMUNITY, 'rel' => [Contact::SHARING, Contact::FRIEND]],
			['order' => ['name']],
		);

		return array_map(fn (array $contact): array => [
			'path'  => 'contact/' . $contact['id'] . '/conversations',
			'title' => $contact['name'] ?: $contact['nick'],
		], $contacts);
	}

	/**
	 * @return array[] List of ['path', 'title']
	 */
	private function getSavedSearches(int $uid): array
	{
		return array_map(fn (string $term): array => [
			'path'  => Search::getSearchPath($term),
			'title' => $term,
		], $this->savedSearch->selectTermsByUid($uid));
	}

	/**
	 * Timelines that are shown in the top menu or in the channels widget, as shown in the display settings
	 *
	 * @return array[] List of ['path', 'title', 'description']
	 */
	private function getTimelines(int $uid): array
	{
		$all = [];
		foreach ($this->network->getTimelines('network') as $timeline) {
			$all[] = $timeline;
		}

		$networkCodes = array_map(fn ($timeline) => $timeline->code, $all);

		foreach ([$this->channel->getTimelines($uid), $this->userDefinedChannel->selectByUid($uid), $this->community->getTimelines(true)] as $timelines) {
			foreach ($timelines as $timeline) {
				$all[] = $timeline;
			}
		}

		$menu   = $this->pConfig->get($uid, 'system', 'network_timelines', []) ?: $networkCodes;
		$widget = $this->pConfig->get($uid, 'system', 'enabled_timelines', []) ?: array_map(fn ($timeline) => $timeline->code, $all);

		$result = [];
		foreach ($all as $timeline) {
			if (in_array($timeline->code, $menu) || in_array($timeline->code, $widget)) {
				$result[] = [
					'path'        => $timeline->path ?? 'network?' . http_build_query(['channel' => $timeline->code]),
					'title'       => $timeline->label,
					'description' => $timeline->description,
				];
			}
		}

		return $result;
	}
}
