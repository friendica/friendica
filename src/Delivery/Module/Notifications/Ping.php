<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Notifications;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Feature\Relationship\Introduction\Repository\Introduction;
use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\VideoManager;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Cache\Enum\Duration;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Domain\PermissionSet\Circle;
use Friendica\Domain\Post\Post;
use Friendica\Domain\User\User;
use Friendica\Domain\Post\Verb;
use Friendica\Delivery\Module\Register;
use Friendica\Delivery\Module\Response;
use Friendica\Feature\Notification\Entity;
use Friendica\Feature\Notification\Exception\NoMessageException;
use Friendica\Delivery\Content\Notification\Factory;
use Friendica\Feature\Notification\Repository;
use Friendica\Delivery\Content\Notification\ValueObject;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Activity\Activity;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use GuzzleHttp\Psr7\Uri;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Feature\Notification\UserNotification;

class Ping extends BaseModule
{
	public function __construct(
		private readonly Repository\Notify $notify,
		private readonly ICanCache $cache,
		private readonly Database $database,
		private readonly IManagePersonalConfigValues $pconfig,
		private readonly IManageConfigValues $config,
		private readonly IHandleUserSessions $session,
		private readonly SystemMessages $systemMessages,
		private readonly Repository\Notification $notificationRepo,
		private readonly Introduction $introductionRepo,
		private readonly Factory\FormattedNavNotification $formattedNavNotification,
		private readonly GroupManager $groupManager,
		private readonly VideoManager $videoManager,
		private readonly FeedManager $feedManager,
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
		$registrations    = [];
		$navNotifications = [];

		$intro_count     = 0;
		$mail_count      = 0;
		$home_count      = 0;
		$register_count  = 0;
		$sysnotify_count = 0;
		$circles_unseen  = [];
		$groups_unseen   = [];
		$groups_unread   = 0;
		$videos_new      = 0;
		$feeds_new       = 0;

		$event_count          = 0;
		$today_event_count    = 0;
		$birthday_count       = 0;
		$today_birthday_count = 0;

		// Suppress notification display for group accounts
		if ($this->session->getLocalUserId() && $this->session->get('page_flags', '') != User::PAGE_FLAGS_COMMUNITY) {
			if ($this->pconfig->get($this->session->getLocalUserId(), 'system', 'detailed_notif')) {
				$notifications = $this->notificationRepo->selectDetailedForUser($this->session->getLocalUserId());
			} else {
				$notifications = $this->notificationRepo->selectDigestForUser($this->session->getLocalUserId());
			}

			$condition = [
				"`unseen` AND `uid` = ? AND NOT `origin` AND `wall` AND (`vid` != ? OR `vid` IS NULL)",
				$this->session->getLocalUserId(), Verb::getID(Activity::FOLLOW),
			];

			$home_count = Post::count($condition);

			if ($this->config->get('system', 'compute_circle_counts')) {
				// Find out how unseen network posts are spread across circles
				foreach (Circle::countUnseen($this->session->getLocalUserId()) as $circle_count) {
					if ($circle_count['count'] > 0) {
						$circles_unseen[] = $circle_count;
					}
				}

				foreach ($this->groupManager->countUnseenItems() as $group_count) {
					if ($group_count['count'] > 0) {
						$groups_unseen[] = $group_count;
					}
				}
			}

			$groups_unread = $this->groupManager->countUnreadThreads($this->session->getLocalUserId());
			$videos_new    = $this->videoManager->countNewVideos($this->session->getLocalUserId());
			$feeds_new     = $this->feedManager->countNewPosts($this->session->getLocalUserId());

			$intros = $this->introductionRepo->selectForUser($this->session->getLocalUserId());

			$intro_count = $intros->count();

			$myurl      = $this->session->getMyUrl();
			$mail_count = $this->database->count('mail', ["`uid` = ? AND NOT `seen` AND `from-url` != ?", $this->session->getLocalUserId(), $myurl]);

			if (Register::getPolicy() === Register::APPROVE && $this->session->isSiteAdmin()) {
				$registrations  = \Friendica\Feature\Account\Register::getPending();
				$register_count = count($registrations);
			}

			$cachekey = 'ping:events:' . $this->session->getLocalUserId();
			$events   = $this->cache->get($cachekey);
			if (is_null($events)) {
				$events = $this->database->selectToArray(
					'event',
					['type', 'start'],
					["`uid` = ? AND `start` < ? AND `finish` > ? AND NOT `ignore`",
						$this->session->getLocalUserId(), DateTimeFormat::utc('now + 7 days'), DateTimeFormat::utcNow()],
				);
				$this->cache->set($cachekey, $events, Duration::HOUR);
			}

			$now_date = DateTimeFormat::localNow('Y-m-d');
			foreach ($events as $event) {
				$is_birthday = false;
				if ($event['type'] === 'birthday') {
					$birthday_count++;
					$is_birthday = true;
				} else {
					$event_count++;
				}

				if (DateTimeFormat::local($event['start'], 'Y-m-d') === $now_date) {
					if ($is_birthday) {
						$today_birthday_count++;
					} else {
						$today_event_count++;
					}
				}
			}

			$owner = User::getOwnerDataById($this->session->getLocalUserId());

			$navNotifications = array_map(function (Entity\Notification $notification) use ($owner) {
				if (!$this->notify->shouldShowOnDesktop($notification)) {
					return null;
				}
				if (($notification->type == UserNotification::TYPE_NONE) && in_array($owner['page-flags'], [User::PAGE_FLAGS_NORMAL, User::PAGE_FLAGS_PRVGROUP, User::PAGE_FLAGS_COMM_MAN])) {
					return null;
				}
				try {
					return $this->formattedNavNotification->createFromNotification($notification);
				} catch (NoMessageException) {
					return null;
				}
			}, $notifications->getArrayCopy());
			$navNotifications = array_filter($navNotifications);

			$sysnotify_count = array_reduce(
				$navNotifications,
				fn (int $carry, ValueObject\FormattedNavNotification $navNotification): int => $carry + ($navNotification->seen ? 0 : 1),
				0,
			);

			// merge all notification types in one array
			foreach ($intros as $intro) {
				try {
					$navNotifications[] = $this->formattedNavNotification->createFromIntro($intro);
				} catch (NotFoundException) {
					$this->introductionRepo->delete($intro);
				}
			}

			if (count($registrations) <= 1 || $this->pconfig->get($this->session->getLocalUserId(), 'system', 'detailed_notif')) {
				foreach ($registrations as $registration) {
					$navNotifications[] = $this->formattedNavNotification->createFromParams(
						$registration['name'],
						$registration['url'],
						$this->l10n->t('{0} requested registration'),
						new \DateTime($registration['created'], new \DateTimeZone('UTC')),
						new Uri($this->baseUrl . '/moderation/users/pending'),
					);
				}
			} else {
				$navNotifications[] = $this->formattedNavNotification->createFromParams(
					$registrations[0]['name'],
					$registrations[0]['url'],
					$this->l10n->t('{0} and %d others requested registration', count($registrations) - 1),
					new \DateTime($registrations[0]['created'], new \DateTimeZone('UTC')),
					new Uri($this->baseUrl . '/moderation/users/pending'),
				);
			}

			// sort notifications by $[]['date']
			$sort_function = function (ValueObject\FormattedNavNotification $a, ValueObject\FormattedNavNotification $b) {
				$a = $a->toArray();
				$b = $b->toArray();

				// Unseen messages are kept at the top
				if ($a['seen'] == $b['seen']) {
					return $b['timestamp'] <=> $a['timestamp'];
				} else {
					return $a['seen'] ? 1 : -1;
				}
			};
			usort($navNotifications, $sort_function);
		}

		$notification_count = $sysnotify_count + $intro_count + $register_count;

		$data             = [];
		$data['intro']    = $intro_count;
		$data['mail']     = $mail_count;
		$data['home']     = ($home_count < 1000) ? $home_count : '999+';
		$data['register'] = $register_count;

		$data['events']          = $event_count;
		$data['events-today']    = $today_event_count;
		$data['birthdays']       = $birthday_count;
		$data['birthdays-today'] = $today_birthday_count;
		$data['circles']         = $circles_unseen;
		$data['groups']          = $groups_unseen;
		$data['groups-unread']   = ($groups_unread < 1000) ? $groups_unread : '999+';
		$data['videos-new']      = ($videos_new < 1000) ? $videos_new : '999+';
		$data['feeds-new']       = ($feeds_new < 1000) ? $feeds_new : '999+';
		$data['notification']    = ($notification_count < 50) ? $notification_count : '49+';

		$data['notifications'] = $navNotifications;

		// The token expires, so pages that stay open are provided with a fresh one
		$data['token'] = self::getFormSecurityToken('action');

		$data['sysmsgs'] = [
			'notice' => array_map(Strings::escapeHtml(...), $this->systemMessages->flushNotices()),
			'info'   => array_map(Strings::escapeHtml(...), $this->systemMessages->flushInfos()),
		];

		$this->earlyJsonExit(['result' => $data]);
	}
}
