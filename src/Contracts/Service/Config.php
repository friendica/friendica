<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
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
	/**
	 * @param ?string $key null for all values of the category
	 *
	 * @return mixed the value, null if there is none
	 */
	public function get(string $cat, ?string $key = null);

	/**
	 * @param mixed $value no booleans, store 0 or 1
	 *
	 * @return bool whether the value was saved
	 */
	public function set(string $cat, string $key, $value): bool;

	/**
	 * @return bool whether the value was removed
	 */
	public function delete(string $cat, string $key): bool;
}
