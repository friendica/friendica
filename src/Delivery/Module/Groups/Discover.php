<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Groups;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Contact\Repository\ContactByType;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\Plaintext;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * List of known groups the user isn't subscribed to, either on all servers or on a single one
 */
class Discover extends BaseModule
{
	public function __construct(
		private readonly GroupManager $groupManager,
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

		Nav::setSelected('groups');

		$gsid   = (int) ($this->parameters['gsid'] ?? 0);
		$server = [];
		if ($gsid) {
			$server = $this->groupManager->getServers([$gsid])[$gsid] ?? [];
			if (empty($server)) {
				throw new NotFoundException($this->t('Server not found.'));
			}
			$this->groupManager->discoverServerGroups($server);
		}

		$search = trim($request['search'] ?? '');
		$pager  = new Pager($this->l10n, $this->args->getQueryString());

		[$contacts, $total] = $this->contacts->selectDiscoverable($uid, null, $gsid, $search, array_column($this->groupManager->getList($uid, false, true, true), 'pid'), false, $pager->getStart(), $pager->getItemsPerPage());

		$servers = $gsid ? [] : $this->groupManager->getServers(array_column($contacts, 'gsid'));

		$groups = [];
		foreach ($contacts as $contact) {
			$host = parse_url((string) $contact['url'], PHP_URL_HOST) ?: '';

			$groups[] = [
				'id'      => $contact['id'],
				'link'    => $this->groupManager->getLink($contact),
				'name'    => $contact['name'],
				'thumb'   => Contact::getThumb($contact, true),
				'about'   => Plaintext::shorten(BBCode::toPlaintext($contact['about'], false), 200),
				'server'  => $gsid ? '' : $this->groupManager->getServerDescription($servers[$contact['gsid']] ?? [], $host)['name'],
				'host'    => $host,
				'private' => $contact['manually-approve'],
				'latest'  => $contact['latest'] > DBA::NULL_DATETIME ? $this->l10n->relativeDateTime($contact['latest']) : '',
				'follow'  => Contact::getFollowLink((string) $contact['url'], $this->args->getQueryString()),
			];
		}

		if ($gsid) {
			$description = $this->groupManager->getServerDescription($server, parse_url((string) $server['url'], PHP_URL_HOST) ?: '');
			$title       = $this->t('Discover groups on %s', $description['name']);
		} else {
			$description = [];
			$title       = $this->t('Discover groups');
		}

		$tpl = Renderer::getMarkupTemplate('groups_discover.tpl');
		return Renderer::replaceMacros($tpl, [
			'$back'      => $this->t('Back'),
			'$title'     => $title,
			'$action'    => 'groups/discover' . ($gsid ? '/' . $gsid : ''),
			'$search'    => $search,
			'$find'      => $this->t('Find'),
			'$find_desc' => $this->t('Search in name and description'),
			'$info'      => $description['info'] ?? '',
			'$group'     => $this->t('Group'),
			'$latest'    => $this->t('Latest activity'),
			'$join'      => $this->t('Join'),
			'$private'   => $this->t('Membership requires approval'),
			'$no_groups' => $search !== '' ? $this->t('No groups found.') : $this->t('No further groups are known.'),
			'$groups'    => $groups,
			'$paginate'  => $pager->renderFull($total),
		]);
	}
}
