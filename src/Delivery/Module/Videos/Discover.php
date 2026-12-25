<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Videos;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Contact\Repository\ContactByType;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\Plaintext;
use Friendica\Delivery\Content\VideoManager;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Server\GServer;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * List of known video channels the user isn't subscribed to, either on all servers or on a single one
 */
class Discover extends BaseModule
{
	public function __construct(
		private readonly GroupManager $groupManager,
		private readonly VideoManager $videoManager,
		private readonly IHandleUserSessions $session,
		private readonly ContactByType $contacts,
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

	protected function content(array $request = []): string
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		Nav::setSelected('videos');

		$gsid   = (int) ($this->parameters['gsid'] ?? 0);
		$server = [];
		if ($gsid) {
			$server = $this->groupManager->getServers([$gsid])[$gsid] ?? [];
			if (empty($server) || !in_array($server['platform'], GServer::VIDEO_PLATFORMS, true)) {
				throw new NotFoundException($this->t('Server not found.'));
			}
			$this->groupManager->discoverServerGroups($server);
		}

		$search = trim($request['search'] ?? '');
		$pager  = new Pager($this->l10n, $this->args->getQueryString());

		[$contacts, $total] = $this->contacts->selectDiscoverable($uid, GServer::VIDEO_PLATFORMS, $gsid, $search, array_column($this->videoManager->getList($uid), 'pid'), true, $pager->getStart(), $pager->getItemsPerPage());

		$servers = $gsid ? [] : $this->groupManager->getServers(array_column($contacts, 'gsid'));

		$channels = [];
		foreach ($contacts as $contact) {
			$host = parse_url((string) $contact['url'], PHP_URL_HOST) ?: '';

			$channels[] = [
				'link'        => $this->videoManager->getLink($contact),
				'name'        => $contact['name'],
				'thumb'       => Contact::getThumb($contact, true),
				'about'       => Plaintext::shorten(BBCode::toPlaintext($contact['about'], false), 200),
				'server'      => $gsid ? '' : $this->groupManager->getServerDescription($servers[$contact['gsid']] ?? [], $host)['name'],
				'server_link' => $gsid || !$contact['gsid'] ? '' : 'videos/discover/' . $contact['gsid'],
				'host'        => $host,
				'latest'      => $contact['latest'] > DBA::NULL_DATETIME ? $this->l10n->relativeDateTime($contact['latest']) : '',
				'follow'      => Contact::getFollowLink((string) $contact['url'], $this->args->getQueryString()),
			];
		}

		if ($gsid) {
			$description = $this->groupManager->getServerDescription($server, parse_url((string) $server['url'], PHP_URL_HOST) ?: '');
			$title       = $this->t('Discover channels on %s', $description['name']);
		} else {
			$description = [];
			$title       = $this->t('Discover channels');
		}

		$tpl = Renderer::getMarkupTemplate('videos/discover.tpl');
		return Renderer::replaceMacros($tpl, [
			'$back'        => $this->t('Back'),
			'$back_link'   => $gsid ? 'videos/discover' : 'videos',
			'$title'       => $title,
			'$action'      => 'videos/discover' . ($gsid ? '/' . $gsid : ''),
			'$search'      => $search,
			'$find'        => $this->t('Find'),
			'$find_desc'   => $this->t('Search in name and description'),
			'$info'        => $description['info'] ?? '',
			'$channel'     => $this->t('Channel'),
			'$latest'      => $this->t('Latest video'),
			'$subscribe'   => $this->t('Subscribe'),
			'$no_channels' => $search !== '' ? $this->t('No channels found.') : $this->t('No further channels are known.'),
			'$channels'    => $channels,
			'$paginate'    => $pager->renderFull($total),
		]);
	}
}
