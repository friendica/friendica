<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Base\Database\DBA;
use Friendica\Feature\Notification\Subscription as ModelSubscription;
use Friendica\Delivery\Api\Object\Mastodon\Subscription as SubscriptionObject;

class Subscription extends BaseFactory
{
	/**
	 * @param int $applicationid Application Id
	 * @param int $uid           Item user
	 */
	public function createForApplicationIdAndUserId(int $applicationid, int $uid): SubscriptionObject
	{
		$subscription = DBA::selectFirst('subscription', [], ['application-id' => $applicationid, 'uid' => $uid]);
		return new SubscriptionObject($subscription, ModelSubscription::getPublicVapidKey());
	}
}
