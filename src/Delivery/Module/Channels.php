<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Feature\Channel\Factory\Network as NetworkFactory;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Widget;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Content\Widget\SidebarMenu;

/**
 * Overview of the channels of the user
 */
class Channels extends BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
		private readonly SidebarMenu $sidebarMenu,
		private readonly NetworkFactory $networkFactory,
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

		Nav::setSelected('network');
		$this->page['aside'] .= $this->sidebarMenu->getHTML($uid, SidebarMenu::CHANNELS);

		$items = [];
		foreach (Widget::getChannelList($uid) as $channel) {
			// The timelines of the network module are not available in the channel module
			if ($this->networkFactory->isTimeline($channel['ref'])) {
				continue;
			}

			$items[] = [
				'name'        => $channel['name'],
				'description' => $channel['description'],
				'href'        => 'channel/' . rawurlencode((string) $channel['ref']),
			];
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('overview_list.tpl'), [
			'$title' => $this->t('Channels'),
			'$intro' => '',
			'$links' => [
				['href' => 'settings/channels', 'label' => $this->t('Edit own channels')],
				['href' => 'settings/display', 'label' => $this->t('Select and order channels')],
			],
			'$add'    => null,
			'$filter' => $this->t('Filter channels'),
			'$items'  => $items,
			'$empty'  => $this->t('There are no channels.'),
		]);
	}
}
