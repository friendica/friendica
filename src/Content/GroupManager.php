<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Content;

use Friendica\App\BaseURL;
use Friendica\Content\Contact\OwnerLink;
use Friendica\Content\Contact\Repository\ContactByType;
use Friendica\Content\Contact\Repository\OwnerThreads;
use Friendica\Content\Contact\Service\OwnerThreadSeen;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\HTML;
use Friendica\Content\Text\RenderedContent;
use Friendica\Content\Text\Plaintext;
use Friendica\Core\Addon\AddonHelper;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Core\Worker;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Util\Proxy;
use Friendica\Worker\UpdateServerDirectory;

/**
 * This class handles methods related to the group functionality
 */
class GroupManager
{
	private const CONTACT_TYPES = [Contact::TYPE_COMMUNITY];


	public function __construct(
		private readonly ContactByType $contacts,
		private readonly OwnerThreads $threads,
		private readonly OwnerThreadSeen $seen,
		private readonly OwnerLink $ownerLink,
		private readonly AddonHelper $addonHelper,
		private readonly BaseURL $baseUrl,
		private readonly L10n $l10n,
		private readonly IHandleUserSessions $session,
		private readonly Database $database,
		private readonly ICanCache $cache,
		private readonly RenderedContent $renderedContent,
	) {}

	/**
	 * Function to list all groups a user is connected with
	 *
	 * @param int     $uid         of the profile owner
	 * @param boolean $lastitem    Sort by lastitem
	 * @param boolean $showhidden  Show groups which are not hidden
	 * @param boolean $showprivate Show private groups
	 *
	 * @return array
	 *    'url'    => group url
	 *    'name'    => group name
	 *    'id'    => number of the key from the array
	 *    'micro' => contact photo in format micro
	 *    'thumb' => contact photo in format thumb
	 * @throws \Exception
	 */
	public function getList(int $uid, bool $lastitem, bool $showhidden = true, bool $showprivate = false): array
	{
		return $this->contacts->selectForUser($uid, self::CONTACT_TYPES, $lastitem, $showhidden, $showprivate);
	}


	/**
	 * Group list widget
	 *
	 * Sidebar widget to show subscribed Friendica groups. If activated
	 * in the settings, it appears in the network page sidebar
	 *
	 * @param int $uid The ID of the User
	 * @return string
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public function widget(int $uid): string
	{
		//sort by last updated item
		$contacts      = $this->getList($uid, true, true, true);
		$total         = count($contacts);
		$visibleGroups = 10;

		$id = 0;

		$entries = [];

		foreach ($contacts as $contact) {
			$entry = [
				'url'          => 'contact/' . $contact['id'] . '/conversations',
				'external_url' => Contact::magicLinkByContact($contact),
				'name'         => $contact['name'],
				'cid'          => $contact['id'],
				'micro'        => $this->baseUrl->remove(Contact::getMicro($contact)),
				'id'           => ++$id,
			];
			$entries[] = $entry;
		}

		$tpl = Renderer::getMarkupTemplate('widget/group_list.tpl');

		return Renderer::replaceMacros(
			$tpl,
			[
				'$title'                         => $this->l10n->t('Groups'),
				'$groups'                        => $entries,
				'$link_desc'                     => $this->l10n->t('External link to group'),
				'$new_group_page'                => 'register/?type=group',
				'$total'                         => $total,
				'$visible_groups'                => $visibleGroups,
				'$showless'                      => $this->l10n->t('show less'),
				'$showmore'                      => $this->l10n->t('show more'),
				'$create_new_group'              => $this->l10n->t('Create new group'),
				'$addon_group_directory_enabled' => $this->addonHelper->isAddonEnabled('groupdirectory'),
				'$visit_groupdirectory'          => $this->l10n->t('Find groups to join'),
			],
		);
	}

	/**
	 * Format group list as contact block
	 *
	 * This function is used to show the group list in
	 * the advanced profile.
	 *
	 * @param int $uid The ID of the User
	 * @return string
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public function profileAdvanced(int $uid): string
	{
		if (!Feature::isEnabled($uid, Feature::GROUPS)) {
			return '';
		}

		$o = '';

		// placeholder in case somebody wants configurability
		$show_total = 9999;

		//don't sort by last updated item
		$lastitem = false;

		$contacts = $this->getList($uid, $lastitem, false, false);

		$total_shown = 0;
		foreach ($contacts as $contact) {
			$o .= HTML::micropro($contact, true, 'grouplist-profile-advanced');
			$total_shown++;
			if ($total_shown == $show_total) {
				break;
			}
		}

		return $o;
	}

	/**
	 * count unread group items
	 *
	 * Count unread items of connected groups and private groups
	 *
	 * @return array
	 *    'id' => contact id
	 *    'name' => contact/group name
	 *    'count' => counted unseen group items
	 * @throws \Exception
	 */
	public function countUnseenItems(): array
	{
		$uid = $this->session->getLocalUserId();
		if (!is_int($uid)) {
			return [];
		}

		return $this->contacts->countUnseenItems($uid, self::CONTACT_TYPES);
	}

	/**
	 * Counts the threads with unread posts in all groups of the user
	 *
	 * This is the sum of the "unread" numbers of getGroupStats() and is meant for the navigation bar.
	 *
	 * @param int $uid User id
	 *
	 * @return int
	 * @throws \Exception
	 */
	public function countUnreadThreads(int $uid): int
	{
		// The navigation bar asks for this number on every ping, but the query is expensive for users with busy groups
		$key   = 'GroupManager::countUnreadThreads:' . $uid;
		$count = $this->cache->get($key);
		if (is_int($count)) {
			return $count;
		}

		$pcids = array_column($this->getList($uid, false, true, true), 'pid');
		$count = empty($pcids) ? 0 : array_sum($this->threads->countUnreadThreads($uid, $pcids));

		$this->cache->set($key, $count, Duration::MINUTE);

		return $count;
	}

	/**
	 * Marks all posts in the threads of a group as seen
	 *
	 * @param int $uid  User id
	 * @param int $pcid Public contact id of the group
	 * @throws \Exception
	 */
	public function markSeen(int $uid, int $pcid): void
	{
		$this->seen->markSeen($uid, [$pcid]);
		$this->invalidateUnreadCache($uid);
	}

	/**
	 * Marks all posts in the threads of all groups of the user as seen
	 *
	 * @param int    $uid  User id
	 * @param string $host Limits the groups to the ones on this server, if it isn't empty
	 * @throws \Exception
	 */
	public function markAllSeen(int $uid, string $host = ''): void
	{
		$this->seen->markSeen($uid, array_column($this->getListByHost($uid, $host), 'pid'));
		$this->invalidateUnreadCache($uid);
	}

	/**
	 * Invalidates the cache of countUnreadThreads() for the user
	 *
	 * @param int $uid User id
	 */
	public function invalidateUnreadCache(int $uid): void
	{
		$this->cache->delete('GroupManager::countUnreadThreads:' . $uid);
	}

	/**
	 * Fetches the groups of the user, optionally only the ones on a single server
	 *
	 * @param int    $uid  User id
	 * @param string $host Host name of the server, all groups if it is empty
	 *
	 * @return array{url: string, addr: string, alias: string, name: string, id: int, pid: int, micro: ?string, thumb: ?string, network: string, about: string, gsid: ?int}[]
	 * @throws \Exception
	 */
	public function getListByHost(int $uid, string $host = ''): array
	{
		$contacts = $this->getList($uid, true, true, true);
		if ($host === '') {
			return $contacts;
		}

		return array_values(array_filter($contacts, fn (array $contact): bool => strcasecmp($this->getHost($contact), $host) === 0));
	}

	/**
	 * Fetches the host name of a group, for mailing lists this is the domain of their address
	 *
	 * @param array $contact Contact with url and network fields
	 *
	 * @return string
	 */
	public function getHost(array $contact): string
	{
		if ($contact['network'] === Protocol::MAIL) {
			return substr((string) strrchr((string) $contact['url'], '@'), 1);
		}

		return parse_url((string) $contact['url'], PHP_URL_HOST) ?: '';
	}

	/**
	 * Fetches the number of posts, the number of unread posts and the date of the latest post per thread in one go
	 *
	 * @param int   $uid          User id
	 * @param int[] $parentUriIds Uri-ids of the threads
	 * @param int[] $gravity      Gravities of the posts that are counted
	 *
	 * @return array Statistics keyed by the uri-id of the thread
	 * @throws \Exception
	 */
	public function getThreadStats(int $uid, array $parentUriIds, array $gravity): array
	{
		return $this->threads->getThreadStats($uid, $parentUriIds, $gravity);
	}

	/**
	 * Fetches the latest post of each thread
	 *
	 * @param int   $uid     User id
	 * @param array $stats   Thread statistics from getThreadStats()
	 * @param int[] $gravity Gravities of the posts
	 * @param array $fields  Fields of the posts
	 *
	 * @return array Posts keyed by the uri-id of the thread
	 * @throws \Exception
	 */
	public function getLatestPosts(int $uid, array $stats, array $gravity, array $fields): array
	{
		if (empty($stats)) {
			return [];
		}

		$latest = [];

		$condition = DBA::mergeConditions(["(`uid` = 0 OR (`uid` = ? AND NOT `global`))", $uid], [
			'parent-uri-id' => array_keys($stats),
			'received'      => array_unique(array_column($stats, 'received')),
			'gravity'       => $gravity,
			'visible'       => true,
			'deleted'       => false,
		]);

		$posts = Post::selectForUser($uid, array_merge($fields, ['uri-id', 'parent-uri-id', 'received']), $condition);
		while ($post = Post::fetch($posts)) {
			// Different threads can share the same date, so we have to check the thread as well
			if (!isset($latest[$post['parent-uri-id']]) && ($post['received'] === $stats[$post['parent-uri-id']]['received'])) {
				$latest[$post['parent-uri-id']] = $post;
			}
		}
		$this->database->close($posts);

		if (in_array('unseen', $fields)) {
			$unseen = $this->getUnseen($uid, array_column($latest, 'uri-id'));
			foreach ($latest as $parentUriId => $post) {
				$latest[$parentUriId]['unseen'] = in_array($post['uri-id'], $unseen);
			}
		}

		return $latest;
	}

	/**
	 * Prepares a post from getLatestPosts() for the display
	 *
	 * @param array  $post     Post with guid, title, body, author and unseen fields
	 * @param string $backLink Relative link of the page the post is shown on, so that the display page can link back to it without relying on the browser history
	 *
	 * @return array
	 */
	public function getPostSummary(array $post, string $backLink): array
	{
		return [
			'link'        => $this->getPostLink($post['guid'], $backLink),
			'author'      => $post['author-name'],
			'author_link' => Contact::magicLink($post['author-link']),
			'thumb'       => Contact::getAvatarUrlForId($post['author-id'], Proxy::SIZE_MICRO, $post['author-updated']),
			'received'    => $this->l10n->relativeDateTime($post['received']),
			'excerpt'     => Plaintext::shorten($post['title'] ?: BBCode::toPlaintext($post['body'], false), 100),
			'unseen'      => $post['unseen'],
		];
	}

	/**
	 * Prepares the header of a group (name, avatar, statistics and description) for the display
	 *
	 * @param array $contact Public contact of the group
	 * @param int   $uid     User id
	 *
	 * @return array
	 */
	public function getHeader(array $contact, int $uid): array
	{
		$stats = $this->getGroupStats($uid, [$contact['id']])[$contact['id']] ?? ['threads' => 0, 'unread' => 0];

		return [
			'title'         => $contact['name'],
			'profile'       => $uid ? $this->ownerLink->getContactPageLink($contact['id']) : Contact::magicLinkByContact($contact),
			'thumb'         => Contact::getThumb($contact),
			'about'         => $this->renderedContent->convert($contact['uri-id'], $contact['about'], BBCode::EXTERNAL),
			'readonly'      => !Contact::isSharing($contact['id'], $uid, true),
			'threads_label' => $this->l10n->t('Threads'),
			'threads_count' => $stats['threads'],
			'unread_label'  => $this->l10n->t('Unread'),
			'unread_count'  => $stats['unread'],
		];
	}

	/**
	 * Local groups are addressed by their nickname, remote ones by their address
	 *
	 * @param array $contact Contact with id, url and addr fields
	 *
	 * @return string
	 */
	public function getLink(array $contact): string
	{
		return 'group/' . rawurlencode($this->getGroupId($contact));
	}

	/**
	 * Fetches the identifier of a group that is used in the addresses of its pages
	 *
	 * @param array $contact Contact with id, url and addr fields
	 *
	 * @return string
	 */
	public function getGroupId(array $contact): string
	{
		return $this->ownerLink->getId($contact);
	}

	/**
	 * Creates the link to a post that is shown in the context of a group, with a back link to the page it is shown on
	 *
	 * @param string $guid     Guid of the post
	 * @param string $backLink Relative link of the page the post is shown on, so that the display page can link back to it without relying on the browser history
	 *
	 * @return string
	 */
	public function getPostLink(string $guid, string $backLink): string
	{
		return $this->ownerLink->getPostLink($guid, $backLink);
	}

	/**
	 * Fetches the posts that the user hasn't seen yet
	 *
	 * @param int   $uid    User id
	 * @param int[] $uriIds Uri-ids of the posts
	 *
	 * @return int[] Uri-ids of the unseen posts
	 * @throws \Exception
	 */
	public function getUnseen(int $uid, array $uriIds): array
	{
		return $this->threads->getUnseen($uid, $uriIds);
	}

	/**
	 * Fetches the threads of a group, ordered by their latest comment
	 *
	 * @param int $uid   User id
	 * @param int $pcid  Public contact id of the group
	 * @param int $start Offset
	 * @param int $limit Number of threads
	 *
	 * @return int[] Uri-ids of the threads
	 * @throws \Exception
	 */
	public function getThreadIds(int $uid, int $pcid, int $start, int $limit): array
	{
		return $this->threads->getThreadIdsByComment($uid, [$pcid], $start, $limit);
	}

	/**
	 * Fetches the number of threads, the number of threads with unread posts and the latest activity per group in one go
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the groups
	 *
	 * @return array Statistics keyed by the public contact id
	 * @throws \Exception
	 */
	public function getGroupStats(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		$stats = [];

		foreach ($this->threads->countThreads($uid, $pcids) as $pcid => $count) {
			$stats[$pcid] = [
				'threads'   => $count['threads'],
				'unread'    => 0,
				'commented' => $count['commented'],
			];
		}

		foreach ($this->threads->countUnreadThreads($uid, $pcids) as $pcid => $unread) {
			if (isset($stats[$pcid])) {
				$stats[$pcid]['unread'] = $unread;
			}
		}

		return $stats;
	}

	/**
	 * Fetches the most recently commented thread of each group
	 *
	 * @param int   $uid   User id
	 * @param array $stats Group statistics from getGroupStats()
	 *
	 * @return array Uri-id of the thread keyed by the public contact id
	 * @throws \Exception
	 */
	public function getLatestThreads(int $uid, array $stats): array
	{
		$latest = [];

		foreach (array_keys($stats) as $pcid) {
			$threadIds = $this->getThreadIds($uid, $pcid, 0, 1);
			if (!empty($threadIds)) {
				$latest[$pcid] = $threadIds[0];
			}
		}

		return $latest;
	}

	/**
	 * Fetches address, name and description of the given servers
	 *
	 * @param array $gsids Server ids
	 *
	 * @return array Servers keyed by their id
	 * @throws \Exception
	 */
	public function getServers(array $gsids): array
	{
		return $this->threads->getServers($gsids);
	}

	/**
	 * Queues the discovery of the groups or video channels on a server, at most once a day
	 *
	 * @param array $server Server from getServers()
	 *
	 * @return void
	 */
	public function discoverServerGroups(array $server): void
	{
		$key = 'group-discovery:' . $server['id'];
		if (!in_array($server['platform'], array_merge(UpdateServerDirectory::GROUP_PLATFORMS, UpdateServerDirectory::PEERTUBE_PLATFORMS)) || $this->cache->get($key)) {
			return;
		}

		$this->cache->set($key, true, Duration::DAY);
		Worker::add(Worker::PRIORITY_LOW, 'UpdateServerDirectory', ['id' => $server['id'], 'url' => $server['url'], 'platform' => $server['platform']]);
	}

	/**
	 * Prepares name and description of a server for the display
	 *
	 * @param array  $server Server from getServers()
	 * @param string $host   Host name of the server
	 *
	 * @return array
	 */
	public function getServerDescription(array $server, string $host): array
	{
		$info = trim(html_entity_decode(strip_tags($server['info'] ?? '')));

		return [
			'name' => $this->getSiteName($server['site_name'] ?? '', $info) ?: $host,
			'host' => $host,
			'info' => Plaintext::shorten($info, 200),
		];
	}

	/**
	 * Removes the server description from the site name, since some systems (like Lemmy) append it
	 *
	 * @param string $name Site name
	 * @param string $info Server description
	 *
	 * @return string Site name
	 */
	private function getSiteName(string $name, string $info): string
	{
		if ($info === '') {
			return $name;
		}

		$siteName = $name;
		$best     = 80;
		$offset   = 0;
		while (($pos = strpos($name, ' - ', $offset)) !== false) {
			similar_text(trim(substr($name, $pos + 3)), $info, $percent);
			if ($percent >= $best) {
				$best     = $percent;
				$siteName = trim(substr($name, 0, $pos));
			}
			$offset = $pos + 1;
		}

		return $siteName;
	}
}
