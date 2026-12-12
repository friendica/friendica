<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Groups;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\BaseModule;
use Friendica\Content\GroupManager;
use Friendica\Content\Nav;
use Friendica\Content\Pager;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\Plaintext;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Module\Response;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * List of known groups the user isn't subscribed to, either on all servers or on a single one
 */
class Discover extends BaseModule
{
	public function __construct(
		private readonly GroupManager $groupManager,
		private readonly IHandleUserSessions $session,
		private readonly Database $database,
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

		$search    = trim($request['search'] ?? '');
		$condition = $this->getCondition($uid, $gsid, $search);

		$pager = new Pager($this->l10n, $this->args->getQueryString());
		$where = $condition;
		$sql   = DBA::buildCondition($where);

		// The contact table is queried directly instead of "account-view" to be able to give the index hint.
		// The optimizer otherwise intersects the index with the one on "blocked", which covers nearly all public contacts and takes very long.
		$from = " FROM `contact` FORCE INDEX (`uid_contact-type`) LEFT JOIN `gserver` ON `gserver`.`id` = `contact`.`gsid`";

		// The total is determined in the same scan, so that the matching accounts don't have to be loaded
		$contacts = $this->database->toArray($this->database->p(
			"SELECT `contact`.`id`, `contact`.`url`, `contact`.`addr`, `contact`.`name`, `contact`.`about`, `contact`.`thumb`, `contact`.`avatar`,
				`contact`.`updated`, `contact`.`gsid`, `contact`.`last-item`, `contact`.`manually-approve`, COUNT(*) OVER () AS `total`" . $from . $sql . "
				ORDER BY `contact`.`last-item` DESC LIMIT ? OFFSET ?",
			...$where,
			...[$pager->getItemsPerPage(), $pager->getStart()],
		));

		if (!empty($contacts)) {
			$total = (int) $contacts[0]['total'];
		} else {
			// Behind the last page the window function has no row to report the total
			$where = $condition;
			$total = (int) ($this->database->fetchFirst("SELECT COUNT(*) AS `total`" . $from . DBA::buildCondition($where), ...$where)['total'] ?? 0);
		}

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
				'latest'  => $contact['last-item'] > DBA::NULL_DATETIME ? $this->l10n->relativeDateTime($contact['last-item']) : '',
				'follow'  => 'contact/follow?binurl=' . bin2hex((string) $contact['url']),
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

	/**
	 * Known groups that the user is neither subscribed to nor has blocked or ignored
	 *
	 * @param int    $uid    User id
	 * @param int    $gsid   Server id, 0 for all servers
	 * @param string $search Search term for name and description
	 *
	 * @return array
	 */
	private function getCondition(int $uid, int $gsid, string $search): array
	{
		$condition = [
			"`contact`.`uid` = ? AND `contact`.`contact-type` = ? AND `contact`.`network` IN (?, ?) AND (`gserver`.`platform` IS NULL OR `gserver`.`platform` NOT IN (?, ?))
				AND NOT `contact`.`blocked` AND NOT `contact`.`deleted` AND NOT `contact`.`archive` AND NOT `contact`.`failed` AND NOT `contact`.`unsearchable` AND NOT `gserver`.`blocked`",
			0,
			Contact::TYPE_COMMUNITY,
			Protocol::DFRN,
			Protocol::ACTIVITYPUB,
			'peertube',
			'wordpress',
		];

		if ($gsid) {
			$condition = DBA::mergeConditions($condition, ["`contact`.`gsid` = ?", $gsid]);
		}

		if ($search !== '') {
			$like      = '%' . addcslashes($search, '\\%_') . '%';
			$condition = DBA::mergeConditions($condition, ["(`contact`.`name` LIKE ? OR `contact`.`about` LIKE ?)", $like, $like]);
		}

		$subscribed = array_column($this->groupManager->getList($uid, false, true, true), 'pid');
		if (!empty($subscribed)) {
			$condition = DBA::mergeConditions($condition, ["NOT `contact`.`id` IN (" . implode(', ', array_fill(0, count($subscribed), '?')) . ")", ...$subscribed]);
		}

		return DBA::mergeConditions($condition, ["NOT `contact`.`id` IN (SELECT `cid` FROM `user-contact` WHERE `uid` = ? AND (`blocked` OR `ignored` OR `pending`))", $uid]);
	}
}
