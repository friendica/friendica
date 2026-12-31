<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Profile;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\BaseModule;
use Friendica\Content\ProfileTheme\BlogAccess;
use Friendica\Content\ProfileTheme\ThemePage as ThemePageContent;
use Friendica\Core\EarlyExitException;
use Friendica\Core\L10n;
use Friendica\Model\User;
use Friendica\Module\Response;
use Friendica\Network\HTTPException;
use Friendica\Protocol\ActivityPub;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Single posts, tag pages and day pages of a profile that uses a theme, the start page is part of the Index module
 */
class ThemePage extends BaseModule
{
	public function __construct(
		private readonly BlogAccess $blogAccess,
		private readonly ThemePageContent $themePage,
		private readonly ThemeResponseFactory $themeResponseFactory,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		$guid = $this->parameters['guid'] ?? '';
		$tag  = $this->parameters['tag']  ?? '';
		$year = $this->parameters['year'] ?? '';

		$owner = User::getOwnerDataByNick($this->parameters['nickname']);
		if (!$owner || $owner['account_removed']) {
			throw new HTTPException\NotFoundException($this->t('User not found.'));
		}

		// The regular pages handle everything that can't be displayed with a theme
		if (($guid !== '' && ActivityPub::isRequest()) || !$this->blogAccess->isAvailable($owner)) {
			$conversations = 'profile/' . rawurlencode($owner['nickname']) . '/conversations';
			$this->baseUrl->redirect(match (true) {
				$guid !== '' => 'display/' . rawurlencode($guid),
				$tag !== ''  => $conversations . '?tag=' . rawurlencode($tag),
				default      => $conversations,
			});
		}

		$number = $this->getRequestValue($request, 'page', 1, 1, 10000);
		$page   = match (true) {
			$guid !== '' => $this->themePage->renderPermalink($owner, $guid),
			$year !== '' => $this->themePage->renderDay($owner, (int) $year, (int) $this->parameters['month'], (int) $this->parameters['day'], $number),
			default      => $this->themePage->renderIndex($owner, $number, $tag),
		};

		throw $page !== null ? new EarlyExitException($this->themeResponseFactory->create($page)) : new HTTPException\NotFoundException($this->t('Page not found.'));
	}
}
