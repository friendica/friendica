<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Friendica\Events;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Queue\Worker;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Post\Event;
use Friendica\Domain\Post\Conversation;
use Friendica\Domain\Post\Item;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Delivery\Protocol\Delivery;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Network\HTTPException\BadRequestException;

/**
 * API endpoint: /api/friendica/event_create
 */
class Create extends BaseApi
{
	protected function post(array $request = [])
	{
		$this->checkAllowedScope(BaseApi::SCOPE_WRITE);
		$uid = BaseApi::getCurrentUserID();

		// params
		$request = $this->getRequest([
			'id'         => 0, //if provided, event will be amended
			'name'       => '', //summary of the event
			'desc'       => '', //description in BBCode
			'start_time' => '', //start_time, required
			'end_time'   => '', //endtime, required if nofinish false
			'place'      => '', //location of the event
			'publish'    => 0,  //publish message
			'allow_cid'  => '', //array of allowed person, if access restricted
			'allow_gid'  => '', //array of allowed circles, if access restricted
			'deny_cid'   => '', //array of denied person, if access restricted
			'deny_gid'   => '', //array of denied circles, if access restricted
		], $request);

		// error if no name specified
		if (empty($request['name'])) {
			throw new BadRequestException('event name not specified');
		}

		// error startDate is not specified
		if (empty($request['start_time'])) {
			throw new BadRequestException('startDate not specified');
		}

		// nofinish if end_time is not specified
		if (empty($request['end_time'])) {
			$finish   = DBA::NULL_DATETIME;
			$nofinish = true;
		} else {
			$finish   = DateTimeFormat::convert($request['end_time'], 'UTC', DI::appHelper()->getTimeZone());
			$nofinish = false;
		}

		$start = DateTimeFormat::convert($request['start_time'], 'UTC', DI::appHelper()->getTimeZone());

		// create event
		$event = [];

		$event['id']       = $request['id'];
		$event['uid']      = $uid;
		$event['type']     = 'event';
		$event['summary']  = $request['name'];
		$event['desc']     = $request['desc'];
		$event['location'] = $request['place'];
		$event['start']    = $start;
		$event['finish']   = $finish;
		$event['nofinish'] = $nofinish;

		$event['allow_cid'] = $request['allow_cid'];
		$event['allow_gid'] = $request['allow_gid'];
		$event['deny_cid']  = $request['deny_cid'];
		$event['deny_gid']  = $request['deny_gid'];
		$event['publish']   = $request['publish'];

		$event_id = Event::store($event);

		if (!empty($request['publish'])) {
			$item = ['network' => Protocol::DFRN, 'protocol' => Conversation::PARCEL_DIRECT, 'direction' => Conversation::PUSH];
			$item = Event::getItemArrayForId($event_id, $item);
			if (Item::insert($item)) {
				Worker::add(Worker::PRIORITY_HIGH, "Notifier", Delivery::POST, (int) $item['uri-id'], $uid);
			}
		}

		$result = ['success' => true, 'event_id' => $event_id, 'event' => $event];

		$this->response->addFormattedContent('event_create', ['$result' => $result], $this->parameters['extension'] ?? null);
	}
}
