<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Notifications;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\BoundariesPager;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Text\HTML;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Delivery\Api\Factory\Mastodon\Notification as MastodonNotificationFactory;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Verb;
use Friendica\Delivery\Module\BaseNotifications;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Feature\Notification\Entity\Notification as NotificationEntity;
use Friendica\Feature\Notification\Repository\Notification as NotificationRepository;
use Friendica\Delivery\Api\Object\Mastodon\Notification as MastodonNotification;
use Friendica\Base\Activity\Activity;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Proxy;
use Psr\Log\LoggerInterface;
use Friendica\Feature\Notification\UserNotification;

/**
 * All kinds of notifications as one list, similar to the Mastodon notifications.
 *
 * Mentions and replies are shown as the post itself, all other notifications get a line that
 * tells what happened, followed by the post it is about.
 */
class Stream extends BaseModule
{
	private const ITEMS_PER_PAGE = 20;

	public function __construct(protected readonly NotificationRepository $notification, private readonly ConversationRenderer $conversationRenderer, protected readonly IHandleUserSessions $session, private readonly IManagePersonalConfigValues $pConfig, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * The notifications for the infinite scroll, without anything around them.
	 */
	protected function rawContent(array $request = [])
	{
		if (($request['mode'] ?? '') !== 'raw') {
			return;
		}

		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			System::exit();
		}

		$this->earlyHttpExit(trim($this->renderList($uid, null, (int) ($request['max_id'] ?? 0) ?: null)['html']));
	}

	protected function content(array $request = []): string
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			return Login::form('notifications/stream');
		}

		Nav::setSelected('notifications');

		$request = $this->checkDefaults([
			'min_id' => null,
			'max_id' => null,
			'mode'   => '',
		], $request);

		$list = $this->renderList(
			$uid,
			isset($request['min_id']) ? (int) $request['min_id'] : null,
			isset($request['max_id']) ? (int) $request['max_id'] : null,
		);

		$header = $request['mode'] === 'column' ? '' : $this->getHeaderHtml();

		if (!$list['count']) {
			return $header . '<p id="notification-stream-empty" class="notification-stream-empty">' . $this->t('No notifications.') . '</p>' . $this->getLiveUpdateHtml($uid);
		}

		$output = $header . $this->getLiveUpdateHtml($uid) . $list['html'];

		if ($this->pConfig->get($uid, 'system', 'infinite_scroll', true)) {
			return $output . HTML::scrollLoader($request) . "<div id=\"conversation-end\"></div>\n";
		}

		$pager = new BoundariesPager($this->l10n, $this->args->getQueryString(), (string) $list['first'], (string) $list['last'], self::ITEMS_PER_PAGE);

		return $output . $pager->renderMinimal($list['count']);
	}

	/**
	 * The headline and the tab bar that is shared with the other notification pages.
	 */
	private function getHeaderHtml(): string
	{
		return '<h1>' . $this->t('Notifications') . '</h1>' . Renderer::replaceMacros(Renderer::getMarkupTemplate('common_tabs.tpl'), [
			'$tabs' => BaseNotifications::getTabBar($this->l10n, 'stream'),
		]);
	}

	/**
	 * The marker for the automatic update of main.js, see liveUpdate() and columnUpdate() there.
	 */
	private function getLiveUpdateHtml(int $uid): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate('live_update.tpl'), [
			'$mode'        => 'notifications',
			'$profile_uid' => $uid,
			'$netargs'     => '?f=',
		]);
	}

	/**
	 * Condition for the notifications that are shown in the stream.
	 *
	 * @param int|null $afterId Only notifications that are newer than this id
	 */
	protected function getCondition(int $uid, ?int $afterId = null): array
	{
		// Mentions and replies are shown as the post alone, so they are only counted when the post still exists
		$condition = ["`uid` = ? AND NOT `dismissed` AND (`type` IN (?, ?, ?, ?, ?) AND EXISTS(SELECT `uri-id` FROM `post-user` WHERE `post-user`.`uri-id` = `notification`.`target-uri-id` AND `post-user`.`uid` = `notification`.`uid` AND NOT `post-user`.`deleted`) OR `type` = ? OR (`type` = ? AND `vid` = ?)) AND NOT EXISTS(SELECT `cid` FROM `user-contact` WHERE `user-contact`.`cid` = `notification`.`actor-id` AND `user-contact`.`uid` = `notification`.`uid` AND (`is-blocked` OR `blocked`))",
			$uid,
			UserNotification::TYPE_EXPLICIT_TAGGED, UserNotification::TYPE_IMPLICIT_TAGGED,
			UserNotification::TYPE_DIRECT_COMMENT, UserNotification::TYPE_DIRECT_THREAD_COMMENT,
			UserNotification::TYPE_THREAD_COMMENT, UserNotification::TYPE_SHARED,
			UserNotification::TYPE_NONE, Verb::getID(Activity::FOLLOW)];

		if ($afterId) {
			$condition[0] .= ' AND `id` > ?';
			$condition[] = $afterId;
		}

		return $condition;
	}

	/**
	 * @return array{html: string, first: ?int, last: ?int, count: int}
	 */
	protected function renderList(int $uid, ?int $minId, ?int $maxId): array
	{
		$list = ['html' => '', 'first' => null, 'last' => null, 'count' => 0];

		do {
			$notifications = $this->notification->selectByBoundaries(
				$this->getCondition($uid),
				['order' => ['id' => true]],
				$minId,
				$maxId,
				self::ITEMS_PER_PAGE,
			);

			$fetched = 0;
			foreach ($notifications as $notification) {
				$fetched++;
				$maxId = $notification->id;

				try {
					$html = $this->renderNotification($notification, $uid);
				} catch (\Exception $e) {
					$this->logger->notice('Notification could not be rendered', ['id' => $notification->id, 'code' => $e->getCode(), 'message' => $e->getMessage()]);
					continue;
				}

				// Notifications without anything to show (e.g. a deleted post) are skipped
				if ($html === '') {
					continue;
				}

				$list['first'] ??= $notification->id;
				$list['last'] = $notification->id;
				$list['count']++;
				$list['html'] .= $html;
			}

			// Continue behind the skipped notifications, so a page doesn't end early. Only possible when paging backwards.
		} while ($minId === null && $fetched === self::ITEMS_PER_PAGE && $list['count'] < self::ITEMS_PER_PAGE);

		return $list;
	}

	/**
	 * The target post alone, without loading and rendering the thread around it.
	 */
	private function renderPost(int $uriId, int $uid): string
	{
		$fields = array_merge(Item::DISPLAY_FIELDLIST, ['featured']);
		$item   = Post::selectFirstForUser($uid, $fields, ['uri-id' => $uriId]);
		if (!$item) {
			return '';
		}

		return $this->conversationRenderer->renderFlat([$item], ConversationRenderer::MODE_CONTACT_POSTS, false, $uid);
	}

	private function getReactionEmoji(string $verb, string $body): string
	{
		return match ($verb) {
			Activity::DISLIKE    => '👎',
			Activity::EMOJIREACT => $body ?: '👍',
			default              => '👍',
		};
	}

	private function renderNotification(NotificationEntity $notification, int $uid): string
	{
		$type = MastodonNotificationFactory::getType($notification);
		if ($type === '') {
			return '';
		}

		$postUriId = $notification->targetUriId;
		$emoji     = '';
		if ($type === MastodonNotification::TYPE_LIKE) {
			// The target is the post that was reacted to, the reaction itself has to be looked up for the emoji
			$activity = Post::selectFirst(['body'], ['thr-parent-id' => $notification->targetUriId, 'author-id' => $notification->actorId, 'gravity' => Item::GRAVITY_ACTIVITY, 'verb' => $notification->verb, 'uid' => [0, $uid]]);
			$emoji    = $this->getReactionEmoji($notification->verb, $activity['body'] ?? '');
		}

		$post = $postUriId ? $this->renderPost($postUriId, $uid) : '';

		$actor = Contact::getById($notification->actorId, ['name', 'nick']);
		$name  = ($actor['name'] ?? '') ?: ($actor['nick'] ?? '');
		$link  = '<a href="contact/' . $notification->actorId . '">' . htmlspecialchars($name) . '</a>';

		switch ($type) {
			case MastodonNotification::TYPE_FOLLOW:
				$icon = 'ri-user-add-line';
				$text = $this->t('%s started following you', $link);
				break;
			case MastodonNotification::TYPE_INTRODUCTION:
				$icon = 'ri-user-add-line';
				$text = $this->t('%s requested to follow you', '<a href="notifications/intros">' . htmlspecialchars($name) . '</a>');
				break;
			case MastodonNotification::TYPE_RESHARE:
				$icon = 'ri-repeat-line';
				$text = $this->t('%s shared your post', $link);
				break;
			case MastodonNotification::TYPE_LIKE:
				$icon = '';
				$text = $this->t('%s reacted to your post', $link);
				break;
			default:
				// Mentions and replies are shown as the post alone
				if ($post === '') {
					return '';
				}
				return Renderer::replaceMacros(Renderer::getMarkupTemplate('notifications/stream_item.tpl'), [
					'$id'   => $notification->id,
					'$type' => $type,
					'$post' => $post,
				]);
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('notifications/stream_item.tpl'), [
			'$id'     => $notification->id,
			'$type'   => $type,
			'$icon'   => $icon,
			'$emoji'  => $emoji,
			'$avatar' => Contact::getAvatarUrlForId($notification->actorId, Proxy::SIZE_MICRO),
			'$text'   => $text,
			'$post'   => $post,
		]);
	}
}
