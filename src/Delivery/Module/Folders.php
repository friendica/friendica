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
use Friendica\Delivery\Content\Nav;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Feature\Tag\Category;
use Friendica\Delivery\Content\Widget\SidebarMenu;

/**
 * Overview of the saved folders of the user
 */
class Folders extends BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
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

		Nav::setSelected('network');
		$this->page['aside'] .= $this->sidebarMenu->getHTML($uid, SidebarMenu::FOLDERS);

		$removeToken = BaseModule::getFormSecurityToken('folder_remove');

		$items = [['name' => $this->t('Everything'), 'href' => 'filed']];
		foreach (Category::getArray($uid, Category::FILE) as $folder) {
			$items[] = [
				'name'    => $folder,
				'href'    => 'filed?file=' . rawurlencode((string) $folder),
				'actions' => [
					[
						'href'  => 'folders/rename?file=' . rawurlencode((string) $folder),
						'label' => $this->t('Rename this folder'),
						'icon'  => 'ri-pencil-line',
					],
					[
						'href'    => 'folders/remove?file=' . rawurlencode((string) $folder) . '&t=' . $removeToken,
						'label'   => $this->t('Delete this folder'),
						'icon'    => 'ri-delete-bin-line',
						'confirm' => true,
					],
				],
			];
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('overview_list.tpl'), [
			'$title'  => $this->t('Folders'),
			'$intro'  => '',
			'$links'  => [],
			'$add'    => null,
			'$filter' => $this->t('Filter folders'),
			'$items'  => $items,
			'$empty'  => '',
		]);
	}
}
