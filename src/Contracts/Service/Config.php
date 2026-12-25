<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The configuration of the node
 *
 * @internal Proof of concept, no BC promise yet
 */
interface Config
{
	public function get(string $cat, ?string $key = null, $default_value = null);

	public function set(string $cat, string $key, $value): bool;

	public function delete(string $cat, string $key): bool;
}
