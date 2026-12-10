<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Content;

use Friendica\Base\App\BaseURL;
use Friendica\Domain\Post\Factory\PostMedia as PostMediaFactory;
use Friendica\Domain\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\BBCode\Video;
use Friendica\Delivery\Content\Text\HTML;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Base\Database\DBA;
use Friendica\Base\Event\ArrayFilterEvent;
use Friendica\Base\Event\InsertPostLocalEndEvent;
use Friendica\Base\Event\ItemPhotoMenuEvent;
use Friendica\Domain\Media\Attach;
use Friendica\Domain\PermissionSet\Circle;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Conversation;
use Friendica\Feature\Tag\FileTag;
use Friendica\Domain\Post\Item as ItemModel;
use Friendica\Domain\Media\Photo;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Domain\User\User;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Mailer\ItemCCEMail;
use Friendica\Domain\Post\UriGenerator;
use Friendica\Base\Activity\Activity;
use Friendica\Domain\PermissionSet\ACLFormatter;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Mailer\Emailer;
use Friendica\Base\Util\ParseUrl;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Proxy;
use Friendica\Base\Util\XML;
use GuzzleHttp\Psr7\Uri;
use ImagickException;
use Psr\EventDispatcher\EventDispatcherInterface;
use LanguageDetection\Language;
use Psr\Log\LoggerInterface;
use Friendica\Feature\Tag\Category;
use Friendica\Domain\Post\Media;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Activity\ObjectType;

/**
 * A content helper class for displaying items
 */
class Item
{
	/** @var LoggerInterface */
	protected $logger;
	/** @var PostMediaRepository */
	protected $postMediaRepository;
	/** @var PostMediaFactory */
	protected $postMediaFactory;

	public function __construct(
		LoggerInterface $logger,
		private readonly Profiler $profiler,
		private readonly Activity $activity,
		private readonly L10n $l10n,
		private readonly IHandleUserSessions $userSession,
		private readonly Video $bbCodeVideo,
		private readonly ACLFormatter $aclFormatter,
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly IManageConfigValues $config,
		private readonly BaseURL $baseURL,
		private readonly Emailer $emailer,
		private readonly EventDispatcherInterface $eventDispatcher,
		PostMediaRepository $postMediaRepository,
		PostMediaFactory $postMediaFactory,
		private readonly UriGenerator $postUriGenerator,
	) {
		$this->logger              = $logger;
		$this->postMediaRepository = $postMediaRepository;
		$this->postMediaFactory    = $postMediaFactory;
	}

	/**
	 * Lists categories and folders for an item
	 *
	 * @param array $item
	 * @param int   $uid
	 * @return array
	 * [
	 *     [ // categories array
	 *         {
	 *             'name': 'category name',
	 *             'removeurl': 'url to remove this category',
	 *             'first': 'is the first in this array? true/false',
	 *             'last': 'is the last in this array? true/false',
	 *         },
	 *         ...
	 *     ],
	 *     [ //folders array
	 *         {
	 *             'name': 'folder name',
	 *             'removeurl': 'url to remove this folder',
	 *             'first': 'is the first in this array? true/false',
	 *             'last': 'is the last in this array? true/false',
	 *         } ,
	 *         ...
	 *     ]
	 * ]
	 *
	 * @throws \Exception
	 */
	public function determineCategoriesTerms(array $item, int $uid = 0): array
	{
		$categories = [];
		$folders    = [];
		$first      = true;

		$uid = $item['uid'] ?: $uid;

		if (empty($item['has-categories'])) {
			return [$categories, $folders];
		}

		foreach (Category::getArrayByURIId($item['uri-id'], $uid) as $savedFolderName) {
			if (!empty($item['author-link'])) {
				$url = $item['author-link'] . '/conversations?category=' . rawurlencode((string) $savedFolderName);
			} else {
				$url = '#';
			}
			$categories[] = [
				'name'      => $savedFolderName,
				'url'       => $url,
				'removeurl' => $this->userSession->getLocalUserId() == $uid ? 'filerm/' . $item['id'] . '?cat=' . rawurlencode((string) $savedFolderName) : '',
				'first'     => $first,
				'last'      => false,
			];
			$first = false;
		}

		if (count($categories)) {
			$categories[count($categories) - 1]['last'] = true;
		}

		if ($this->userSession->getLocalUserId() == $uid) {
			foreach (Category::getArrayByURIId($item['uri-id'], $uid, Category::FILE) as $savedFolderName) {
				$folders[] = [
					'name'      => $savedFolderName,
					'url'       => '/filed?file=' . $savedFolderName,
					'removeurl' => $this->userSession->getLocalUserId() == $uid ? 'filerm/' . $item['id'] . '?term=' . rawurlencode((string) $savedFolderName) : '',
					'first'     => $first,
					'last'      => false,
				];
				$first = false;
			}
		}

		if (count($folders)) {
			$folders[count($folders) - 1]['last'] = true;
		}

		return [$categories, $folders];
	}

	/**
	 * This function removes the tag $tag from the text $body and replaces it with
	 * the appropriate link.
	 *
	 * @param string $body        the text to replace the tag in
	 * @param int    $profile_uid the user id to replace the tag for (0 = anyone)
	 * @param string $tag         the tag to replace
	 * @param string $network     The network of the post
	 *
	 * @return array|bool ['replaced' => $replaced, 'contact' => $contact, 'private' => $private] or "false" on if already replaced
	 * @throws InternalServerErrorException
	 * @throws ImagickException
	 */
	public static function replaceTag(string &$body, int $profile_uid, string $tag, string $network = '')
	{
		$replaced = false;
		$contact  = [];
		$private  = false;

		//is it a person tag?
		if (Tag::isType($tag, Tag::MENTION, Tag::IMPLICIT_MENTION, Tag::EXCLUSIVE_MENTION)) {
			// A mention prefixed with "@!" addresses the contact privately,
			// in the body it is expanded to a regular mention.
			$private    = str_starts_with($tag, '@!');
			$tag_type   = substr($tag, 0, 1);
			$tag_prefix = $private ? '@!' : $tag_type;
			//is it already replaced?
			if (strpos($tag, '[url=')) {
				return $replaced;
			}

			//get the person's name
			$name = substr($tag, strlen($tag_prefix));

			if ($name === '') {
				return $replaced;
			}

			// Sometimes the tag detection doesn't seem to work right
			// This is some workaround
			$nameparts = explode(' ', $name);
			$name      = $nameparts[0];

			// Try to detect the contact in various ways
			if (strpos($name, 'http://') || strpos($name, '@')) {
				$contact = Contact::getByURLForUser($name, $profile_uid);
			} else {
				$contact = false;
				$fields  = ['id', 'url', 'nick', 'name', 'alias', 'network', 'forum', 'prv'];

				if (strrpos($name, '+')) {
					// Is it in format @nick+number?
					$tagcid  = intval(substr($name, strrpos($name, '+') + 1));
					$contact = DBA::selectFirst('contact', $fields, ['id' => $tagcid, 'uid' => $profile_uid]);
				}

				// select someone by nick in the current network
				if (!DBA::isResult($contact) && ($network != '')) {
					$condition = ['nick' => $name, 'network' => $network, 'uid' => $profile_uid];
					$contact   = DBA::selectFirst('contact', $fields, $condition);
				}

				// select someone by attag in the current network
				if (!DBA::isResult($contact) && ($network != '')) {
					$condition = ['attag' => $name, 'network' => $network, 'uid' => $profile_uid];
					$contact   = DBA::selectFirst('contact', $fields, $condition);
				}

				//select someone by name in the current network
				if (!DBA::isResult($contact) && ($network != '')) {
					$condition = ['name' => $name, 'network' => $network, 'uid' => $profile_uid];
					$contact   = DBA::selectFirst('contact', $fields, $condition);
				}

				// select someone by nick in any network
				if (!DBA::isResult($contact)) {
					$condition = ['nick' => $name, 'uid' => $profile_uid];
					$contact   = DBA::selectFirst('contact', $fields, $condition);
				}

				// select someone by attag in any network
				if (!DBA::isResult($contact)) {
					$condition = ['attag' => $name, 'uid' => $profile_uid];
					$contact   = DBA::selectFirst('contact', $fields, $condition);
				}

				// select someone by name in any network
				if (!DBA::isResult($contact)) {
					$condition = ['name' => $name, 'uid' => $profile_uid];
					$contact   = DBA::selectFirst('contact', $fields, $condition);
				}
			}

			$newname = '';

			// Check if $contact has been successfully loaded
			if (DBA::isResult($contact)) {
				$profile = $contact['url'];
				$newname = ($contact['name'] ?? '') ?: $contact['nick'];
			}

			//if there is an url for this persons profile
			if (isset($profile) && ($newname != '')) {
				$replaced = true;
				// create profile link
				$profile = str_replace(',', '%2c', $profile);
				$newtag  = $tag_type . '[url=' . $profile . ']' . $newname . '[/url]';
				$body    = str_replace($tag_prefix . $name, $newtag, $body);
			}
		}

		return ['replaced' => $replaced, 'contact' => $contact, 'private' => $private];
	}

	/**
	 * Render actions localized
	 *
	 * @param array $item
	 * @return void
	 * @throws ImagickException
	 * @throws InternalServerErrorException
	 */
	public function localize(array &$item)
	{
		$this->profiler->startRecording('rendering');
		/// @todo The following functionality needs to be cleaned up.
		if (!empty($item['verb'])) {
			$xmlhead = '<?xml version="1.0" encoding="UTF-8" ?>';

			if ($this->activity->match($item['verb'], Activity::TAG)) {
				$fields = [
					'author-id', 'author-link', 'author-name', 'author-network', 'author-link', 'author-alias',
					'verb', 'object-type', 'resource-id', 'body', 'plink',
				];
				$obj = Post::selectFirst($fields, ['uri' => $item['parent-uri']]);
				if (!DBA::isResult($obj)) {
					$this->profiler->stopRecording();
					return;
				}

				$author_arr = [
					'uid'     => 0,
					'id'      => $item['author-id'],
					'network' => $item['author-network'],
					'url'     => $item['author-link'],
					'alias'   => $item['author-alias'],
				];
				$author = '[url=' . Contact::magicLinkByContact($author_arr) . ']' . $item['author-name'] . '[/url]';

				$author_arr = [
					'uid'     => 0,
					'id'      => $obj['author-id'],
					'network' => $obj['author-network'],
					'url'     => $obj['author-link'],
					'alias'   => $obj['author-alias'],
				];
				$objauthor = '[url=' . Contact::magicLinkByContact($author_arr) . ']' . $obj['author-name'] . '[/url]';

				switch ($obj['verb']) {
					case Activity::POST:
						$post_type = match ($obj['object-type']) {
							ObjectType::EVENT => $this->l10n->t('event'),
							default           => $this->l10n->t('status'),
						};
						break;

					default:
						if ($obj['resource-id']) {
							$post_type = $this->l10n->t('photo');
							preg_match("/\[url=([^]]*)\]/", (string) $obj['body'], $matches);
							$rr['plink'] = $matches[1];
						} else {
							$post_type = $this->l10n->t('status');
						}
						// Let's break everything ... ;-)
						break;
				}
				$plink = '[url=' . $obj['plink'] . ']' . $post_type . '[/url]';

				$parsedobj = XML::parseString($xmlhead . $item['object']);

				$tag          = sprintf('#[url=%s]%s[/url]', $parsedobj->id, $parsedobj->content);
				$item['body'] = $this->l10n->t('%1$s tagged %2$s\'s %3$s with %4$s', $author, $objauthor, $plink, $tag);
			}
		}

		$this->profiler->stopRecording();
	}

	/**
	 * Renders photo menu based on item
	 *
	 * @param array $item
	 * @param string $formSecurityToken
	 * @return string
	 */
	public function photoMenu(array $item, string $formSecurityToken): string
	{
		$this->profiler->startRecording('rendering');
		$sub_link    = $contact_url = $pm_url = $status_link = $complete_url = '';
		$photos_link = $posts_link = $block_link = $ignore_link = $collapse_link = $ignoreserver_link = '';

		if ($this->userSession->getLocalUserId() && $this->userSession->getLocalUserId() == $item['uid'] && $item['gravity'] == ItemModel::GRAVITY_PARENT && !$item['self'] && !$item['mention']) {
			$sub_link = 'javascript:doFollowThread(' . $item['id'] . '); return false;';
		}

		if ($this->userSession->getLocalUserId() && $this->userSession->getLocalUserId() === $item['uid'] && $item['network'] === Protocol::ACTIVITYPUB && $item['gravity'] === ItemModel::GRAVITY_PARENT && !$item['self']) {
			$complete_url = 'javascript:doCompleteThread(' . $item['uri-id'] . '); return false;';
		}

		$author = [
			'uid'     => 0,
			'id'      => $item['author-id'],
			'network' => $item['author-network'],
			'url'     => $item['author-link'],
			'alias'   => $item['author-alias'],
		];
		$profile_link = Contact::magicLinkByContact($author, Contact::getProfileLink($author));
		if (str_starts_with($profile_link, 'contact/redir/')) {
			$status_link  = $profile_link . '?' . http_build_query(['url' => $item['author-link'] . '/status']);
			$photos_link  = $profile_link . '?' . http_build_query(['url' => $item['author-link'] . '/photos']);
			$profile_link = $profile_link . '?' . http_build_query(['url' => $item['author-link'] . '/profile']);
		}

		$cid       = 0;
		$pcid      = $item['author-id'];
		$rel       = 0;
		$condition = ['uid' => $this->userSession->getLocalUserId(), 'uri-id' => $item['author-uri-id']];
		$contact   = DBA::selectFirst('contact', ['id', 'network', 'rel', 'contact-type', 'protocol', 'self'], $condition);
		if (DBA::isResult($contact)) {
			$cid = $contact['id'];
			$rel = $contact['rel'];
		}

		if (!empty($pcid)) {
			$contact_url   = 'contact/' . $pcid;
			$posts_link    = $contact_url . '/posts';
			$block_link    = $item['self'] ? '' : $contact_url . '/block?t=' . $formSecurityToken;
			$ignore_link   = $item['self'] ? '' : $contact_url . '/ignore?t=' . $formSecurityToken;
			$collapse_link = $item['self'] ? '' : $contact_url . '/collapse?t=' . $formSecurityToken;
		}

		$authorBaseUri = new Uri($item['author-baseurl'] ?? '');
		if (!empty($item['author-gsid']) && $authorBaseUri->getHost() && !$this->baseURL->isLocalUrl($authorBaseUri)) {
			$ignoreserver_link = 'settings/server/' . $item['author-gsid'] . '/ignore';
		}

		if ($cid && !$item['self']) {
			$contact_url = 'contact/' . $cid;
			$posts_link  = $contact_url . '/posts';

			if (Contact::canReceivePrivateMessages($contact)) {
				$pm_url = 'message/new/' . $cid;
			}
		}

		if ($this->userSession->getLocalUserId()) {
			$menu = [
				$this->l10n->t('Turn on notifications for this post')         => $sub_link,
				$this->l10n->t('Fetch more replies')                          => $complete_url,
				$this->l10n->t('View Status')                                 => $status_link,
				$this->l10n->t('View Profile')                                => $profile_link,
				$this->l10n->t('View Photos')                                 => $photos_link,
				$this->l10n->t('Posts')                                       => $posts_link,
				$this->l10n->t('Settings')                                    => $contact_url,
				$this->l10n->t('Message')                                     => $pm_url,
				$this->l10n->t('Collapse')                                    => $collapse_link,
				$this->l10n->t('Ignore user')                                 => $ignore_link,
				$this->l10n->t('Block user')                                  => $block_link,
				$this->l10n->t("Ignore %s server", $authorBaseUri->getHost()) => $ignoreserver_link,
			];

			if (!empty($item['language'])) {
				$menu[$this->l10n->t('Detected languages')] = 'javascript:displayLanguage(' . $item['uri-id'] . ');';
			}

			$menu[$this->l10n->t('Raw content')] = 'javascript:displaySearchText(' . $item['uri-id'] . ');';

			if ((($cid == 0) || ($rel == Contact::FOLLOWER))
				&& in_array($item['network'], Protocol::FEDERATED)
			) {
				$menu[$this->l10n->t('Connect/Follow')] = 'contact/follow?url=' . urlencode((string) $item['author-link']) . '&auto=1';
			}
		} else {
			$menu = [$this->l10n->t('View Profile') => $item['author-link']];
		}

		$menu = $this->eventDispatcher->dispatch(
			new ItemPhotoMenuEvent($item, $menu),
		)->getMenuArray();

		$o = '';
		foreach ($menu as $k => $v) {
			if (str_starts_with((string) $v, 'javascript:')) {
				$v = substr((string) $v, 11);
				$o .= '<li role="menuitem"><a onclick="' . $v . '">' . $k . '</a></li>' . PHP_EOL;
			} elseif ($v) {
				$o .= '<li role="menuitem"><a href="' . $v . '">' . $k . '</a></li>' . PHP_EOL;
			}
		}
		$this->profiler->stopRecording();
		return $o;
	}

	/**
	 * Checks if the activity is visible to current user
	 *
	 * @param array $item Activity item
	 * @return bool Whether the item is visible to the user
	 */
	public function isVisibleActivity(array $item): bool
	{
		// Empty verb or hidden?
		if (empty($item['verb']) || $this->activity->isHidden($item['verb'])) {
			return false;
		}

		// Check conditions
		return (!($this->activity->match($item['verb'], Activity::FOLLOW)
			&& $item['object-type'] === ObjectType::NOTE
			&& empty($item['self'])
			&& $item['uid'] == $this->userSession->getLocalUserId())
		);
	}

	public function expandTags(array $item, bool $setPermissions = false, bool $groupPost = false): array
	{
		// Look for any tags and linkify them
		$item['inform'] = '';
		$private_group  = false;
		$private_id     = null;
		$only_to_group  = false;
		$group_contact  = [];
		$receivers      = [];

		// Mentions prefixed with "@!" address the contact privately
		$private_tags = array_filter(BBCode::getTags($item['body']), fn ($tag): bool => str_starts_with($tag, '@!') && (strlen($tag) > 2));

		// Convert mentions in the body to a unified format
		$private_contacts = [];
		$item['body']     = BBCode::setMentions($item['body'], $item['uid'], $item['network'], $private_contacts);

		// Search for group mentions
		foreach (Tag::getFromBody($item['body'], Tag::TAG_CHARACTER[Tag::MENTION] . Tag::TAG_CHARACTER[Tag::EXCLUSIVE_MENTION]) as $tag) {
			$contact = Contact::getByURLForUser($tag[2], $item['uid']);
			if (empty($contact)) {
				continue;
			}

			$receivers[] = $contact['id'];

			if (!empty($item['inform'])) {
				$item['inform'] .= ',';
			}
			$item['inform'] .= 'cid:' . $contact['id'];

			if (($item['gravity'] == ItemModel::GRAVITY_COMMENT) || empty($contact['cid']) || ($contact['contact-type'] != Contact::TYPE_COMMUNITY)) {
				continue;
			}

			if (!empty($contact['prv']) || ($tag[1] == Tag::TAG_CHARACTER[Tag::EXCLUSIVE_MENTION])) {
				$private_group = $contact['prv'];
				$only_to_group = ($tag[1] == Tag::TAG_CHARACTER[Tag::EXCLUSIVE_MENTION]);
				$private_id    = $contact['id'];
				$group_contact = $contact;
				$this->logger->info('Private group or exclusive mention', ['url' => $tag[2], 'mention' => $tag[1]]);
			} elseif ($item['allow_cid'] == '<' . $contact['id'] . '>') {
				$private_group = false;
				$only_to_group = true;
				$private_id    = $contact['id'];
				$group_contact = $contact;
				$this->logger->info('Public group', ['url' => $tag[2], 'mention' => $tag[1]]);
			} else {
				$this->logger->info('Post with group mention will not be converted to a group post', ['url' => $tag[2], 'mention' => $tag[1]]);
			}
		}

		// A top-level post from the group editor is a group post, even without a mention in the body
		if ($groupPost && ($item['gravity'] == ItemModel::GRAVITY_PARENT) && empty($group_contact) && preg_match('/^<(\d+)>$/', $item['allow_cid'] ?? '', $matches)) {
			$contact = Contact::selectFirst(['id', 'url', 'prv'], ['id' => $matches[1], 'uid' => $item['uid'], 'contact-type' => Contact::TYPE_COMMUNITY]);
			if (!empty($contact) && Contact::isSharing($contact['id'], $item['uid'], true)) {
				$private_group = $contact['prv'];
				$only_to_group = true;
				$private_id    = $contact['id'];
				$group_contact = $contact;

				// Stored as audience after the post has been created
				$item['audience'] = $contact['url'];

				if (!empty($item['inform'])) {
					$item['inform'] .= ',';
				}
				$item['inform'] .= 'cid:' . $contact['id'];
				$this->logger->info('Post is only addressed to a group', ['url' => $contact['url'], 'private' => $private_group]);
			}
		}
		$this->logger->info('Got inform', ['inform' => $item['inform']]);

		if (($item['gravity'] == ItemModel::GRAVITY_PARENT) && !empty($group_contact) && ($private_group || $only_to_group)) {
			// we tagged a group in a top level post. Now we change the post
			$item['private'] = $private_group ? ItemModel::PRIVATE : ItemModel::UNLISTED;

			if ($only_to_group && $pcid = Contact::getPublicContactId($group_contact['id'], $item['uid'])) {
				$owner = Contact::getById($pcid, ['url', 'name', 'avatar', 'alias', 'network', 'contact-type']);
				if ($owner) {
					$item['owner-id']      = $pcid;
					$item['owner-link']    = $owner['url'];
					$item['owner-name']    = $owner['name'];
					$item['owner-alias']   = $owner['alias'];
					$item['owner-network'] = $owner['network'];
				}

				$item['postopts'] = '';
			}

			$item['deny_cid'] = '';
			$item['deny_gid'] = '';

			if ($private_group) {
				$item['allow_cid'] = '<' . $private_id . '>';
				$item['allow_gid'] = '<' . Circle::getIdForGroup($group_contact['id']) . '>';
			} else {
				$item['allow_cid'] = '';
				$item['allow_gid'] = '';
			}
		} elseif (!empty($private_tags) && ($item['gravity'] == ItemModel::GRAVITY_PARENT)) {
			// The post contains privately addressed mentions ("@!"), it is only sent to these contacts
			$private_receivers = [];
			foreach ($private_contacts as $private_contact) {
				$private_receivers[] = $private_contact['id'];
			}

			if (empty($private_receivers)) {
				// For security reasons a post without any resolvable private mention receiver will be a post to yourself
				$self = Contact::selectFirst(['id'], ['uid' => $item['uid'], 'self' => true]);
				if (!empty($self)) {
					$private_receivers[] = $self['id'];
				}
			}

			$item['private']   = ItemModel::PRIVATE;
			$item['allow_cid'] = '';
			$item['allow_gid'] = '';
			$item['deny_cid']  = '';
			$item['deny_gid']  = '';

			foreach (array_unique($private_receivers) as $receiver) {
				$item['allow_cid'] .= '<' . $receiver . '>';
			}

			$this->logger->info('Post with privately addressed mentions', ['receivers' => $private_receivers]);
		} elseif ($setPermissions) {
			if (empty($receivers)) {
				// For security reasons direct posts without any receiver will be posts to yourself
				$self        = Contact::selectFirst(['id'], ['uid' => $item['uid'], 'self' => true]);
				$receivers[] = $self['id'];
			}

			$item['private']   = ItemModel::PRIVATE;
			$item['allow_cid'] = '';
			$item['allow_gid'] = '';
			$item['deny_cid']  = '';
			$item['deny_gid']  = '';

			foreach ($receivers as $receiver) {
				$item['allow_cid'] .= '<' . $receiver . '>';
			}
		}
		return $item;
	}

	public function getAuthorAvatar(array $item): string
	{
		if (in_array($item['network'], [Protocol::FEED, Protocol::MAIL])) {
			$author_avatar  = $item['contact-id'];
			$author_updated = '';
			$author_thumb   = $item['contact-avatar'];
		} else {
			$author_avatar  = $item['author-id'];
			$author_updated = $item['author-updated'];
			$author_thumb   = $item['author-avatar'];
		}


		if (empty($author_thumb) || Photo::isPhotoURI($author_thumb)) {
			$author_thumb = Contact::getAvatarUrlForId($author_avatar, Proxy::SIZE_THUMB, $author_updated);
		}

		return $author_thumb;
	}

	public function getOwnerAvatar(array $item): string
	{
		if (in_array($item['network'], [Protocol::FEED, Protocol::MAIL])) {
			$owner_avatar  = $item['contact-id'];
			$owner_updated = '';
			$owner_thumb   = $item['contact-avatar'];
		} else {
			$owner_avatar  = $item['owner-id'];
			$owner_updated = $item['owner-updated'];
			$owner_thumb   = $item['owner-avatar'] ?? '';
		}

		if (empty($owner_thumb) || Photo::isPhotoURI($owner_thumb)) {
			$owner_thumb = Contact::getAvatarUrlForId($owner_avatar, Proxy::SIZE_THUMB, $owner_updated);
		}

		return $owner_thumb;
	}

	/**
	 * Add a share block for the given uri-id
	 *
	 * @param array  $item
	 * @param string $body
	 * @return string
	 */
	public function addSharedPost(array $item, string $body = ''): string
	{
		if (empty($body)) {
			$body = $item['body'] ?? '';
		}

		if (empty($item['quote-uri-id']) || ($item['quote-uri-id'] == $item['uri-id'])) {
			return $body;
		}

		$fields      = ['uri-id', 'uri', 'body', 'title', 'author-name', 'author-link', 'author-avatar', 'guid', 'created', 'plink', 'network', 'quote-uri-id'];
		$shared_item = Post::selectFirst($fields, ['uri-id' => $item['quote-uri-id'], 'uid' => [$item['uid'], 0], 'private' => [ItemModel::PUBLIC, ItemModel::UNLISTED]]);
		if (!DBA::isResult($shared_item)) {
			$this->logger->notice('Post does not exist.', ['uri-id' => $item['quote-uri-id'], 'uid' => $item['uid']]);
			return $body;
		}

		return trim(BBCode::removeSharedData($body) . "\n" . $this->createSharedBlockByArray($shared_item, true));
	}

	/**
	 * Add a share block for the given guid
	 */
	private function createSharedPostByGuid(string $guid, bool $add_media): string
	{
		$fields      = ['uri-id', 'uri', 'body', 'title', 'author-name', 'author-link', 'author-avatar', 'guid', 'created', 'plink', 'network'];
		$shared_item = Post::selectFirst($fields, ['guid' => $guid, 'uid' => 0, 'private' => [ItemModel::PUBLIC, ItemModel::UNLISTED]]);

		if (!DBA::isResult($shared_item)) {
			$this->logger->notice('Post does not exist.', ['guid' => $guid]);
			return '';
		}

		return $this->createSharedBlockByArray($shared_item, $add_media);
	}

	/**
	 * Add a share block for the given item array
	 *
	 * @param array $item
	 * @param bool $add_media   true = Media is added to the body
	 * @param bool $for_display true = The share block is used for display purposes, false = used for connectors, transport to other systems, ...
	 * @return string
	 */
	public function createSharedBlockByArray(array $item, bool $add_media = false, bool $for_display = false): string
	{
		if ($item['network'] == Protocol::FEED) {
			return PageInfo::getFooterFromUrl($item['plink']);
		} elseif (!in_array($item['network'] ?? '', Protocol::FEDERATED) && !$for_display) {
			$item['guid'] = '';
			$item['uri']  = '';
		}

		if ($add_media) {
			$item['body'] = Media::addAttachmentsToBody($item['uri-id'], $item['body']);
		}

		$shared_content = BBCode::getShareOpeningTag($item['author-name'], $item['author-link'], $item['author-avatar'], $item['plink'] ?? $item['uri'], $item['created'], $item['guid'], $item['uri']);

		if (!empty($item['title'])) {
			$shared_content .= '[h3]' . $item['title'] . "[/h3]\n";
		}

		$shared = $this->getShareArray($item);

		// If it is a reshared post then reformat it to avoid display problems with two share elements
		if (!empty($shared)) {
			if (($item['network'] != Protocol::ATPROTO) && !empty($shared['guid']) && ($encapsulated_share = $this->createSharedPostByGuid($shared['guid'], true))) {
				if (!empty(BBCode::fetchShareAttributes($item['body']))) {
					$item['body'] = preg_replace("/\[share.*?\](.*)\[\/share\]/ism", $encapsulated_share, (string) $item['body']);
				} else {
					$item['body'] .= $encapsulated_share;
				}
			}
			$item['body'] = HTML::toBBCode(BBCode::convertForUriId($item['uri-id'], $item['body'], BBCode::ACTIVITYPUB));
		}

		$shared_content .= $item['body'] . '[/share]';

		return $shared_content;
	}

	/**
	 * Return the shared post from an item array (if the item is shared item)
	 *
	 * @param array $item
	 * @param array $fields
	 *
	 * @return array with the shared post
	 */
	public function getSharedPost(array $item, array $fields = []): array
	{
		if (!empty($item['quote-uri-id']) && ($item['quote-uri-id'] != $item['uri-id'])) {
			$shared = Post::selectFirst($fields, ['uri-id' => $item['quote-uri-id'], 'uid' => [0, $item['uid'] ?? 0]]);
			if (is_array($shared)) {
				return [
					'comment' => BBCode::removeSharedData($item['body'] ?? ''),
					'post'    => $shared,
				];
			}
		}

		$attributes = BBCode::fetchShareAttributes($item['body'] ?? '');
		if (!empty($attributes)) {
			$shared = Post::selectFirst($fields, ['guid' => $attributes['guid'], 'uid' => [0, $item['uid'] ?? 0]]);
			if (is_array($shared)) {
				return [
					'comment' => $attributes['comment'],
					'post'    => $shared,
				];
			}
		}

		return [];
	}

	/**
	 * Return share data from an item array (if the item is shared item)
	 * We are providing the complete Item array, because at some time in the future
	 * we hopefully will define these values not in the body anymore but in some item fields.
	 * This function is meant to replace all similar functions in the system.
	 *
	 * @param array $item
	 *
	 * @return array with share information
	 */
	private function getShareArray(array $item): array
	{
		$attributes = BBCode::fetchShareAttributes($item['body'] ?? '');
		if (!empty($attributes)) {
			return $attributes;
		}

		if (!empty($item['quote-uri-id']) && ($item['quote-uri-id'] != $item['uri-id'])) {
			$shared = Post::selectFirst(['author-name', 'author-link', 'author-avatar', 'plink', 'created', 'guid', 'uri', 'body'], ['uri-id' => $item['quote-uri-id']]);
			if (!empty($shared)) {
				return [
					'author'     => $shared['author-name'],
					'profile'    => $shared['author-link'],
					'avatar'     => $shared['author-avatar'],
					'link'       => $shared['plink'],
					'posted'     => $shared['created'],
					'guid'       => $shared['guid'],
					'message_id' => $shared['uri'],
					'comment'    => $item['body'],
					'shared'     => $shared['body'],
				];
			}
		}

		return [];
	}

	/**
	 * Add a link to a shared post at the end of the post
	 *
	 * @param string  $body
	 * @param integer $quote_uri_id
	 * @return string
	 */
	public function addShareLink(string $body, int $quote_uri_id): string
	{
		$post = Post::selectFirstPost(['uri'], ['uri-id' => $quote_uri_id]);
		if (empty($post)) {
			return $body;
		}

		$body = BBCode::removeSharedData($body);

		$body .= "\nRE: " . $post['uri'];

		return $body;
	}

	public function storeAttachmentFromRequest(array $request): string
	{
		$attachment_type  = $request['attachment_type']  ?? '';
		$attachment_title = $request['attachment_title'] ?? '';
		$attachment_text  = $request['attachment_text']  ?? '';

		$attachment_url     = hex2bin($request['attachment_url'] ?? '');
		$attachment_img_src = hex2bin($request['attachment_img_src'] ?? '');

		$attachment_img_width  = $request['attachment_img_width']  ?? 0;
		$attachment_img_height = $request['attachment_img_height'] ?? 0;

		// Fetch the basic attachment data
		$attachment = ParseUrl::getSiteinfoCached($attachment_url);
		unset($attachment['keywords']);

		// Overwrite the basic data with possible changes from the frontend
		$attachment['type']  = $attachment_type;
		$attachment['title'] = $attachment_title;
		$attachment['text']  = $attachment_text;
		$attachment['url']   = $attachment_url;

		if (!empty($attachment_img_src)) {
			$attachment['images'] = [
				0 => [
					'src'    => $attachment_img_src,
					'width'  => $attachment_img_width,
					'height' => $attachment_img_height,
				],
			];
		} else {
			unset($attachment['images']);
		}

		return "\n" . PageInfo::getFooterFromData($attachment);
	}

	public function addCategories(array $post, string $category): array
	{
		$filedas = [];
		if (!empty($post['file'])) {
			// get the "fileas" tags for this post
			$filedas = FileTag::fileToArray($post['file']);
		}

		$list_array   = explode(',', trim($category));
		$post['file'] = FileTag::arrayToFile($list_array, 'category');

		if (!empty($filedas)) {
			// append the fileas stuff to the new categories list
			$post['file'] .= FileTag::arrayToFile($filedas);
		}
		return $post;
	}

	public function getACL(array $post, array $toplevel_item, array $request): array
	{
		// If this is a comment, set the permissions from the parent.
		if ($toplevel_item) {
			$post['allow_cid'] = $toplevel_item['allow_cid'] ?? '';
			$post['allow_gid'] = $toplevel_item['allow_gid'] ?? '';
			$post['deny_cid']  = $toplevel_item['deny_cid']  ?? '';
			$post['deny_gid']  = $toplevel_item['deny_gid']  ?? '';
			$post['private']   = $toplevel_item['private'];
			return $post;
		}

		$user = User::getById($post['uid'], ['allow_cid', 'allow_gid', 'deny_cid', 'deny_gid']);
		if (!$user) {
			throw new NotFoundException($this->l10n->t('Unable to fetch user.'));
		}

		$post['allow_cid'] = isset($request['contact_allow']) ? $this->aclFormatter->toString($request['contact_allow']) : $user['allow_cid'] ?? '';
		$post['allow_gid'] = isset($request['circle_allow'])  ? $this->aclFormatter->toString($request['circle_allow'])  : $user['allow_gid'] ?? '';
		$post['deny_cid']  = isset($request['contact_deny'])  ? $this->aclFormatter->toString($request['contact_deny'])  : $user['deny_cid']  ?? '';
		$post['deny_gid']  = isset($request['circle_deny'])   ? $this->aclFormatter->toString($request['circle_deny'])   : $user['deny_gid']  ?? '';

		$visibility = $request['visibility'] ?? '';
		if ($visibility === 'public') {
			// The ACL selector introduced in version 2019.12 sends ACL input data even when the Public visibility is selected
			$post['allow_cid'] = $post['allow_gid'] = $post['deny_cid'] = $post['deny_gid'] = '';
		} elseif ($visibility === 'custom') {
			// Since we know from the visibility parameter the item should be private, we have to prevent the empty ACL
			// case that would make it public. So we always append the author's contact id to the allowed contacts.
			// See https://github.com/friendica/friendica/issues/9672
			$post['allow_cid'] .= $this->aclFormatter->toString((string) Contact::getPublicIdByUserId($post['uid']));
		}

		if ($post['allow_gid'] || $post['allow_cid'] || $post['deny_gid'] || $post['deny_cid']) {
			$post['private'] = ItemModel::PRIVATE;
		} elseif ($this->pConfig->get($post['uid'], 'system', 'unlisted')) {
			$post['private'] = ItemModel::UNLISTED;
		} else {
			$post['private'] = ItemModel::PUBLIC;
		}

		return $post;
	}

	private function setObjectType(array $post): array
	{
		if (empty($post['post-type'])) {
			$post['post-type'] = empty($post['title']) ? ItemModel::PT_NOTE : ItemModel::PT_ARTICLE;
		}

		// embedded bookmark or attachment in post? set bookmark flag
		$data = BBCode::getAttachmentData($post['body']);
		if ((preg_match_all("/\[bookmark\=([^\]]*)\](.*?)\[\/bookmark\]/ism", (string) $post['body'], $match, PREG_SET_ORDER) || !empty($data['type']))
			&& ($post['post-type'] != ItemModel::PT_PERSONAL_NOTE)
		) {
			$post['post-type']   = ItemModel::PT_PAGE;
			$post['object-type'] = ObjectType::BOOKMARK;
		}

		// Setting the object type if not defined before
		if (empty($post['object-type'])) {
			$post['object-type'] = ($post['gravity'] == ItemModel::GRAVITY_PARENT) ? ObjectType::NOTE : ObjectType::COMMENT;
		}
		return $post;
	}

	public function initializePost(array $post): array
	{
		$post['network']   = Protocol::DFRN;
		$post['protocol']  = Conversation::PARCEL_DIRECT;
		$post['direction'] = Conversation::PUSH;
		$post['received']  = DateTimeFormat::utcNow();
		$post['origin']    = true;
		$post['wall'] ??= true;
		$post['guid'] ??= System::createUUID();
		$post['verb'] ??= Activity::POST;
		$post['uri'] ??= $this->postUriGenerator->newURI($post['guid']);
		$post['thr-parent'] ??= $post['uri'];

		if (empty($post['gravity'])) {
			$post['gravity'] = ($post['uri'] == $post['thr-parent']) ? ItemModel::GRAVITY_PARENT : ItemModel::GRAVITY_COMMENT;
		}

		$owner = User::getOwnerDataById($post['uid']);

		if (!isset($post['allow_cid']) || !isset($post['allow_gid']) || !isset($post['deny_cid']) || !isset($post['deny_gid'])) {
			$post['allow_cid'] = $owner['allow_cid'];
			$post['allow_gid'] = $owner['allow_gid'];
			$post['deny_cid']  = $owner['deny_cid'];
			$post['deny_gid']  = $owner['deny_gid'];
		}

		if (!isset($post['private'])) {
			if ($post['allow_gid'] || $post['allow_cid'] || $post['deny_gid'] || $post['deny_cid']) {
				$post['private'] = ItemModel::PRIVATE;
			} elseif ($this->pConfig->get($post['uid'], 'system', 'unlisted')) {
				$post['private'] = ItemModel::UNLISTED;
			} else {
				$post['private'] = ItemModel::PUBLIC;
			}
		}

		if (empty($post['contact-id'])) {
			$post['contact-id'] = $owner['id'];
		}

		if (empty($post['author-link']) && empty($post['author-id'])) {
			$post['author-link']   = $owner['url'];
			$post['author-id']     = Contact::getIdForURL($post['author-link']);
			$post['author-name']   = $owner['name'];
			$post['author-avatar'] = $owner['thumb'];
		}

		if (empty($post['owner-link']) && empty($post['owner-id'])) {
			$post['owner-link']   = $post['author-link'];
			$post['owner-id']     = Contact::getIdForURL($post['owner-link']);
			$post['owner-name']   = $post['author-name'];
			$post['owner-avatar'] = $post['author-avatar'];
		}

		return $post;
	}

	public function finalizePost(array $post, bool $preview, bool $groupPost = false): array
	{
		if ($preview) {
			$post['body'] = Attach::addAttachmentToBody($post['body'], $post['uid']);
		} else {
			Attach::setPermissionFromBody($post);
		}
		$post['body'] = preg_replace_callback(
			"/\[attachment\](.*?)\[\/attachment\]/ism",
			fn ($matches): string => PageInfo::getFooterFromUrl($matches[1]),
			(string) $post['body'],
		);

		// Convert links with empty descriptions to links without an explicit description
		$post['body'] = trim((string) preg_replace('#\[url=([^\]]*?)\]\[/url\]#ism', '[url]$1[/url]', (string) $post['body']));
		$post['body'] = $this->bbCodeVideo->transform($post['body']);
		$post         = $this->setObjectType($post);

		// Personal notes must never be altered to a group post.
		if ($post['post-type'] != ItemModel::PT_PERSONAL_NOTE) {
			// Look for any tags and linkify them
			$post = $this->expandTags($post, false, $groupPost);
		}

		return $post;
	}

	/**
	 * Returns the next automatic scheduling timestamp for a user based on the minimum posting interval.
	 *
	 * @param int $uid
	 * @return string UTC date string in MYSQL format or an empty string if no delay is needed
	 */
	public function getAutomaticScheduledAt(int $uid): string
	{
		$minimum_posting_interval = ($this->pConfig->get($uid, 'system', 'minimum_posting_interval') ?? 0) * 60;
		if ($minimum_posting_interval <= 0) {
			return '';
		}

		$last_publish = $this->pConfig->get($uid, 'system', 'last_publish', 0, true);

		$last_post = Post::selectOriginFirst(['created'], ['uid' => $uid, 'origin' => true], ['order' => ['created' => true]]);
		if (DBA::isResult($last_post)) {
			$last_created = strtotime(DateTimeFormat::utc($last_post['created']));
			if (!empty($last_created)) {
				$last_publish = max($last_publish, $last_created);
			}
		}

		$last_scheduled_post = DBA::selectFirst('delayed-post', ['delayed'], ['uid' => $uid], ['order' => ['delayed' => true]]);
		if (DBA::isResult($last_scheduled_post)) {
			$last_scheduled = strtotime(DateTimeFormat::utc($last_scheduled_post['delayed']));
			if (!empty($last_scheduled)) {
				$last_publish = max($last_publish, $last_scheduled);
			}
		}

		$next_publish = max(time(), $last_publish + $minimum_posting_interval);
		if ($next_publish <= time()) {
			return '';
		}

		return date(DateTimeFormat::MYSQL, $next_publish);
	}

	public function setAutomaticScheduledAt(int $uid, string $scheduledAt): void
	{
		$scheduledTimestamp = strtotime(DateTimeFormat::utc($scheduledAt));
		if (empty($scheduledTimestamp)) {
			return;
		}

		$this->pConfig->set($uid, 'system', 'last_publish', $scheduledTimestamp);
	}

	public function postProcessPost(array $post, array $recipients = [])
	{
		if (!Feature::isEnabled($post['uid'], Feature::EXPLICIT_MENTIONS) && ($post['gravity'] == ItemModel::GRAVITY_COMMENT)) {
			Tag::createImplicitMentions($post['uri-id'], $post['thr-parent-id']);
		}

		$event = $this->eventDispatcher->dispatch(
			new InsertPostLocalEndEvent($post),
		);

		$post = $event->getItemArray();

		$author = DBA::selectFirst('contact', ['thumb'], ['uid' => $post['uid'], 'self' => true]);

		foreach ($recipients as $recipient) {
			$address = trim((string) $recipient);
			if (!$address) {
				continue;
			}

			$this->emailer->send(new ItemCCEMail(
				$this->userSession,
				$this->l10n,
				$this->baseURL,
				$post,
				$address,
				$author['thumb'] ?? '',
			));
		}
	}

	public function copyPermissions(int $fromUriId, int $toUriId, int $parentUriId)
	{
		$from          = Post::selectFirstPost(['author-id'], ['uri-id' => $fromUriId]);
		$from_author   = DBA::selectFirst('account-view', ['ap-followers'], ['id' => $from['author-id']]);
		$to            = Post::selectFirstPost(['author-id'], ['uri-id' => $toUriId]);
		$to_author     = DBA::selectFirst('account-view', ['ap-followers'], ['id' => $to['author-id']]);
		$parent        = Post::selectFirstPost(['author-id'], ['uri-id' => $parentUriId]);
		$parent_author = DBA::selectFirst('account-view', ['ap-followers'], ['id' => $parent['author-id']]);

		$followers = '';
		foreach (array_column(Tag::getByURIId($parentUriId, [Tag::TO, Tag::CC, Tag::BCC]), 'url') as $url) {
			if ($url == $parent_author['ap-followers']) {
				$followers = $url;
				break;
			}
		}

		$existing = array_column(Tag::getByURIId($toUriId, [Tag::TO, Tag::CC, Tag::BCC]), 'url');

		foreach (Tag::getByURIId($fromUriId, [Tag::TO, Tag::CC, Tag::BCC]) as $receiver) {
			if ($receiver['url'] == $from_author['ap-followers']) {
				if (!empty($followers)) {
					$receiver['url']  = $followers;
					$receiver['name'] = trim(parse_url((string) $receiver['url'], PHP_URL_PATH), '/');
					Tag::store($toUriId, $receiver['type'], $receiver['name'], $receiver['url']);
				}
				$receiver['url']  = $to_author['ap-followers'];
				$receiver['name'] = trim(parse_url((string) $receiver['url'], PHP_URL_PATH), '/');
			}
			if (in_array($receiver['url'], $existing)) {
				continue;
			}
			Tag::store($toUriId, $receiver['type'], $receiver['name'], $receiver['url']);
		}
	}

	/**
	 * Check if the item is too old
	 *
	 * @param string $created
	 * @param integer $uid
	 * @return boolean item is too old
	 */
	public function isTooOld(string $created, int $uid = 0): bool
	{
		// check for create date and expire time
		$expire_interval = $this->getExpirationDays($uid);

		if (($expire_interval > 0) && !empty($created)) {
			$expire_date  = time() - ($expire_interval * 86400);
			$created_date = strtotime($created);
			if ($created_date < $expire_date) {
				$this->logger->notice('Item created before expiration interval.', ['created' => date('c', $created_date), 'expired' => date('c', $expire_date)]);
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the expiration days for a user
	 *
	 * @param integer $uid
	 * @return integer expiration days
	 */
	private function getExpirationDays(int $uid = 0): int
	{
		$expiration = $this->config->get('system', 'dbclean-expire-days') ?? 0;
		if ($this->pConfig->get($uid, 'expire', 'items', true)) {
			$user = User::getById($uid, ['expire']);
			if (isset($user['expire']) && ($user['expire'] > 0) && (($user['expire'] < $expiration) || ($expiration == 0))) {
				$expiration = $user['expire'];
			}
		}
		return $expiration;
	}

	/**
	 * Get guid from given item record
	 *
	 * @param array $item Item record
	 * @param bool $notify Whether to notify (?)
	 * @return string Guid
	 */
	public function guid(array $item, bool $notify): string
	{
		if (!empty($item['guid'])) {
			return trim((string) $item['guid']);
		}

		if ($notify) {
			// We have to avoid duplicates. So we create the GUID in form of a hash of the plink or uri.
			// We add the hash of our own host because our host is the original creator of the post.
			$prefix_host = $this->baseURL->getHost();
		} else {
			$prefix_host = '';

			// We are only storing the post so we create a GUID from the original hostname.
			if (!empty($item['author-link'])) {
				$parsed = parse_url((string) $item['author-link']);
				if (!empty($parsed['host'])) {
					$prefix_host = $parsed['host'];
				}
			}

			if (empty($prefix_host) && !empty($item['plink'])) {
				$parsed = parse_url((string) $item['plink']);
				if (!empty($parsed['host'])) {
					$prefix_host = $parsed['host'];
				}
			}

			if (empty($prefix_host) && !empty($item['uri'])) {
				$parsed = parse_url((string) $item['uri']);
				if (!empty($parsed['host'])) {
					$prefix_host = $parsed['host'];
				}
			}

			// Is it in the format data@host.tld? - Used for mail contacts
			if (empty($prefix_host) && !empty($item['author-link']) && strstr((string) $item['author-link'], '@')) {
				$mailparts   = explode('@', (string) $item['author-link']);
				$prefix_host = array_pop($mailparts);
			}
		}

		if (!empty($item['plink'])) {
			$guid = $this->postUriGenerator->guidFromUri($item['plink'], $prefix_host);
		} elseif (!empty($item['uri'])) {
			$guid = $this->postUriGenerator->guidFromUri($item['uri'], $prefix_host);
		} else {
			$guid = System::createUUID(hash('crc32', $prefix_host));
		}

		return $guid;
	}

	/**
	 * Get a language array from a given text
	 *
	 * @param string  $body
	 * @param integer $count
	 * @param integer $uri_id
	 * @param integer $author_id
	 * @param array   $default
	 * @return array
	 */
	public function getLanguageArray(string $body, int $count, int $uri_id = 0, int $author_id = 0, array $default = []): array
	{
		$default = $default ?: [L10n::UNDETERMINED_LANGUAGE => 1];

		$searchtext = BBCode::toSearchText($body, $uri_id);

		if ((count(explode(' ', $searchtext)) < 10) && (mb_strlen($searchtext) < 30) && $author_id) {
			$author = Contact::selectFirst(['about'], ['id' => $author_id]);
			if (!empty($author['about'])) {
				$about = BBCode::toSearchText($author['about'], 0);
				$this->logger->debug('About field added', ['author' => $author_id, 'body' => $searchtext, 'about' => $about]);
				$searchtext .= ' ' . $about;
			}
		}

		if (empty($searchtext)) {
			return $default;
		}

		$ld = new Language($this->l10n->getDetectableLanguages());

		$result = [];

		foreach ($this->splitByBlocks($searchtext) as $block) {
			$languages = $ld->detect($block)->close() ?: [];

			$hook_data = [
				'text'      => $block,
				'detected'  => $languages,
				'uri-id'    => $uri_id,
				'author-id' => $author_id,
			];

			$hook_data = $this->eventDispatcher->dispatch(
				new ArrayFilterEvent(ArrayFilterEvent::DETECT_LANGUAGES, $hook_data),
			)->getArray();

			foreach ($hook_data['detected'] as $language => $quality) {
				$result[$language] = max($result[$language] ?? 0, $quality * (strlen((string) $block) / strlen($searchtext)));
			}
		}

		$result = $this->compactLanguages($result);
		if (empty($result)) {
			return $default;
		}

		arsort($result);
		return array_slice($result, 0, $count);
	}

	/**
	 * Concert the language code in the detection result to ISO 639-1.
	 * On duplicates the system uses the higher quality value.
	 *
	 * @param array $result
	 * @return array
	 */
	private function compactLanguages(array $result): array
	{
		$languages = [];
		foreach ($result as $language => $quality) {
			if ($quality == 0) {
				continue;
			}
			$code = $this->l10n->toISO6391($language);
			if (empty($languages[$code]) || ($languages[$code] < $quality)) {
				$languages[$code] = $quality;
			}
		}
		return $languages;
	}

	/**
	 * Split a string into different unicode blocks
	 * Currently the text is split into the latin and the non latin part.
	 *
	 * @param string $body
	 * @return array
	 */
	private function splitByBlocks(string $body): array
	{
		if (!class_exists('IntlChar')) {
			return [$body];
		}

		$blocks         = [];
		$previous_block = 0;

		for ($i = 0; $i < mb_strlen($body); $i++) {
			$character = mb_substr($body, $i, 1);
			$previous  = ($i > 0) ? mb_substr($body, $i - 1, 1) : '';
			$next      = ($i < mb_strlen($body)) ? mb_substr($body, $i + 1, 1) : '';

			if (!\IntlChar::isalpha($character)) {
				if (($previous != '') && (\IntlChar::isalpha($previous))) {
					$previous_block = $this->getBlockCode($previous);
				}

				$block          = (($next != '') && \IntlChar::isalpha($next)) ? $this->getBlockCode($next) : $previous_block;
				$blocks[$block] = ($blocks[$block] ?? '') . $character;
			} else {
				$block          = $this->getBlockCode($character);
				$blocks[$block] = ($blocks[$block] ?? '') . $character;
			}
		}

		foreach (array_keys($blocks) as $key) {
			$blocks[$key] = trim($blocks[$key]);
			if (empty($blocks[$key])) {
				unset($blocks[$key]);
			}
		}

		return array_values($blocks);
	}

	/**
	 * returns the block code for the given character
	 *
	 * @param string $character
	 * @return integer 0 = no alpha character (blank, signs, emojis, ...), 1 = latin character, 2 = character in every other language
	 */
	private function getBlockCode(string $character): int
	{
		if (!\IntlChar::isalpha($character)) {
			return 0;
		}
		return $this->isLatin($character) ? 1 : 2;
	}

	/**
	 * Checks if the given character is in one of the latin code blocks
	 *
	 * @param string $character
	 * @return boolean
	 */
	private function isLatin(string $character): bool
	{
		return in_array(\IntlChar::getBlockCode($character), [
			\IntlChar::BLOCK_CODE_BASIC_LATIN, \IntlChar::BLOCK_CODE_LATIN_1_SUPPLEMENT,
			\IntlChar::BLOCK_CODE_LATIN_EXTENDED_A, \IntlChar::BLOCK_CODE_LATIN_EXTENDED_B,
			\IntlChar::BLOCK_CODE_LATIN_EXTENDED_C, \IntlChar::BLOCK_CODE_LATIN_EXTENDED_D,
			\IntlChar::BLOCK_CODE_LATIN_EXTENDED_E, \IntlChar::BLOCK_CODE_LATIN_EXTENDED_ADDITIONAL,
		]);
	}

	public function getLanguageMessage(array $item): string
	{
		$iso639 = new \Matriphe\ISO639\ISO639();

		$used_languages = '';
		foreach (json_decode((string) $item['language'], true) as $language => $reliability) {
			$code = $this->l10n->toISO6391($language);

			if ($code == L10n::UNDETERMINED_LANGUAGE) {
				$native = $language = $this->l10n->t('Undetermined');
			} else {
				$native   = $iso639->nativeByCode1($code);
				$language = $iso639->languageByCode1($code);
			}

			if ($native != $language) {
				$used_languages .= $this->l10n->t('%s (%s - %s): %s', $native, $language, $code, number_format($reliability, 5)) . "\n";
			} else {
				$used_languages .= $this->l10n->t('%s (%s): %s', $native, $code, number_format($reliability, 5)) . "\n";
			}
		}
		$used_languages = $this->l10n->t("Detected languages in this post:\n%s", $used_languages);
		return $used_languages;
	}

	public function setViewed(int $uri_id, int $uid)
	{
		if (Post::exists(['thr-parent-id' => $uri_id, 'verb' => Activity::VIEW, 'uid' => $uid])) {
			return;
		}

		$item = Post::selectFirst(['id'], ['uri-id' => $uri_id, 'gravity' => ItemModel::GRAVITY_PARENT, 'uid' => [0, $uid]], ['order' => ['uid' => true]]);
		if (!DBA::isResult($item)) {
			return;
		}

		$self = DBA::selectFirst('contact', ['id'], ['uid' => $uid, 'self' => true]);
		if (!DBA::isResult($self)) {
			return;
		}

		$this->logger->debug('Marking item as viewed.', ['uri-id' => $uri_id, 'uid' => $uid]);
		ItemModel::performActivity($item['id'], 'view', $uid, '<' . $self['id'] . '>', '', '', '');
	}

	/**
	 * Check if the summary is redundant to the body
	 *
	 * @param string $body
	 * @param string $summary
	 * @return boolean summary is redundant
	 */
	public function redundantSummary(?string $body, ?string $summary): bool
	{
		$normalize = function (string $text): string {
			$text = mb_strtolower($text);
			$text = str_replace(["\n", "\r", "\t"], ' ', $text);
			$text = preg_replace('/\s+/', ' ', $text);
			return trim($text);
		};

		$summary_norm = $normalize(BBCode::toPlaintext($summary ?? '', false));
		if ($summary_norm === '') {
			return false;
		}

		$body_norm = $normalize(BBCode::toPlaintext($body ?? '', false));

		$len        = mb_strlen($summary_norm);
		$body_start = mb_substr($body_norm, 0, $len);

		$distance = levenshtein($body_start, $summary_norm);
		$max_len  = max($len, mb_strlen($body_start));

		if ($max_len == 0) {
			return false;
		}

		return ($distance / $max_len) <= 0.1;
	}

}
