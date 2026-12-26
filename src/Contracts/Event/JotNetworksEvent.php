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
interface JotNetworksEvent
{
	public const NAME = 'friendica.data.jot_networks';

	/** @return array<int, array{type: string, field?: array<mixed>}> */
	public function getJotnetsFields(): array;

	/** @param array<int, array{type: string, field?: array<mixed>}> $jotnets_fields */
	public function setJotnetsFields(array $jotnets_fields): void;
}
