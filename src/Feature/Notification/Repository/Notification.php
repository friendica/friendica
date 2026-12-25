<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Notification\Repository;

use Exception;
use Friendica\Base\BaseCollection;
use Friendica\Base\BaseRepository;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\Feature\Notification\UserNotification;
use Friendica\Domain\Post\Verb;
use Friendica\Feature\Notification\Collection\Notifications as NotificationsCollection;
use Friendica\Feature\Notification\Entity\Notification as NotificationEntity;
use Friendica\Feature\Notification\Factory\Notification as NotificationFactory;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Activity\Activity;
use Friendica\Base\Util\DateTimeFormat;
use Psr\Log\LoggerInterface;

class Notification extends BaseRepository
{
	protected static $table_name = 'notification';

	public function __construct(
		private readonly IManagePersonalConfigValues $pconfig,
		Database $database,
		LoggerInterface $logger,
		private readonly NotificationFactory $entityFactory,
	) {
		parent::__construct($database, $logger, $entityFactory);
	}

	/** @not-deprecated */
	protected function getFactory(): NotificationFactory
	{
		return $this->entityFactory;
	}

	/**
	 * @throws NotFoundException
	 */
	private function selectOne(array $condition, array $params = []): NotificationEntity
	{
		$fields = $this->_selectFirstRowAsArray($condition, $params);

		return $this->getFactory()->createFromTableRow($fields);
	}

	private function select(array $condition, array $params = []): NotificationsCollection
	{
		return new NotificationsCollection(parent::_select($condition, $params)->getArrayCopy());
	}

	public function countForUser($uid, array $condition, array $params = []): int
	{
		$condition = DBA::mergeConditions($condition, ['uid' => $uid]);

		return $this->count($condition, $params);
	}

	public function existsForUser($uid, array $condition): bool
	{
		$condition = DBA::mergeConditions($condition, ['uid' => $uid]);

		return $this->exists($condition);
	}

	/**
	 * @throws NotFoundException
	 */
	public function selectOneById(int $id): NotificationEntity
	{
		return $this->selectOne(['id' => $id]);
	}

	public function selectOneForUser(int $uid, array $condition, array $params = []): NotificationEntity
	{
		$condition = DBA::mergeConditions($condition, ['uid' => $uid]);

		return $this->selectOne($condition, $params);
	}

	public function selectForUser(int $uid, array $condition = [], array $params = []): NotificationsCollection
	{
		$condition = DBA::mergeConditions($condition, ['uid' => $uid]);

		return $this->select($condition, $params);
	}


	/**
	 * Returns only the most recent notifications for the same conversation or contact
	 *
	 * @throws Exception
	 */
	public function selectDetailedForUser(int $uid): NotificationsCollection
	{
		$notify_type = $this->pconfig->get($uid, 'system', 'notify_type');
		if (!is_null($notify_type)) {
			$condition = ["`type` & ? != 0", $notify_type | UserNotification::TYPE_SHARED | UserNotification::TYPE_FOLLOW];
		} else {
			$condition = [];
		}

		$condition = DBA::mergeConditions($condition, ["NOT EXISTS(SELECT `cid` FROM `user-contact` WHERE `user-contact`.`cid` = `notification`.`actor-id` AND `user-contact`.`uid` = `notification`.`uid` AND (`is-blocked` OR `blocked`))"]);

		if (!$this->pconfig->get($uid, 'system', 'notify_like')) {
			$condition = DBA::mergeConditions($condition, ['NOT `vid` IN (?, ?)', Verb::getID(Activity::LIKE), Verb::getID(Activity::DISLIKE)]);
		}

		if (!$this->pconfig->get($uid, 'system', 'notify_announce')) {
			$condition = DBA::mergeConditions($condition, ['`vid` != ?', Verb::getID(Activity::ANNOUNCE)]);
		}

		return $this->selectForUser($uid, $condition, ['limit' => 50, 'order' => ['id' => true]]);
	}

	/**
	 * Returns only the most recent notifications for the same conversation or contact
	 *
	 * @throws Exception
	 */
	public function selectDigestForUser(int $uid): NotificationsCollection
	{
		$filter        = '';
		$filter_values = [];

		$notify_type = $this->pconfig->get($uid, 'system', 'notify_type');
		if (!is_null($notify_type)) {
			$filter .= ' AND `%1$s`.`type` & ? != 0';
			$filter_values[] = $notify_type | UserNotification::TYPE_SHARED | UserNotification::TYPE_FOLLOW;
		}

		if (!$this->pconfig->get($uid, 'system', 'notify_like')) {
			$filter .= ' AND NOT `%1$s`.`vid` IN (?, ?)';
			$filter_values[] = Verb::getID(Activity::LIKE);
			$filter_values[] = Verb::getID(Activity::DISLIKE);
		}

		if (!$this->pconfig->get($uid, 'system', 'notify_announce')) {
			$filter .= ' AND `%1$s`.`vid` != ?';
			$filter_values[] = Verb::getID(Activity::ANNOUNCE);
		}

		$part = "(SELECT `notification`.* FROM `notification` FORCE INDEX (`seen_uid`)
			LEFT JOIN `user-contact` ON `user-contact`.`cid` = `notification`.`actor-id` AND `user-contact`.`uid` = `notification`.`uid`
				AND (`user-contact`.`blocked` OR `user-contact`.`is-blocked`)
			WHERE `notification`.`seen` = ? AND `notification`.`uid` = ?" . sprintf($filter, 'notification') . "
				AND `user-contact`.`cid` IS NULL
				AND NOT EXISTS (SELECT `id` FROM `notification` AS `newer` WHERE `newer`.`parent-uri-id` = `notification`.`parent-uri-id`
					AND `newer`.`uid` = `notification`.`uid` AND `newer`.`id` > `notification`.`id`" . sprintf($filter, 'newer') . ")
				AND NOT EXISTS (SELECT `id` FROM `notification` AS `newer` WHERE `notification`.`parent-uri-id` IS NULL AND `newer`.`parent-uri-id` IS NULL
					AND `newer`.`actor-id` = `notification`.`actor-id` AND `newer`.`uid` = `notification`.`uid` AND `newer`.`id` > `notification`.`id`" . sprintf($filter, 'newer') . ")
			ORDER BY `notification`.`id` DESC LIMIT 50)";

		$part_values = array_merge([$uid], $filter_values, $filter_values, $filter_values);
		$values      = array_merge([false], $part_values, [true], $part_values);

		$rows = $this->db->p("SELECT * FROM ($part UNION ALL $part) AS `latest` ORDER BY `seen`, `id` DESC LIMIT 50", ...$values);

		$entities = new NotificationsCollection();

		if (!is_iterable($rows)) {
			return $entities;
		}

		foreach ($rows as $fields) {
			$entities[] = $this->getFactory()->createFromTableRow($fields);
		}

		return $entities;
	}

	public function selectAllForUser(int $uid): NotificationsCollection
	{
		return $this->selectForUser($uid);
	}

	/**
	 * @param array    $condition
	 * @param array    $params
	 * @param int|null $min_id Retrieve models with an id no fewer than this, as close to it as possible
	 * @param int|null $max_id Retrieve models with an id no greater than this, as close to it as possible
	 * @param int      $limit
	 *
	 * @return BaseCollection
	 * @throws Exception
	 * @see _selectByBoundaries
	 */
	public function selectByBoundaries(array $condition = [], array $params = [], ?int $min_id = null, ?int $max_id = null, int $limit = self::LIMIT)
	{
		$BaseCollection = parent::_selectByBoundaries($condition, $params, $min_id, $max_id, $limit);

		return new NotificationsCollection($BaseCollection->getArrayCopy(), $BaseCollection->getTotalCount());
	}

	public function setAllSeenForUser(int $uid, array $condition = []): bool
	{
		$condition = DBA::mergeConditions($condition, ['uid' => $uid]);

		return $this->db->update(self::$table_name, ['seen' => true], $condition);
	}

	public function setAllDismissedForUser(int $uid, array $condition = []): bool
	{
		$condition = DBA::mergeConditions($condition, ['uid' => $uid]);

		return $this->db->update(self::$table_name, ['dismissed' => true], $condition);
	}

	/**
	 * @throws Exception
	 */
	public function save(NotificationEntity $Notification): NotificationEntity
	{
		$fields = [
			'uid'           => $Notification->uid,
			'vid'           => Verb::getID($Notification->verb),
			'type'          => $Notification->type,
			'actor-id'      => $Notification->actorId,
			'target-uri-id' => $Notification->targetUriId,
			'parent-uri-id' => $Notification->parentUriId,
			'seen'          => $Notification->seen,
			'dismissed'     => $Notification->dismissed,
		];

		if ($Notification->id) {
			$this->db->update(self::$table_name, $fields, ['id' => $Notification->id]);
		} else {
			$fields['created'] = DateTimeFormat::utcNow();
			$this->db->insert(self::$table_name, $fields, Database::INSERT_IGNORE);

			$Notification = $this->selectOneById($this->db->lastInsertId());
		}

		return $Notification;
	}

	public function deleteForUserByVerb(int $uid, string $verb, array $condition = []): bool
	{
		$condition['uid'] = $uid;
		$condition['vid'] = Verb::getID($verb);

		$this->logger->notice('deleteForUserByVerb', ['condition' => $condition]);

		return $this->db->delete(self::$table_name, $condition);
	}

	public function deleteForItem(int $itemUriId): bool
	{
		$conditionTarget = [
			'vid'           => Verb::getID(Activity::POST),
			'target-uri-id' => $itemUriId,
		];

		$conditionParent = [
			'vid'           => Verb::getID(Activity::POST),
			'parent-uri-id' => $itemUriId,
		];

		$this->logger->info('deleteForItem', ['conditionTarget' => $conditionTarget, 'conditionParent' => $conditionParent]);

		return
			$this->db->delete(self::$table_name, $conditionTarget)
			&& $this->db->delete(self::$table_name, $conditionParent);
	}
}
