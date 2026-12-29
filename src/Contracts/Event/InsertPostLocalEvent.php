<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * Event is emitted when a local post is being inserted.
 *
 * The post is handed over as the array of its fields, a value object is still missing
 *
 * @internal Proof of concept, no BC promise yet
 */
interface InsertPostLocalEvent
{
	final public const NAME = 'friendica.data.insert_post_local';

	/** @return array<string, mixed> the submitted form, empty if the post doesn't come from the web interface */
	public function getRequestArray(): array;

	/** @return array<string, mixed> the fields of the post */
	public function getItemArray(): array;

	/** @param array<string, mixed> $item the fields of the post */
	public function setItemArray(array $item): void;
}
