<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Notification\Factory;

use Friendica\Base\BaseFactory;
use Friendica\Base\Capabilities\ICanCreateFromTableRow;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\Plaintext;
use Friendica\Base\Cache\Enum\Duration;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Post;
use Friendica\Domain\User\User;
use Friendica\Domain\Post\Verb;
use Friendica\Feature\Notification\Entity;
use Friendica\Base\Activity\Activity;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\Post\ThreadUser;
use Friendica\Feature\Notification\UserNotification;

class Notification extends BaseFactory implements ICanCreateFromTableRow
{
	public function __construct(
		private readonly \Friendica\Base\App\BaseURL $baseUrl,
		private readonly \Friendica\Base\L10n\L10n $l10n,
		LoggerInterface $logger,
		private readonly ICanCache $cache,
	) {
		parent::__construct($logger);
	}

	public function createFromTableRow(array $row): Entity\Notification
	{
		return new Entity\Notification(
			$row['uid'] ?? 0,
			Verb::getByID($row['vid']),
			$row['type'],
			$row['actor-id'],
			$row['target-uri-id'],
			$row['parent-uri-id'],
			new \DateTime($row['created'], new \DateTimeZone('UTC')),
			$row['seen'],
			$row['dismissed'],
			$row['id'],
		);
	}

	public function createForUser(int $uid, int $vid, int $type, int $actorId, int $targetUriId, int $parentUriId): Entity\Notification
	{
		return new Entity\Notification(
			$uid,
			Verb::getByID($vid),
			$type,
			$actorId,
			$targetUriId,
			$parentUriId,
		);
	}

	/**
	 * @param int    $uid
	 * @param int    $contactId Public contact id
	 * @param string $verb
	 * @return Entity\Notification
	 */
	public function createForRelationship(int $uid, int $contactId, string $verb): Entity\Notification
	{
		return new Entity\Notification(
			$uid,
			$verb,
			UserNotification::TYPE_NONE,
			$contactId,
		);
	}

	/**
	 * @param Entity\Notification $Notification
	 * @return array
	 * @throws InternalServerErrorException
	 * @throws NotFoundException
	 */
	public function getMessageFromNotification(Entity\Notification $Notification): array
	{
		$message = [];

		$cachekey = 'Notification:' . $Notification->id;
		$result   = $this->cache->get($cachekey);
		if (!is_null($result)) {
			return $result;
		}

		$user = User::getById($Notification->uid, ['language']);
		$l10n = $this->l10n->withLang($user['language']);

		$causer = $author = Contact::getById($Notification->actorId, ['id', 'name', 'url', 'contact-type', 'pending']);
		if (empty($causer)) {
			$this->logger->info('Causer not found', ['contact' => $Notification->actorId]);
			return $message;
		}

		if ($Notification->type === UserNotification::TYPE_NONE) {
			if ($causer['pending']) {
				$msg = $l10n->t('%1$s wants to follow you');
			} else {
				$msg = $l10n->t('%1$s has started following you');
			}

			$title = $causer['name'];
			$link  = $this->baseUrl . '/contact/' . $causer['id'];
		} else {
			if (!$Notification->targetUriId) {
				return $message;
			}

			if (ThreadUser::getIgnored($Notification->parentUriId, $Notification->uid)) {
				$this->logger->info('Thread is ignored', ['parent-uri-id' => $Notification->parentUriId, 'type' => $Notification->type]);
				return $message;
			}

			if (in_array($Notification->type, [UserNotification::TYPE_THREAD_COMMENT, UserNotification::TYPE_COMMENT_PARTICIPATION, UserNotification::TYPE_ACTIVITY_PARTICIPATION, UserNotification::TYPE_FOLLOW, UserNotification::TYPE_EXPLICIT_TAGGED])) {
				$item = Post::selectFirst([], ['uri-id' => $Notification->parentUriId, 'uid' => [0, $Notification->uid]], ['order' => ['uid' => true]]);
				if (empty($item)) {
					$this->logger->info('Parent post not found', ['uri-id' => $Notification->parentUriId]);
					return $message;
				}
				$link_item = Post::selectFirstPost(['guid'], ['uri-id' => $Notification->targetUriId]);
			} else {
				$link_item = $item = Post::selectFirst([], ['uri-id' => $Notification->targetUriId, 'uid' => [0, $Notification->uid]], ['order' => ['uid' => true]]);
				if (empty($item)) {
					$this->logger->info('Post not found', ['uri-id' => $Notification->targetUriId]);
					return $message;
				}

				if (($Notification->verb == Activity::POST) || ($Notification->type === UserNotification::TYPE_SHARED)) {
					$thrparentid = $item['thr-parent-id'];
					$item        = Post::selectFirst([], ['uri-id' => $thrparentid, 'uid' => [0, $Notification->uid]], ['order' => ['uid' => true]]);
					if (empty($item)) {
						$this->logger->info('Thread parent post not found', ['uri-id' => $thrparentid]);
						return $message;
					}
				}

				if (($Notification->verb != Activity::POST) || !in_array($Notification->type, [UserNotification::TYPE_DIRECT_THREAD_COMMENT, UserNotification::TYPE_IMPLICIT_TAGGED, UserNotification::TYPE_DIRECT_COMMENT])) {
					$link_item = $item;
				}
			}

			if (in_array($Notification->type, [UserNotification::TYPE_COMMENT_PARTICIPATION, UserNotification::TYPE_ACTIVITY_PARTICIPATION, UserNotification::TYPE_FOLLOW, UserNotification::TYPE_SHARED])) {
				$author = Contact::getById($item['author-id'], ['id', 'name', 'url', 'contact-type']);
				if (empty($author)) {
					$this->logger->info('Author not found', ['author' => $item['author-id']]);
					return $message;
				}
			}

			// Final check on $link_item
			// @see https://github.com/friendica/friendica/issues/11632#issuecomment-1183365937
			if (empty($link_item)) {
				$this->logger->info('Link item is still empty. Dumping whole Notification object:', [$Notification]);
				return $message;
			}

			$link = $this->baseUrl . '/display/' . urlencode((string) $link_item['guid']);

			$body  = BBCode::toPlaintext($item['body'], false);
			$title = Plaintext::shorten($body, 70);
			if (!empty($title)) {
				$title = '"' . trim(str_replace("\n", " ", $title)) . '"';
			}

			$this->logger->debug('Got verb and type', ['verb' => $Notification->verb, 'type' => $Notification->type, 'causer' => $causer['id'], 'author' => $author['id'], 'item' => $item['id'], 'uid' => $Notification->uid]);

			switch ($Notification->verb) {
				case Activity::LIKE:
					switch ($Notification->type) {
						case UserNotification::TYPE_DIRECT_COMMENT:
							$msg = $l10n->t('%1$s liked your comment on %2$s');
							break;
						case UserNotification::TYPE_DIRECT_THREAD_COMMENT:
							$msg = $l10n->t('%1$s liked your post %2$s');
							break;
					}
					break;
				case Activity::DISLIKE:
					switch ($Notification->type) {
						case UserNotification::TYPE_DIRECT_COMMENT:
							$msg = $l10n->t('%1$s disliked your comment on %2$s');
							break;
						case UserNotification::TYPE_DIRECT_THREAD_COMMENT:
							$msg = $l10n->t('%1$s disliked your post %2$s');
							break;
					}
					break;
				case Activity::ANNOUNCE:
					switch ($Notification->type) {
						case UserNotification::TYPE_DIRECT_COMMENT:
							$msg = $l10n->t('%1$s shared your comment %2$s');
							break;
						case UserNotification::TYPE_DIRECT_THREAD_COMMENT:
							$msg = $l10n->t('%1$s shared your post %2$s');
							break;
						case UserNotification::TYPE_SHARED:
							if (($causer['id'] != $author['id']) && ($title != '')) {
								$msg = $l10n->t('%1$s shared the post %2$s from %3$s');
							} elseif ($causer['id'] != $author['id']) {
								$msg = $l10n->t('%1$s shared a post from %3$s');
							} elseif ($title != '') {
								$msg = $l10n->t('%1$s shared the post %2$s');
							} else {
								$msg = $l10n->t('%1$s shared a post');
							}
							break;
					}
					break;
				case Activity::ATTEND:
					switch ($Notification->type) {
						case UserNotification::TYPE_DIRECT_THREAD_COMMENT:
							$msg = $l10n->t('%1$s wants to attend your event %2$s');
							break;
					}
					break;
				case Activity::ATTENDNO:
					switch ($Notification->type) {
						case UserNotification::TYPE_DIRECT_THREAD_COMMENT:
							$msg = $l10n->t('%1$s does not want to attend your event %2$s');
							break;
					}
					break;
				case Activity::ATTENDMAYBE:
					switch ($Notification->type) {
						case UserNotification::TYPE_DIRECT_THREAD_COMMENT:
							$msg = $l10n->t('%1$s maybe wants to attend your event %2$s');
							break;
					}
					break;
				case Activity::POST:
					switch ($Notification->type) {
						case UserNotification::TYPE_EXPLICIT_TAGGED:
							$msg = $l10n->t('%1$s tagged you on %2$s');
							break;

						case UserNotification::TYPE_IMPLICIT_TAGGED:
							$msg = $l10n->t('%1$s replied to you on %2$s');
							break;

						case UserNotification::TYPE_THREAD_COMMENT:
							$msg = $l10n->t('%1$s commented in your thread %2$s');
							break;

						case UserNotification::TYPE_DIRECT_COMMENT:
							$msg = $l10n->t('%1$s commented on your comment %2$s');
							break;

						case UserNotification::TYPE_COMMENT_PARTICIPATION:
						case UserNotification::TYPE_ACTIVITY_PARTICIPATION:
						case UserNotification::TYPE_FOLLOW:
							if (($causer['id'] == $author['id']) && ($title != '')) {
								$msg = $l10n->t('%1$s commented in their thread %2$s');
							} elseif ($causer['id'] == $author['id']) {
								$msg = $l10n->t('%1$s commented in their thread');
							} elseif ($title != '') {
								$msg = $l10n->t('%1$s commented in the thread %2$s from %3$s');
							} else {
								$msg = $l10n->t('%1$s commented in the thread from %3$s');
							}
							break;

						case UserNotification::TYPE_DIRECT_THREAD_COMMENT:
							$msg = $l10n->t('%1$s commented on your thread %2$s');
							break;

						case UserNotification::TYPE_SHARED:
							if (($causer['id'] != $author['id']) && ($title != '')) {
								$msg = $l10n->t('%1$s shared the post %2$s from %3$s');
							} elseif ($causer['id'] != $author['id']) {
								$msg = $l10n->t('%1$s shared a post from %3$s');
							} elseif ($title != '') {
								$msg = $l10n->t('%1$s shared the post %2$s');
							} else {
								$msg = $l10n->t('%1$s shared a post');
							}
							break;

						case UserNotification::TYPE_QUOTED:
							$msg = $l10n->t('%1$s shared your post %2$s');
							break;

						case UserNotification::TYPE_POLL:
							$own_poll = Post::exists(['uri-id' => $Notification->targetUriId, 'uid' => $Notification->uid, 'origin' => true]);
							if ($own_poll && ($title != '')) {
								$msg = $l10n->t('Your poll %2$s has ended');
							} elseif ($own_poll) {
								$msg = $l10n->t('Your poll has ended');
							} elseif ($title != '') {
								$msg = $l10n->t('The poll %2$s from %1$s that you voted in has ended');
							} else {
								$msg = $l10n->t('A poll from %1$s that you voted in has ended');
							}
							break;

						case UserNotification::TYPE_POLL_VOTE_FAILED:
							if ($title != '') {
								$msg = $l10n->t('Your vote in the poll %2$s from %1$s could not be delivered. Please vote again.');
							} else {
								$msg = $l10n->t('Your vote in a poll from %1$s could not be delivered. Please vote again.');
							}
							break;
					}
					break;
			}
		}

		if (!empty($msg)) {
			// Name of the notification's causer
			$message['causer'] = $causer['name'];
			// Format for the "ping" mechanism
			$message['notification'] = sprintf($msg, '{0}', $title, $author['name']);
			// Plain text for the web push api
			$message['plain'] = sprintf($msg, $causer['name'], $title, $author['name']);
			// Rich text for other purposes
			$message['rich'] = sprintf(
				$msg,
				'[url=' . $causer['url'] . ']' . $causer['name'] . '[/url]',
				'[url=' . $link . ']' . $title . '[/url]',
				'[url=' . $author['url'] . ']' . $author['name'] . '[/url]',
			);
			$message['link'] = $link;
			$this->cache->set($cachekey, $message, Duration::HOUR);
		} else {
			$this->logger->debug('Unhandled notification', ['notification' => $Notification]);
		}

		return $message;
	}
}
