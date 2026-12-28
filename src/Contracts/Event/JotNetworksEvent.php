<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * This event is fired when the jot networks are being built.
 *
 * Can be used by addons to modify the jot networks fields.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface JotNetworksEvent
{
	final public const NAME = 'friendica.data.jot_networks';

	/** @return array<int, array{type: 'checkbox'|'select', field: array<int, mixed>}> */
	public function getJotnetsFields(): array;

	/** @param array<int, array{type: 'checkbox'|'select', field: array<int, mixed>}> $jotnets_fields */
	public function setJotnetsFields(array $jotnets_fields): void;
}
