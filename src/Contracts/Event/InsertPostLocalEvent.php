<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * @internal Proof of concept, no BC promise yet
 */
interface InsertPostLocalEvent
{
	public const NAME = 'friendica.data.insert_post_local';

	/** @return array<string, mixed> the fields of the post */
	public function getItemArray(): array;

	/** @param array<string, mixed> $item the fields of the post */
	public function setItemArray(array $item): void;
}
