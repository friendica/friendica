<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Search;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Feature;
use Friendica\Delivery\Content\Nav;
use Friendica\Feature\Search\Repository\SavedSearch;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Feature\Search\Directory as Search;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Content\Widget\SidebarMenu;
use Friendica\Delivery\Content\Widget\TrendingTags;

/**
 * Overview of the saved searches of the user. Terms are added and removed via {@see Saved}.
 */
class SavedList extends BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
		private readonly SavedSearch $savedSearch,
		private readonly SidebarMenu $sidebarMenu,
		private Page $page,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function content(array $request = []): string
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		Nav::setSelected('search');
		$this->page['aside'] .= $this->sidebarMenu->getHTML($uid, SidebarMenu::SEARCHES);
		if (Feature::isEnabled($uid, Feature::TRENDING_TAGS)) {
			$this->page['aside'] .= TrendingTags::getHTML();
		}

		$returnUrl = bin2hex('search/saved');

		$items = [];
		foreach ($this->savedSearch->selectTermsByUid($uid) as $term) {
			$items[] = [
				'name'    => $term,
				'href'    => Search::getSearchPath($term),
				'actions' => [[
					'href'    => 'search/saved/remove?term=' . urlencode($term) . '&return_url=' . $returnUrl,
					'label'   => $this->t('Remove term'),
					'icon'    => 'ri-delete-bin-line',
					'confirm' => true,
					'post'    => true,
				]],
			];
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('overview_list.tpl'), [
			'$title' => $this->t('Tags'),
			'$intro' => '',
			'$links' => [],
			'$add'   => [
				'action' => 'search/saved/add',
				'method' => 'post',
				'hidden' => [
					['name' => 'return_url', 'value' => $returnUrl],
					['name' => 'form_security_token', 'value' => self::getFormSecurityToken('action')],
				],
				'name'        => 'term',
				'placeholder' => $this->t('Search term'),
				'submit'      => $this->t('Save search'),
			],
			'$filter' => $this->t('Filter searches'),
			'$items'  => $items,
			'$empty'  => $this->t('You have no saved searches.'),
		]);
	}
}
