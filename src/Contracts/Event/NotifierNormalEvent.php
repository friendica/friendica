<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * Fired when the notifier distributes an item, so it can be published to other networks
 *
 * Listeners only check whether the item concerns them and queue their own worker job for the delivery.
 *
 * The post is handed over as the array of its fields, a value object is still missing
 *
 * @internal Proof of concept, no BC promise yet
 */
interface NotifierNormalEvent
{
	final public const NAME = 'friendica.data.notifier_normal';

	/** @return array<string, mixed> the fields of the post */
	public function getItemArray(): array;

	public function getPriority(): int;
}
